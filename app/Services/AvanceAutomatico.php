<?php

namespace App\Services;

use App\Events\CasoEntroAEtapa;
use App\Jobs\MoverEtapaAutomatica;
use App\Models\Caso;
use App\Models\Contacto;
use App\Models\Dispositivos;
use App\Models\Etapa;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Automatización "pasar a otra etapa" de cada etapa (acción {tipo: 'mover'} en etapas.acciones):
 *  - entrar: al entrar el caso a la etapa (tras la espera indicada).
 *  - mensajes: después de enviar el último mensaje automático de la etapa (si no tiene mensajes, como "entrar").
 *  - respuesta: cuando el cliente escribe estando el caso en la etapa.
 * Siempre se comprueba que el caso siga en la etapa desde el mismo momento; un tope evita bucles entre etapas.
 */
class AvanceAutomatico
{
    public const CUANDO = ['entrar', 'mensajes', 'respuesta'];

    // Como mucho esta cantidad de avances automáticos por caso en 10 minutos (evita A → B → A …).
    private const TOPE = 5;

    public function __construct(private Crm $crm) {}

    /** Listener de CasoEntroAEtapa (ProgramarMensajesEtapa). */
    public function alEntrar(CasoEntroAEtapa $evento): void
    {
        $caso = $evento->caso;
        $etapa = $caso->etapa;
        $regla = $etapa?->mover();
        if (! $regla || ! $regla['activo'] || $regla['cuando'] === 'respuesta') {
            return;
        }
        // "Después de los mensajes": lo programa el último mensaje al enviarse. Sin mensajes que enviar, cuenta como "al entrar".
        if ($regla['cuando'] === 'mensajes' && self::ultimoMensaje($etapa) !== null && $caso->instancia && $caso->id_contacto) {
            return;
        }
        $this->programar($caso, $etapa, $regla['minutos'], $caso->etapa_desde?->toIso8601String());
    }

    /** Lo llama EnviarMensajeEtapa después de enviar el mensaje $indice. */
    public function trasMensaje(Caso $caso, Etapa $etapa, int $indice, ?string $desde): void
    {
        $regla = $etapa->mover();
        if ($regla && $regla['activo'] && $regla['cuando'] === 'mensajes' && self::ultimoMensaje($etapa) === $indice) {
            $this->programar($caso, $etapa, $regla['minutos'], $desde);
        }
    }

    /** Webhook: el cliente escribió. Nunca lanza excepciones. */
    public function alResponder(Dispositivos $dispositivo, array $mensaje): void
    {
        $jid = (string) ($mensaje['jid'] ?? '');
        if ($mensaje['deMi'] || $mensaje['tipo'] === 'reaccion' || ! (str_ends_with($jid, '@lid') || str_ends_with($jid, '@s.whatsapp.net'))) {
            return;
        }
        try {
            $contacto = Contacto::where('id_cuenta', $dispositivo->id_usuario)->where('jid', $jid)->first();
            $caso = $contacto ? Caso::where('id_contacto', $contacto->id)->where('estado', 'abierto')->with('etapa')->latest('id')->first() : null;
            $regla = $caso?->etapa?->mover();
            if ($regla && $regla['activo'] && $regla['cuando'] === 'respuesta') {
                $this->programar($caso, $caso->etapa, 0, $caso->etapa_desde?->toIso8601String());
            }
        } catch (\Throwable $e) {
            Log::warning('Avance automático: '.$e->getMessage());
        }
    }

    /** Lo ejecuta el job MoverEtapaAutomatica. */
    public function ejecutar(int $casoId, int $etapaId, ?string $desde): void
    {
        $caso = Caso::with('etapa')->find($casoId);
        if (! $caso || $caso->id_etapa !== $etapaId || ! $caso->etapa || in_array($caso->estado, ['cola', 'descartado'], true)) {
            return;
        }
        // Margen de 2 s: la base de datos redondea los microsegundos.
        if ($desde && (! $caso->etapa_desde || abs($caso->etapa_desde->diffInSeconds(Carbon::parse($desde), false)) > 2)) {
            return;
        }
        $regla = $caso->etapa->mover();
        $destino = $regla && $regla['activo'] ? $caso->etapa->destinoMover() : null;
        if (! $destino) {
            return;
        }

        $clave = "crm:avance-auto:{$caso->id}";
        Cache::add($clave, 0, now()->addMinutes(10));
        if (Cache::increment($clave) > self::TOPE) {
            $this->crm->evento($caso, null, 'automatizacion', 'Se detuvo el avance automático: el caso cambió de etapa demasiadas veces seguidas. Revisa las reglas del embudo.', ['error' => true]);

            return;
        }

        $porque = ['entrar' => $regla['minutos'] > 0 ? 'pasó el tiempo de espera' : 'al entrar a la etapa', 'mensajes' => 'después de enviar los mensajes automáticos', 'respuesta' => 'el cliente respondió'][$regla['cuando']];
        $this->crm->moverAutomatico($caso, $destino, $porque);
    }

    private function programar(Caso $caso, Etapa $etapa, int $minutos, ?string $desde): void
    {
        $job = new MoverEtapaAutomatica($caso->id, $etapa->id, $desde);
        dispatch($minutos > 0 ? $job->delay(now()->addMinutes($minutos)) : $job);
    }

    /** Índice del mensaje activo que sale último (mayor espera; a igual espera, el último de la lista). */
    public static function ultimoMensaje(Etapa $etapa): ?int
    {
        $ultimo = null;
        foreach ($etapa->mensajes() as $i => $m) {
            if ($m['activo'] && ($ultimo === null || $m['minutos'] >= $etapa->mensajes()[$ultimo]['minutos'])) {
                $ultimo = $i;
            }
        }

        return $ultimo;
    }
}
