<?php

namespace App\Services;

use App\Jobs\EnviarRecordatorio;
use App\Models\AgenteCuenta;
use App\Models\AgenteEvento;
use App\Models\AgenteInscripcion;
use App\Models\AgenteRecordatorio;
use App\Models\Contacto;
use App\Models\Dispositivos;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Recordatorios de eventos por WhatsApp (comando agentes:recordatorios, cada minuto):
 *  1. generarAutomaticos(): crea el recordatorio del evento minutos_antes de cada fecha (si el evento lo tiene activo).
 *  2. despachar(): los pendientes cuya hora llegó pasan a "enviando" y se reparte un job por persona.
 *
 * Cuidado con el número: WhatsApp puede bloquear envíos masivos. Por eso solo se escribe a quien se inscribió
 * (o es habitual), con una pausa aleatoria entre mensajes, un tope diario por número y la opción de responder BAJA.
 */
class RecordatoriosAgente
{
    // Pausa aleatoria entre un mensaje y el siguiente (segundos).
    public const PAUSA_MIN = 8;

    public const PAUSA_MAX = 20;

    public const MAX_DIA_NUMERO = 300;

    public const PIE_BAJA = "\n\n_Si no quieres recibir más recordatorios, responde BAJA._";

    public function __construct(private EventosAgente $eventos, private EvolutionApi $api) {}

    /**
     * Programa un recordatorio. $enviarEn en hora de Lima ("Y-m-d H:i") o Carbon.
     *
     * @return array{ok: bool, mensaje: string, recordatorio?: AgenteRecordatorio}
     */
    public function programar(AgenteEvento $evento, string $fechaEvento, CarbonImmutable $enviarEn, string $texto, string $destinatarios, string $origen, ?int $usuario = null, bool $simular = false): array
    {
        $texto = trim($texto) ?: $evento->recordatorioAuto()['texto'];
        if (! in_array($destinatarios, ['inscritos', 'habituales', 'ambos'], true)) {
            $destinatarios = 'ambos';
        }
        if (! $evento->ocurreEl($fechaEvento)) {
            return ['ok' => false, 'mensaje' => "Ese día no hay {$evento->nombre} (es {$evento->diasTexto()})."];
        }
        if ($enviarEn->lt(CarbonImmutable::now()->subMinute())) {
            return ['ok' => false, 'mensaje' => 'La hora de envío ya pasó.'];
        }
        if ($enviarEn->gte($evento->inicio($fechaEvento))) {
            return ['ok' => false, 'mensaje' => "La hora de envío debe ser antes del evento ({$evento->hora})."];
        }

        $cuantos = $this->eventos->destinatarios($evento, $fechaEvento, $destinatarios)->count();
        $cuando = $enviarEn->setTimezone(AgenteEvento::ZONA)->locale('es')->isoFormat('dddd D [a las] HH:mm');
        $resumen = "Recordatorio del {$evento->nombre} del ".EventosAgente::fechaTexto($fechaEvento)
            .", se envía el {$cuando} a {$cuantos} ".($cuantos === 1 ? 'persona' : 'personas')." ({$destinatarios}).";
        if ($simular) {
            return ['ok' => true, 'mensaje' => "(Prueba: no se guardó) {$resumen}"];
        }

        $recordatorio = AgenteRecordatorio::create([
            'id_agente_cuenta' => $evento->id_agente_cuenta,
            'id_evento' => $evento->id,
            'fecha_evento' => $fechaEvento,
            'enviar_en' => $enviarEn->utc(),
            'texto' => mb_substr($texto, 0, 1000),
            'destinatarios' => $destinatarios,
            'estado' => 'pendiente',
            'origen' => $origen,
            'creado_por' => $usuario,
        ]);

        return ['ok' => true, 'mensaje' => "Programado (#{$recordatorio->id}): {$resumen}", 'recordatorio' => $recordatorio];
    }

    public function cancelar(AgenteRecordatorio $recordatorio): bool
    {
        if (! in_array($recordatorio->estado, ['pendiente', 'enviando'], true)) {
            return false;
        }
        $recordatorio->update(['estado' => 'cancelado']);

        return true;
    }

    /** Recordatorios automáticos que tocan ahora (no se repiten: uno por evento y fecha). */
    public function generarAutomaticos(?CarbonImmutable $ahora = null): int
    {
        $ahora ??= CarbonImmutable::now();
        $creados = 0;

        AgenteEvento::where('activo', true)->with('agente.agente')->get()
            ->filter(fn (AgenteEvento $e) => $e->recordatorioAuto()['activo'] && $e->agente?->funcionando() && $e->agente->puede('eventos'))
            ->each(function (AgenteEvento $e) use ($ahora, &$creados) {
                $auto = $e->recordatorioAuto();
                $hoy = $ahora->setTimezone(AgenteEvento::ZONA);
                foreach ([$hoy->toDateString(), $hoy->addDay()->toDateString()] as $fecha) {
                    if (! $e->ocurreEl($fecha)) {
                        continue;
                    }
                    $enviar = $e->inicio($fecha)->subMinutes($auto['minutos_antes']);
                    // Ya es hora (con margen por si el scheduler estuvo detenido un rato) y el evento no empezó.
                    if ($enviar->gt($ahora) || $enviar->lt($ahora->subMinutes(30)) || ! $e->inicio($fecha)->gt($ahora)) {
                        continue;
                    }
                    $existe = AgenteRecordatorio::where('id_evento', $e->id)->whereDate('fecha_evento', $fecha)->where('origen', 'automatico')->exists();
                    if (! $existe) {
                        AgenteRecordatorio::create([
                            'id_agente_cuenta' => $e->id_agente_cuenta, 'id_evento' => $e->id, 'fecha_evento' => $fecha,
                            'enviar_en' => $enviar->utc(), 'texto' => $auto['texto'], 'destinatarios' => $auto['destinatarios'],
                            'estado' => 'pendiente', 'origen' => 'automatico',
                        ]);
                        $creados++;
                    }
                }
            });

        return $creados;
    }

