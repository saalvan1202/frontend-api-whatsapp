<?php

namespace App\Services;

use App\Models\AgenteCuenta;
use App\Models\AgenteEvento;
use App\Models\AgenteRecordatorio;
use App\Models\Contacto;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

/**
 * Acciones que la IA del agente puede pedir (Gemini devuelve "acciones"; aquí se validan y ejecutan).
 * La IA nunca escribe directo en la base: todo pasa por EventosAgente / RecordatoriosAgente.
 *
 *  - Cliente: inscribir, cancelar_inscripcion, baja_recordatorios.
 *  - Administrador del bot (números de agentes_cuenta.admins): además consultar_inscritos, consultar_habituales,
 *    listar_recordatorios, programar_recordatorio, cancelar_recordatorio, configurar_automatico, inscribir a otros.
 *    Lo que envía mensajes a mucha gente (programar, configurar) queda pendiente hasta que el admin responde "sí".
 *
 * $ctx: {contacto: ?Contacto, admin: bool, simular: bool, clave: string (de la confirmación pendiente), usuario: ?int}
 */
class HerramientasAgente
{
    private const CLIENTE = ['inscribir', 'cancelar_inscripcion', 'baja_recordatorios'];

    private const ADMIN = [
        'inscribir', 'cancelar_inscripcion', 'consultar_inscritos', 'consultar_habituales', 'listar_recordatorios',
        'programar_recordatorio', 'cancelar_recordatorio', 'configurar_automatico',
    ];

    private const CONFIRMAR_TTL = 15;

    public function __construct(private EventosAgente $eventos, private RecordatoriosAgente $recordatorios) {}

    /** Esquema de "acciones" para Gemini, o null si el agente no tiene herramientas. */
    public function esquema(AgenteCuenta $agente, bool $admin): ?array
    {
        if (! $agente->puede('eventos')) {
            return null;
        }

        return [
            'type' => 'ARRAY',
            'items' => [
                'type' => 'OBJECT',
                'properties' => [
                    'tipo' => ['type' => 'STRING', 'enum' => $admin ? self::ADMIN : self::CLIENTE],
                    'evento_id' => ['type' => 'INTEGER'],
                    'fecha' => ['type' => 'STRING', 'description' => 'Fecha del evento, AAAA-MM-DD'],
                    'nombre' => ['type' => 'STRING'],
                    'telefono' => ['type' => 'STRING'],
                    'enviar_en' => ['type' => 'STRING', 'description' => 'AAAA-MM-DD HH:MM, hora de Lima'],
                    'texto' => ['type' => 'STRING'],
                    'destinatarios' => ['type' => 'STRING', 'enum' => ['inscritos', 'habituales', 'ambos']],
                    'minutos_antes' => ['type' => 'INTEGER'],
                    'activo' => ['type' => 'BOOLEAN'],
                    'recordatorio_id' => ['type' => 'INTEGER'],
                ],
                'required' => ['tipo'],
            ],
        ];
    }

