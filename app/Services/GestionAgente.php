<?php

namespace App\Services;

use App\Models\AgenteCambio;
use App\Models\AgenteCuenta;
use App\Models\AgenteEvento;
use App\Models\AgenteInscripcion;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * Cambios que pide un administrador del bot por WhatsApp: datos del negocio (dirección, precios, ofertas…) y eventos.
 *
 * preparar() valida y devuelve el cambio con su texto de confirmación, sin guardar nada; aplicar() lo guarda cuando
 * el administrador responde "sí" y lo anota en agente_cambios. El texto de confirmación lo arma el sistema (no la
 * IA), para que el administrador confirme exactamente lo que se va a guardar.
 */
class GestionAgente
{
    public const TIPOS = ['actualizar_dato', 'crear_evento', 'editar_evento'];

    private const MAX_DATO = 5000;

    // Hasta cuánto texto de cada lado se muestra al confirmar.
    private const MAX_MUESTRA = 1500;

    /**
     * @return array{error: string}|array{tipo: string, llave: string, texto: string, que: string, antes: ?string, despues: string, ...}
     */
    public function preparar(AgenteCuenta $agente, string $tipo, array $a): array
    {
        return match ($tipo) {
            'actualizar_dato' => $this->prepararDato($agente, $a),
            'crear_evento' => $this->prepararEvento($agente, null, $a),
            'editar_evento' => ($evento = $agente->eventos()->find((int) ($a['evento_id'] ?? 0)))
                ? $this->prepararEvento($agente, $evento, $a)
                : ['error' => 'Evento no encontrado. Eventos: '.$agente->eventos()->get(['id', 'nombre'])->map(fn ($e) => "{$e->id} {$e->nombre}")->implode(', ')],
        };
    }

    /** Guarda un cambio ya confirmado. Devuelve el mensaje para el administrador. */
    public function aplicar(AgenteCuenta $agente, array $cambio, ?string $autor, bool $simular): string
    {
        return DB::transaction(function () use ($agente, $cambio, $autor, $simular) {
            // Bloqueado: el valor no puede cambiar entre que se compara y se guarda.
            $actual = AgenteCuenta::with('agente')->lockForUpdate()->findOrFail($agente->id);
            $evento = null;

            if ($cambio['tipo'] === 'actualizar_dato') {
                if (! $actual->campoEditable($cambio['clave'])) {
                    return "No se pudo cambiar *{$cambio['que']}*: ese dato ya no existe.";
                }
                $vigente = trim((string) ($actual->datos[$cambio['clave']] ?? ''));
            } elseif ($cambio['tipo'] === 'editar_evento') {
                $evento = $actual->eventos()->lockForUpdate()->find($cambio['evento_id']);
                if (! $evento) {
                    return "No se pudo cambiar *{$cambio['que']}*: el evento ya no existe.";
                }
                $vigente = self::describir($evento);
            } else {
                $vigente = null;
            }
            // Alguien lo cambió (en el panel u otro administrador) después de mostrar la confirmación.
            if ($vigente !== $cambio['antes']) {
                return "No cambié *{$cambio['que']}* porque alguien lo modificó mientras tanto. Pídemelo otra vez.";
            }

            if ($simular) {
                return "(Prueba: no se guardó) ✅ {$cambio['que']}";
            }

            if ($cambio['tipo'] === 'actualizar_dato') {
                $datos = [...($actual->datos ?? []), $cambio['clave'] => $cambio['despues']];
                $actual->update(['datos' => array_filter($datos, fn ($v) => trim((string) $v) !== '')]);
            } elseif ($evento) {
                $evento->update($cambio['datos']);
            } else {
                $actual->eventos()->create($cambio['datos']);
            }

            AgenteCambio::create([
                'id_agente_cuenta' => $actual->id,
                'tipo' => $cambio['tipo'] === 'actualizar_dato' ? 'dato' : 'evento',
                'que' => mb_substr($cambio['que'], 0, 120),
                'antes' => $cambio['antes'],
                'despues' => $cambio['despues'],
                'autor' => $autor ? mb_substr($autor, 0, 160) : null,
            ]);

            return match ($cambio['tipo']) {
                'actualizar_dato' => "✅ Listo, *{$cambio['que']}* quedó actualizado.",
                'crear_evento' => "✅ Evento *{$cambio['que']}* creado.",
                'editar_evento' => "✅ Evento *{$cambio['que']}* actualizado.",
            };
        });
    }

