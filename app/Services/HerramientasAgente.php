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
 *    Con cualquier agente que tenga la capacidad "admin", también cambia datos y ofertas (actualizar_dato) y, si hay
 *    eventos, los crea y edita (GestionAgente). Lo que cambia algo o envía mensajes a mucha gente (programar,
 *    configurar, GestionAgente::TIPOS) queda pendiente hasta que el admin responde "sí".
 *
 * $ctx: {contacto: ?Contacto, nombre: ?string, admin: bool, simular: bool, clave: string (de la confirmación pendiente), usuario: ?int}
 */
class HerramientasAgente
{
    private const CLIENTE = ['inscribir', 'cancelar_inscripcion', 'baja_recordatorios'];

    private const ADMIN = [
        'inscribir', 'cancelar_inscripcion', 'consultar_inscritos', 'consultar_habituales', 'listar_recordatorios',
        'programar_recordatorio', 'cancelar_recordatorio', 'configurar_automatico', 'crear_evento', 'editar_evento',
    ];

    private const CONFIRMAR_TTL = 15;

    /** Acciones de este turno que esperan el "sí" del administrador. */
    private array $pendientes = [];

    public function __construct(private EventosAgente $eventos, private RecordatoriosAgente $recordatorios, private GestionAgente $gestion) {}

    /** Acciones que puede pedir quien escribe, según las capacidades de la plantilla. */
    private function permitidas(AgenteCuenta $agente, bool $admin): array
    {
        return [
            ...($admin && $agente->puede('admin') ? ['actualizar_dato'] : []),
            ...($agente->puede('eventos') ? ($admin ? self::ADMIN : self::CLIENTE) : []),
        ];
    }