    /** Instrucciones de uso de las acciones para el prompt. */
    public function instrucciones(AgenteCuenta $agente, bool $admin): string
    {
        if (! $agente->puede('eventos')) {
            return '';
        }

        $cliente = <<<'TXT'
ACCIONES (en "acciones"; normalmente vacío):
- inscribir {evento_id, fecha, nombre}: cuando el cliente quiere ir a un evento en una fecha. Antes necesitas su nombre
  (pregúntalo si no lo sabes) y la fecha (si no la dice, ofrécele la próxima). Usa solo fechas de "Próximas fechas".
- cancelar_inscripcion {evento_id, fecha}: si avisa que ya no irá.
- baja_recordatorios {}: si pide no recibir más recordatorios.
No digas que quedó inscrito hasta ver el RESULTADO DE LAS ACCIONES. Si un evento tiene PROMOCIONAR: sí, menciónalo de
forma natural cuando encaje (al hablar de horarios o planes, o al despedirte), una sola vez por conversación.
TXT;
        if (! $admin) {
            return $cliente;
        }

        return <<<'TXT'
ACCIONES DE ADMINISTRADOR (en "acciones"; puedes pedir varias):
- consultar_inscritos {evento_id, fecha}: lista de inscritos de esa fecha.
- consultar_habituales {evento_id}: quiénes vienen seguido (últimos 30 días).
- listar_recordatorios {}: recordatorios programados.
- programar_recordatorio {evento_id, fecha, enviar_en, texto, destinatarios}: fecha = día del evento; enviar_en =
  "AAAA-MM-DD HH:MM" (hora de Lima, antes del evento). Si dice "ahora", usa la hora actual. Si no da texto, deja texto
  vacío (se usa el del evento). El texto puede usar {nombre} {evento} {hora} {fecha}. destinatarios por defecto "ambos".
- cancelar_recordatorio {recordatorio_id}.
- configurar_automatico {evento_id, activo, minutos_antes, destinatarios, texto}: recordatorio automático antes de cada fecha.
- inscribir {evento_id, fecha, nombre, telefono} / cancelar_inscripcion {evento_id, fecha, telefono}: por otra persona.
Programar y configurar quedan pendientes: el sistema le pedirá al administrador que confirme con "sí".
Si falta un dato imprescindible (qué evento, qué día, a qué hora), pregúntalo en vez de suponer.
Responde con los datos reales del RESULTADO DE LAS ACCIONES; las listas, con guiones (nombre y teléfono).
TXT;
    }

    /**
     * Ejecuta las acciones pedidas por la IA. Devuelve el resultado de cada una (texto para la segunda llamada).
     *
     * @return string[]
     */
    public function ejecutar(AgenteCuenta $agente, array $acciones, array $ctx): array
    {
        $permitidas = $ctx['admin'] ? self::ADMIN : self::CLIENTE;
        $resultados = [];

        foreach (array_slice($acciones, 0, 5) as $a) {
            $tipo = (string) ($a['tipo'] ?? '');
            if (! in_array($tipo, $permitidas, true)) {
                $resultados[] = "{$tipo}: acción no permitida.";

                continue;
            }
            try {
                $resultados[] = "{$tipo}: ".$this->una($agente, $tipo, $a, $ctx);
            } catch (\Throwable $e) {
                $resultados[] = "{$tipo}: error ({$e->getMessage()}).";
            }
        }

        return $resultados;
    }