    // ───────────────────────── Datos del negocio ─────────────────────────

    private function prepararDato(AgenteCuenta $agente, array $a): array
    {
        $campo = $agente->campoEditable((string) ($a['clave'] ?? ''));
        if (! $campo) {
            return ['error' => 'Ese dato no existe. Datos: '.collect($agente->camposEditables())->map(fn ($c) => "{$c['clave']} ({$c['etiqueta']})")->implode(', ')];
        }
        if (! array_key_exists('valor', $a)) {
            return ['error' => "Falta el nuevo valor de {$campo['etiqueta']}."];
        }
        $valor = trim((string) $a['valor']);
        $antes = trim((string) ($agente->datos[$campo['clave']] ?? ''));
        if ($valor === '' && $campo['requerido']) {
            return ['error' => "{$campo['etiqueta']} es obligatorio, no se puede dejar vacío."];
        }
        if (mb_strlen($valor) > self::MAX_DATO) {
            return ['error' => "{$campo['etiqueta']} es demasiado largo (máximo ".self::MAX_DATO.' caracteres).'];
        }
        if ($valor === $antes) {
            return ['error' => "{$campo['etiqueta']} ya está así, no hay nada que cambiar."];
        }

        return [
            'tipo' => 'actualizar_dato', 'llave' => "dato:{$campo['clave']}", 'clave' => $campo['clave'],
            'que' => $campo['etiqueta'], 'antes' => $antes, 'despues' => $valor,
            'texto' => "*{$campo['etiqueta']}*\n".self::comparar($antes, $valor),
        ];
    }

    /** Antes / ahora. En textos de varias líneas (precios, horarios) solo las líneas que cambian. */
    private static function comparar(string $antes, string $despues): string
    {
        $lineas = fn (string $t) => array_values(array_filter(array_map('trim', explode("\n", $t)), fn ($l) => $l !== ''));
        $a = $lineas($antes);
        $d = $lineas($despues);
        if (count($a) > 1 && count($d) > 0) {
            $quitadas = array_diff($a, $d);
            $nuevas = array_diff($d, $a);
            // Si solo cambió el orden no hay líneas distintas: se muestra completo.
            if (($quitadas || $nuevas) && count($quitadas) < count($a)) {
                $ambas = $quitadas && $nuevas;

                return trim(($quitadas ? ($ambas ? 'Antes' : 'Se quita').":\n".self::recortar(implode("\n", $quitadas))."\n" : '')
                    .($nuevas ? ($ambas ? 'Ahora' : 'Se agrega').":\n".self::recortar(implode("\n", $nuevas))."\n" : '')
                    .'(lo demás queda igual)');
            }
        }

        return 'Antes: '.($antes === '' ? '(vacío)' : self::recortar($antes))."\nAhora: ".($despues === '' ? '(vacío)' : self::recortar($despues));
    }

    private static function recortar(string $t): string
    {
        return mb_strlen($t) > self::MAX_MUESTRA ? mb_substr($t, 0, self::MAX_MUESTRA).'… (continúa)' : $t;
    }

    // ───────────────────────── Eventos ─────────────────────────