    /** Pone en marcha los recordatorios cuya hora llegó. */
    public function despachar(?CarbonImmutable $ahora = null): int
    {
        $ahora ??= CarbonImmutable::now();
        $iniciados = 0;

        $ids = AgenteRecordatorio::where('estado', 'pendiente')->where('enviar_en', '<=', $ahora)->pluck('id');
        foreach ($ids as $id) {
            // Se toma uno a la vez: si el comando corre dos veces, solo uno lo pasa a "enviando".
            $tomado = AgenteRecordatorio::where('id', $id)->where('estado', 'pendiente')->update(['estado' => 'enviando']);
            if (! $tomado) {
                continue;
            }
            $r = AgenteRecordatorio::with(['evento', 'agente.agente'])->find($id);
            $this->iniciar($r, $ahora);
            $iniciados++;
        }

        return $iniciados;
    }

    private function iniciar(AgenteRecordatorio $r, CarbonImmutable $ahora): void
    {
        $evento = $r->evento;
        $fecha = $r->fecha_evento?->toDateString();
        if (! $evento || ! $fecha || ! $r->agente?->funcionando() || ! $this->instancia($r->agente)) {
            $r->update(['estado' => 'vencido']);

            return;
        }
        // Ya empezó, se desactivó o se movió a otro día: no tiene sentido recordarlo.
        if (! $evento->activo || ! $evento->ocurreEl($fecha) || ! $evento->inicio($fecha)->gt($ahora)) {
            $r->update(['estado' => 'vencido']);

            return;
        }

        $contactos = $this->eventos->destinatarios($evento, $fecha, $r->destinatarios);
        $r->update(['total' => $contactos->count(), 'estado' => $contactos->isEmpty() ? 'enviado' : 'enviando']);

        $espera = 0;
        foreach ($contactos->values() as $i => $contacto) {
            EnviarRecordatorio::dispatch($r->id, $contacto->id)->delay(now()->addSeconds($espera));
            $espera += random_int(self::PAUSA_MIN, self::PAUSA_MAX);
        }
    }

    /** Lo ejecuta el job: envía el recordatorio a una persona. */
    public function enviarA(int $recordatorioId, int $contactoId): void
    {
        $r = AgenteRecordatorio::with(['evento', 'agente.agente'])->find($recordatorioId);
        if (! $r || $r->estado !== 'enviando') {
            return; // cancelado a mitad de camino
        }
        $contacto = Contacto::find($contactoId);
        $instancia = $this->instancia($r->agente);
        $clave = $instancia ? "agente:recordatorios:{$instancia}:".now()->format('Ymd') : null;

        $ok = false;
        if ($contacto && ! $contacto->recordatorios_baja_en && $instancia && (int) Cache::get($clave, 0) < self::MAX_DIA_NUMERO) {
            $texto = self::componer($r->texto, $r->evento, $r->fecha_evento->toDateString(), $contacto).self::PIE_BAJA;
            try {
                AgenteIa::marcarPropio($instancia, $texto);
                $this->api->send($instancia, 'sendText', ['number' => $contacto->jid, 'text' => $texto, 'delay' => 1200]);
                Cache::put($clave, (int) Cache::get($clave, 0) + 1, now()->addDay());
                $ok = true;
            } catch (\Throwable $e) {
                Log::warning("Recordatorio {$r->id} a contacto {$contactoId}: ".$e->getMessage());
            }
        }

        DB::table('agente_recordatorios')->where('id', $r->id)->increment($ok ? 'enviados' : 'fallidos');
        $r->refresh();
        if ($r->estado === 'enviando' && $r->enviados + $r->fallidos >= $r->total) {
            $r->update(['estado' => 'enviado']);
        }
    }

    /** Variables: {nombre} {evento} {hora} {fecha}. Sin nombre en el contacto, el que dio al inscribirse. */
    public static function componer(string $texto, AgenteEvento $evento, string $fecha, ?Contacto $contacto): string
    {
        $nombre = trim((string) $contacto?->nombre)
            ?: trim((string) ($contacto ? AgenteInscripcion::where('id_contacto', $contacto->id)->latest('id')->value('nombre') : ''));

        return trim(strtr($texto, [
            '{nombre}' => $nombre !== '' ? explode(' ', $nombre)[0] : '',
            '{evento}' => $evento->nombre,
            '{hora}' => $evento->hora,
            '{fecha}' => EventosAgente::fechaTexto($fecha),
        ]));
    }

    /** Número desde el que se envía: el primero del agente que siga siendo de la cuenta (conectado si hay). */
    private function instancia(AgenteCuenta $agente): ?string
    {
        $dispositivos = Dispositivos::where('id_usuario', $agente->id_cuenta)->whereIn('instancia', $agente->instancias ?? [])->get(['instancia', 'estado_conexion']);

        return ($dispositivos->firstWhere('estado_conexion', 'open') ?? $dispositivos->first())?->instancia;
    }
}