    private function una(AgenteCuenta $agente, string $tipo, array $a, array $ctx): string
    {
        $simular = (bool) ($ctx['simular'] ?? false);
        /** @var ?Contacto $contacto */
        $contacto = $ctx['contacto'] ?? null;

        if ($tipo === 'baja_recordatorios') {
            if ($contacto && ! $simular) {
                $contacto->update(['recordatorios_baja_en' => now()]);
            }

            return 'Listo: ya no recibirá recordatorios.';
        }
        if ($tipo === 'listar_recordatorios') {
            $lista = $agente->recordatorios()->whereIn('estado', ['pendiente', 'enviando'])->with('evento:id,nombre')->orderBy('enviar_en')->limit(15)->get();

            return $lista->isEmpty() ? 'No hay recordatorios pendientes.' : $lista->map(fn (AgenteRecordatorio $r) => "#{$r->id} {$r->evento?->nombre} del "
                .$r->fecha_evento?->toDateString().', se envía '.$r->enviar_en->setTimezone(AgenteEvento::ZONA)->format('Y-m-d H:i')
                ." a {$r->destinatarios} ({$r->origen}, {$r->estado})")->implode('; ');
        }
        if ($tipo === 'cancelar_recordatorio') {
            $r = $agente->recordatorios()->find((int) ($a['recordatorio_id'] ?? 0));
            if (! $r) {
                return 'No existe ese recordatorio.';
            }
            if ($simular) {
                return "(Prueba: no se guardó) Se cancelaría el recordatorio #{$r->id}.";
            }

            return $this->recordatorios->cancelar($r) ? "Recordatorio #{$r->id} cancelado." : "El recordatorio #{$r->id} ya estaba {$r->estado}.";
        }

        $evento = $agente->eventos()->find((int) ($a['evento_id'] ?? 0));
        if (! $evento) {
            return 'Evento no encontrado. Eventos: '.$agente->eventos()->get(['id', 'nombre'])->map(fn ($e) => "{$e->id} {$e->nombre}")->implode(', ');
        }
        $fecha = (string) ($a['fecha'] ?? '');

        return match ($tipo) {
            'inscribir' => $this->eventos->inscribir(
                $evento, $fecha, (string) ($a['nombre'] ?? ''),
                $ctx['admin'] && ! empty($a['telefono']) ? null : $contacto,
                $ctx['admin'] ? ($a['telefono'] ?? null) : null,
                $ctx['admin'] ? 'admin' : 'bot',
                $simular,
            )['mensaje'],
            'cancelar_inscripcion' => $this->eventos->cancelar(
                $evento, $fecha,
                $ctx['admin'] && ! empty($a['telefono']) ? EventosAgente::buscarContacto($agente->id_cuenta, (string) $a['telefono']) : $contacto,
                $simular,
            )['mensaje'],
            'consultar_inscritos' => $this->listaInscritos($evento, $fecha),
            'consultar_habituales' => $this->listaHabituales($agente, $evento),
            'programar_recordatorio', 'configurar_automatico' => $this->pendiente($agente, $tipo, $evento, $a, $ctx),
        };
    }