    private function prepararEvento(AgenteCuenta $agente, ?AgenteEvento $evento, array $a): array
    {
        $cambios = [];
        foreach (['nombre', 'descripcion', 'hora', 'duracion_minutos', 'dias', 'fecha'] as $k) {
            if (isset($a[$k]) && $a[$k] !== '' && $a[$k] !== [] && $a[$k] !== 0) {
                $cambios[$k] = is_string($a[$k]) ? trim($a[$k]) : $a[$k];
            }
        }
        foreach (['promocionar', 'activo'] as $k) {
            if (isset($a[$k])) {
                $cambios[$k] = (bool) $a[$k];
            }
        }
        // cupo 0 = sin límite.
        if (isset($a['cupo'])) {
            $cambios['cupo'] = ((int) $a['cupo']) ?: null;
        }
        // Una fecha lo vuelve de una sola vez; unos días, semanal.
        if (isset($cambios['fecha'])) {
            unset($cambios['dias']);
        } elseif (isset($cambios['dias'])) {
            $cambios['fecha'] = null;
        }

        $base = $evento
            ? $evento->only(['nombre', 'descripcion', 'dias', 'hora', 'duracion_minutos', 'cupo', 'promocionar', 'activo']) + ['fecha' => $evento->fecha?->toDateString()]
            : ['descripcion' => null, 'fecha' => null, 'duracion_minutos' => 60, 'cupo' => null, 'promocionar' => true, 'activo' => true];
        $datos = [...$base, ...$cambios];
        if (is_string($datos['hora'] ?? null) && preg_match('/^\d:\d{2}$/', $datos['hora'])) {
            $datos['hora'] = '0'.$datos['hora'];
        }

        $v = Validator::make($datos, AgenteEvento::reglas(), ['dias.required_without' => 'Faltan los días de la semana o la fecha.', 'hora.*' => 'Falta la hora (HH:MM).'], ['duracion_minutos' => 'duración']);
        if ($v->fails()) {
            return ['error' => 'No se puede todavía: '.implode(' ', $v->errors()->all())];
        }
        $datos = AgenteEvento::normalizar($v->validated());

        $nuevo = new AgenteEvento($datos);
        if ($datos['fecha'] && $datos['activo'] && ! $nuevo->inicio($datos['fecha'])->isFuture()) {
            return ['error' => 'Esa fecha y hora ya pasaron.'];
        }
        $mismoNombre = $agente->eventos()->whereRaw('LOWER(nombre) = ?', [mb_strtolower($datos['nombre'])])
            ->when($evento, fn ($q) => $q->where('id', '!=', $evento->id))->first();
        $despues = self::describir($nuevo);

        if (! $evento) {
            return [
                'tipo' => 'crear_evento', 'llave' => 'crear:'.mb_strtolower($datos['nombre']), 'datos' => $datos,
                'que' => $datos['nombre'], 'antes' => null, 'despues' => $despues,
                'texto' => "*Crear evento*\n{$despues}".($mismoNombre ? "\n⚠️ Ya existe un evento con ese nombre ({$mismoNombre->diasTexto()}, {$mismoNombre->hora})." : ''),
            ];
        }

        $antes = self::describir($evento);
        if ($antes === $despues) {
            return ['error' => "El evento {$evento->nombre} ya está así, no hay nada que cambiar."];
        }
        $texto = "*Cambiar evento {$evento->nombre}*\n".self::comparar($antes, $despues);
        $mueve = $datos['hora'] !== $evento->hora || $datos['fecha'] !== $evento->fecha?->toDateString()
            || $datos['dias'] !== array_map('intval', $evento->dias ?? []) || ($evento->activo && ! $datos['activo']);
        $inscritos = $mueve ? AgenteInscripcion::where('id_evento', $evento->id)
            ->whereDate('fecha', '>=', CarbonImmutable::now(AgenteEvento::ZONA)->toDateString())->count() : 0;
        if ($inscritos) {
            $texto .= "\n⚠️ Ya hay {$inscritos} ".($inscritos === 1 ? 'inscripción' : 'inscripciones').' desde hoy: no se les avisa del cambio.';
        }

        return [
            'tipo' => 'editar_evento', 'llave' => "evento:{$evento->id}", 'evento_id' => $evento->id, 'datos' => $datos,
            'que' => $evento->nombre, 'antes' => $antes, 'despues' => $despues, 'texto' => $texto,
        ];
    }

    /** El evento en texto, una línea por dato: sirve para confirmar, comparar y guardar en el historial. */
    private static function describir(AgenteEvento $e): string
    {
        return implode("\n", array_filter([
            "Nombre: {$e->nombre}",
            'Cuándo: '.$e->diasTexto(true),
            "Hora: {$e->hora}",
            "Duración: {$e->duracion_minutos} min",
            'Cupos: '.($e->cupo ?: 'sin límite'),
            trim((string) $e->descripcion) !== '' ? 'Descripción: '.preg_replace('/\s+/', ' ', trim($e->descripcion)) : null,
            'El bot lo promociona: '.($e->promocionar ? 'sí' : 'no'),
            'Estado: '.($e->activo ? 'activo' : 'desactivado'),
        ]));
    }
}