    /** Esquema de "acciones" para Gemini, o null si el agente no tiene herramientas. */
    public function esquema(AgenteCuenta $agente, bool $admin): ?array
    {
        $tipos = $this->permitidas($agente, $admin);
        if (! $tipos) {
            return null;
        }

        // Los cambios del administrador llevan su propio esquema; las demás acciones comparten uno.
        $formas = array_values(array_intersect_key($this->esquemasGestion($agente), array_flip($tipos)));
        $comunes = array_values(array_diff($tipos, GestionAgente::TIPOS));
        if ($comunes) {
            $formas[] = [
                'type' => 'OBJECT',
                'properties' => [
                    'tipo' => ['type' => 'STRING', 'enum' => $comunes],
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
            ];
        }

        return ['type' => 'ARRAY', 'items' => count($formas) === 1 ? $formas[0] : ['anyOf' => $formas]];
    }

    /**
     * Esquema de cada cambio del administrador. Todos los campos son obligatorios pero admiten null: con campos
     * opcionales la IA los omite (creaba eventos sin días ni hora).
     */
    private function esquemasGestion(AgenteCuenta $agente): array
    {
        $evento = [
            'nombre' => ['type' => 'STRING', 'nullable' => true],
            'dias' => ['type' => 'ARRAY', 'nullable' => true, 'items' => ['type' => 'INTEGER'], 'description' => 'Si se repite cada semana: 1 = lunes … 7 = domingo'],
            'fecha' => ['type' => 'STRING', 'nullable' => true, 'description' => 'Si es una sola vez: AAAA-MM-DD'],
            'hora' => ['type' => 'STRING', 'nullable' => true, 'description' => 'HH:MM en 24 horas'],
            'duracion_minutos' => ['type' => 'INTEGER', 'nullable' => true],
            'cupo' => ['type' => 'INTEGER', 'nullable' => true, 'description' => '0 = quitar el límite'],
            'descripcion' => ['type' => 'STRING', 'nullable' => true],
            'promocionar' => ['type' => 'BOOLEAN', 'nullable' => true],
        ];
        $forma = fn (string $tipo, array $campos) => [
            'type' => 'OBJECT',
            'properties' => $campos = ['tipo' => ['type' => 'STRING', 'enum' => [$tipo]], ...$campos],
            'required' => array_keys($campos),
            'propertyOrdering' => array_keys($campos),
        ];

        return [
            'actualizar_dato' => $forma('actualizar_dato', [
                'clave' => ['type' => 'STRING', 'enum' => array_column($agente->camposEditables(), 'clave')],
                'valor' => ['type' => 'STRING', 'description' => 'Texto completo nuevo del dato'],
            ]),
            'crear_evento' => $forma('crear_evento', $evento),
            'editar_evento' => $forma('editar_evento', ['evento_id' => ['type' => 'INTEGER'], ...$evento, 'activo' => ['type' => 'BOOLEAN', 'nullable' => true]]),
        ];
    }

    /** Instrucciones de uso de las acciones para el prompt. */
    public function instrucciones(AgenteCuenta $agente, bool $admin): string
    {
        $datos = $admin && $agente->puede('admin') ? $this->instruccionesDatos($agente) : '';
        if (! $agente->puede('eventos')) {
            return $datos;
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

        return $datos.<<<'TXT'


ACCIONES DE EVENTOS (solo para el administrador, en "acciones"; puedes pedir varias):
- crear_evento {nombre, hora, dias o fecha, duracion_minutos, cupo, descripcion, promocionar}: si se repite cada semana
  usa dias (1 = lunes … 7 = domingo); si es una sola vez usa fecha (AAAA-MM-DD) y no pongas dias. Imprescindibles: nombre,
  hora y días o fecha. Lo que no dijo va en null (por defecto 60 min, sin límite de cupos): no se lo preguntes.
- editar_evento {evento_id, lo que cambia y null en lo demás}: también activo = false para desactivarlo o suspenderlo y activo = true
  para volver a activarlo; cupo = 0 quita el límite. El cambio vale para todas
  las fechas del evento: no preguntes desde cuándo ni para qué fecha, pide la acción de una vez. Si pide cambiar solo un
  día suelto, dile que eso no se puede. No se pueden borrar eventos por aquí: ofrece desactivarlo (se borra
  en el panel de Hilead).
- consultar_inscritos {evento_id, fecha}: lista de inscritos de esa fecha.
- consultar_habituales {evento_id}: quiénes vienen seguido (últimos 30 días).
- listar_recordatorios {}: recordatorios programados.
- programar_recordatorio {evento_id, fecha, enviar_en, texto, destinatarios}: fecha = día del evento; enviar_en =
  "AAAA-MM-DD HH:MM" (hora de Lima, antes del evento). Si dice "ahora", usa la hora actual. Si no da texto, deja texto
  vacío (se usa el del evento). El texto puede usar {nombre} {evento} {hora} {fecha}. destinatarios por defecto "ambos".
- cancelar_recordatorio {recordatorio_id}.
- configurar_automatico {evento_id, activo, minutos_antes, destinatarios, texto}: recordatorio automático antes de cada fecha.
- inscribir {evento_id, fecha, nombre, telefono} / cancelar_inscripcion {evento_id, fecha, telefono}: por otra persona.
Programar, configurar, crear y editar quedan pendientes: el sistema le pedirá al administrador que confirme con "sí".
Si falta un dato imprescindible (qué evento, qué día, a qué hora), pregúntalo en vez de suponer.
Responde con los datos reales del RESULTADO DE LAS ACCIONES; las listas, con guiones (nombre y teléfono).
TXT;
    }

    private function instruccionesDatos(AgenteCuenta $agente): string
    {
        $campos = collect($agente->camposEditables())->map(fn ($c) => "{$c['clave']} = {$c['etiqueta']}"
            .(trim((string) ($agente->datos[$c['clave']] ?? '')) === '' ? ' (vacío)' : ''))->implode('; ');

        return <<<TXT
CAMBIAR DATOS DEL NEGOCIO (solo para el administrador, en "acciones"):
- actualizar_dato {clave, valor}: cuando pide cambiar, agregar o quitar información del negocio (dirección, horario,
  precios, ofertas…). Claves: {$campos}.
  valor reemplaza todo el dato: escribe el texto COMPLETO como debe quedar. Parte del valor actual (en DATOS DEL NEGOCIO),
  cambia solo lo que pidió y copia el resto igual, con sus saltos de línea. Para vaciar un dato, valor = "".
  No agregues nada que el administrador no haya dicho. Si no está claro qué dato o qué valor, pregúntalo.
- El cambio no se guarda hasta que confirme con "sí" (el sistema se lo pide). Nunca digas que algo quedó cambiado,
  guardado o creado si no pediste la acción. Si pide cambiar algo que no está en estas claves (indicaciones, tono,
  documentos), dile que eso se cambia en el panel de Hilead.
TXT;
    }

    /**
     * Ejecuta las acciones pedidas por la IA. Devuelve el resultado de cada una (texto para la segunda llamada).
     *
     * @return string[]
     */
    public function ejecutar(AgenteCuenta $agente, array $acciones, array $ctx): array
    {
        $permitidas = $this->permitidas($agente, (bool) $ctx['admin']);
        $resultados = [];
        $this->pendientes = [];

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
        if ($this->pendientes) {
            Cache::put($ctx['clave'], ['lista' => array_values($this->pendientes)], now()->addMinutes(self::CONFIRMAR_TTL));
        }

        return $resultados;
    }

    private function una(AgenteCuenta $agente, string $tipo, array $a, array $ctx): string
    {
        $simular = (bool) ($ctx['simular'] ?? false);
        /** @var ?Contacto $contacto */
        $contacto = $ctx['contacto'] ?? null;

        if (in_array($tipo, GestionAgente::TIPOS, true)) {
            $cambio = $this->gestion->preparar($agente, $tipo, $a);
            if (isset($cambio['error'])) {
                return $cambio['error'];
            }
            // Dos cambios del mismo dato o evento en un turno: vale el último.
            $this->pendientes[$cambio['llave']] = ['accion' => $cambio, 'resumen' => $cambio['texto']];

            return "PENDIENTE DE CONFIRMACIÓN: {$cambio['texto']}";
        }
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

        $this->pendientes[] = ['accion' => $accion, 'resumen' => $resumen];

        return "PENDIENTE DE CONFIRMACIÓN: {$resumen} Pide al administrador que responda «sí» para confirmar o «no» para cancelar.";
    }

    /** Pregunta de confirmación escrita por el sistema, si en este turno se pidió cambiar datos o eventos. */
    public function textoPorConfirmar(array $ctx): ?string
    {
        if (! collect($this->pendientes)->contains(fn ($p) => in_array($p['accion']['tipo'], GestionAgente::TIPOS, true))) {
            return null;
        }

        return "Voy a hacer este cambio:\n\n".implode("\n\n", array_column($this->pendientes, 'resumen'))."\n\n¿Confirmas? Responde *sí* o *no*.";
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
        // "Sí, pero a las 8" no es una confirmación: es otro pedido.
        $si = $si && ! preg_match('/\b(pero|mejor|excepto|menos|espera|cambia)\b/u', $t);
        // Se resuelve o se descarta: si habla de otra cosa, un "ok" posterior no debe aplicar un cambio viejo.
        Cache::forget($ctx['clave']);
        if (! $si && ! $no) {
            return null;
        }
        if ($no) {
            return ['Listo, no hice nada.'];
        }

        $mensajes = [];
        foreach ($pendiente['lista'] ?? [$pendiente] as $p) {
            $mensajes[] = in_array($p['accion']['tipo'], GestionAgente::TIPOS, true)
                ? $this->gestion->aplicar($agente, $p['accion'], self::autor($ctx), (bool) ($ctx['simular'] ?? false))
                : $this->confirmarRecordatorio($agente, $ctx, $p);
        }

        return [implode("\n", $mensajes)];
    }

    private static function autor(array $ctx): ?string
    {
        $telefono = $ctx['contacto']?->telefono;

        return trim(($ctx['nombre'] ?? '').($telefono ? " (+{$telefono})" : '')) ?: null;
    }

    private function confirmarRecordatorio(AgenteCuenta $agente, array $ctx, array $pendiente): string
    {
        $a = $pendiente['accion'];
        $evento = $agente->eventos()->find($a['evento_id']);
        if (! $evento) {
            return 'No encontré el evento, no se pudo hacer.';
        }
        $simular = (bool) ($ctx['simular'] ?? false);

        if ($a['tipo'] === 'configurar_automatico') {
            if (! $simular) {
                $evento->update(['recordatorio' => [
                    'activo' => $a['activo'], 'minutos_antes' => $a['minutos_antes'], 'destinatarios' => $a['destinatarios'],
                    'texto' => $a['texto'] ?: $evento->recordatorioAuto()['texto'],
                ]]);
            }

            return ($simular ? '(Prueba: no se guardó) ' : '').'✅ Hecho. '.$pendiente['resumen'];
        }

        $r = $this->recordatorios->programar(
            $evento, $a['fecha'], CarbonImmutable::createFromFormat('Y-m-d H:i', $a['enviar_en'], AgenteEvento::ZONA),
            $a['texto'], $a['destinatarios'], 'admin', $ctx['usuario'] ?? null, $simular,
        );

        return $r['ok'] ? '✅ '.$r['mensaje'] : 'No se pudo programar: '.$r['mensaje'];
    }
}