    private function listaInscritos(AgenteEvento $evento, string $fecha): string
    {
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha)) {
            $fecha = $evento->proximasFechas(1)[0] ?? CarbonImmutable::now(AgenteEvento::ZONA)->toDateString();
        }
        $lista = $this->eventos->inscritos($evento, $fecha);

        return "{$evento->nombre} del ".EventosAgente::fechaTexto($fecha).': '.$lista->count().' inscritos'
            .($evento->cupo ? " de {$evento->cupo}" : '').'. '
            .$lista->map(fn ($i) => $i->nombre.($i->telefono ? " (+{$i->telefono})" : ''))->implode('; ');
    }

    private function listaHabituales(AgenteCuenta $agente, AgenteEvento $evento): string
    {
        $lista = $this->eventos->habituales($evento, (int) $agente->habituales_minimo);

        return "Habituales de {$evento->nombre} (al menos {$agente->habituales_minimo} veces en 30 días): ".$lista->count().'. '
            .$lista->map(fn ($h) => "{$h['nombre']}".($h['telefono'] ? " (+{$h['telefono']})" : '')." — {$h['veces']} veces")->implode('; ');
    }

    /** Programar / configurar: se valida ahora y se guarda pendiente hasta que el admin confirme. */
    private function pendiente(AgenteCuenta $agente, string $tipo, AgenteEvento $evento, array $a, array $ctx): string
    {
        $destinatarios = in_array($a['destinatarios'] ?? null, ['inscritos', 'habituales', 'ambos'], true) ? $a['destinatarios'] : 'ambos';

        if ($tipo === 'configurar_automatico') {
            $activo = (bool) ($a['activo'] ?? true);
            $minutos = max(5, min(1440, (int) ($a['minutos_antes'] ?? 60)));
            $accion = ['tipo' => $tipo, 'evento_id' => $evento->id, 'activo' => $activo, 'minutos_antes' => $minutos, 'destinatarios' => $destinatarios, 'texto' => trim((string) ($a['texto'] ?? ''))];
            $resumen = $activo
                ? "Activar el recordatorio automático del {$evento->nombre}: {$minutos} min antes de cada fecha, a {$destinatarios}."
                : "Desactivar el recordatorio automático del {$evento->nombre}.";
        } else {
            $fecha = (string) ($a['fecha'] ?? '');
            try {
                $enviar = CarbonImmutable::createFromFormat('Y-m-d H:i', trim((string) ($a['enviar_en'] ?? '')), AgenteEvento::ZONA);
            } catch (\Throwable) {
                $enviar = null;
            }
            if (! $enviar || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha)) {
                return 'Faltan la fecha del evento o la hora de envío (AAAA-MM-DD HH:MM).';
            }
            // Validación completa (sin guardar) para que el admin confirme algo que sí se puede hacer.
            $prueba = $this->recordatorios->programar($evento, $fecha, $enviar, (string) ($a['texto'] ?? ''), $destinatarios, 'admin', null, simular: true);
            if (! $prueba['ok']) {
                return $prueba['mensaje'];
            }
            $accion = ['tipo' => $tipo, 'evento_id' => $evento->id, 'fecha' => $fecha, 'enviar_en' => $enviar->format('Y-m-d H:i'), 'texto' => trim((string) ($a['texto'] ?? '')), 'destinatarios' => $destinatarios];
            $resumen = str_replace('(Prueba: no se guardó) ', '', $prueba['mensaje']);
            $texto = trim((string) ($a['texto'] ?? '')) ?: $evento->recordatorioAuto()['texto'];
            $resumen .= " Mensaje: «{$texto}».";
        }

        Cache::put($ctx['clave'], ['accion' => $accion, 'resumen' => $resumen], now()->addMinutes(self::CONFIRMAR_TTL));

        return "PENDIENTE DE CONFIRMACIÓN: {$resumen} Pide al administrador que responda «sí» para confirmar o «no» para cancelar.";
    }

    /**
     * Si hay una acción pendiente y el admin responde sí/no, se resuelve sin pasar por la IA.
     *
     * @return string[]|null mensajes a enviar, o null si el texto no es una confirmación
     */
    public function confirmar(AgenteCuenta $agente, array $ctx, string $texto): ?array
    {
        $pendiente = Cache::get($ctx['clave']);
        if (! $pendiente) {
            return null;
        }
        $t = trim(mb_strtolower(preg_replace('/[^\p{L}\s]/u', '', $texto)));
        $si = (bool) preg_match('/^(si|sí|sii+|confirmo|confirmar|dale|ok|okey|de acuerdo|hazlo|correcto)\b/u', $t);
        $no = (bool) preg_match('/^(no|cancela|cancelar|mejor no|olvidalo|olvídalo)\b/u', $t);
        if (! $si && ! $no) {
            return null;
        }
        Cache::forget($ctx['clave']);
        if ($no) {
            return ['Listo, no hice nada.'];
        }

        $a = $pendiente['accion'];
        $evento = $agente->eventos()->find($a['evento_id']);
        if (! $evento) {
            return ['No encontré el evento, no se pudo hacer.'];
        }
        $simular = (bool) ($ctx['simular'] ?? false);

        if ($a['tipo'] === 'configurar_automatico') {
            if (! $simular) {
                $evento->update(['recordatorio' => [
                    'activo' => $a['activo'], 'minutos_antes' => $a['minutos_antes'], 'destinatarios' => $a['destinatarios'],
                    'texto' => $a['texto'] ?: $evento->recordatorioAuto()['texto'],
                ]]);
            }

            return [($simular ? '(Prueba: no se guardó) ' : '').'✅ Hecho. '.$pendiente['resumen']];
        }

        $r = $this->recordatorios->programar(
            $evento, $a['fecha'], CarbonImmutable::createFromFormat('Y-m-d H:i', $a['enviar_en'], AgenteEvento::ZONA),
            $a['texto'], $a['destinatarios'], 'admin', $ctx['usuario'] ?? null, $simular,
        );

        return [$r['ok'] ? '✅ '.$r['mensaje'] : 'No se pudo programar: '.$r['mensaje']];
    }
}
