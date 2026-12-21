<?php

namespace App\Services;

use App\Models\AgenteCuenta;
use App\Models\AgenteRegistro;
use App\Models\Contacto;
use App\Models\Dispositivos;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Log;

/**
 * Registro (consola) de los agentes de IA: qué hizo el bot con cada turno del cliente y por qué.
 * Una fila por turno: nace "esperando" en el webhook y el job la actualiza con el resultado (se enlazan por el token).
 * Nunca debe afectar al bot: cualquier fallo al registrar solo va al log.
 */
class RegistroAgente
{
    public const DIAS = 14;

    private const PENDIENTES = ['esperando', 'reintentando'];

    /** Mensaje del cliente que el bot va a responder. Varios seguidos son el mismo turno. */
    public static function esperando(AgenteCuenta $agente, string $instancia, string $jid, string $token, string $texto): void
    {
        self::seguro(function () use ($agente, $instancia, $jid, $token, $texto) {
            $previo = self::delChat($agente, $instancia, $jid)->whereIn('estado', self::PENDIENTES)
                ->where('updated_at', '>=', now()->subMinutes(AgenteRegistro::MINUTOS_ATASCADO))->latest('id')->first();
            if ($previo) {
                $previo->update([
                    'token' => $token, 'estado' => 'esperando', 'motivo' => null, 'detalle' => null,
                    'pregunta' => self::corto(trim($previo->pregunta."\n".$texto), 300), 'mensajes' => $previo->mensajes + 1,
                ]);

                return;
            }
            self::crear($agente, $instancia, $jid, ['estado' => 'esperando', 'token' => $token, 'pregunta' => self::corto($texto, 300)]);
        });
    }

    /** Resultado del turno. Si el cliente escribió de nuevo, el token cambió y no se toca nada. */
    public static function resultado(string $token, string $estado, array $datos = []): void
    {
        self::seguro(function () use ($token, $estado, $datos) {
            if ($token === '') {
                return;
            }
            $datos['detalle'] = isset($datos['detalle']) ? self::corto($datos['detalle'], 500) : null;
            if (isset($datos['respuesta'])) {
                $datos['respuesta'] = self::corto($datos['respuesta'], 500);
            }
            AgenteRegistro::where('token', $token)->update(['estado' => $estado, 'motivo' => $datos['motivo'] ?? null] + $datos + ['updated_at' => now()]);
        });
    }

    /** Error inesperado: solo si el turno seguía pendiente (no pisa un resultado más preciso). */
    public static function fallo(string $token, string $motivo, string $detalle): void
    {
        self::seguro(fn () => AgenteRegistro::where('token', $token)->whereIn('estado', self::PENDIENTES)
            ->update(['estado' => 'error', 'motivo' => $motivo, 'detalle' => self::corto($detalle, 500), 'updated_at' => now()]));
    }

    /** Mensaje que el bot no va a responder. Repetidos por el mismo motivo se suman en una fila (última hora). */
    public static function omitido(AgenteCuenta $agente, string $instancia, string $jid, string $motivo, string $texto, ?string $detalle = null): void
    {
        self::seguro(function () use ($agente, $instancia, $jid, $motivo, $texto, $detalle) {
            $ultimo = self::delChat($agente, $instancia, $jid)->latest('id')->first();
            if ($ultimo && $ultimo->estado === 'omitido' && $ultimo->motivo === $motivo && $ultimo->created_at->gt(now()->subHour())) {
                $ultimo->update(['mensajes' => $ultimo->mensajes + 1, 'pregunta' => self::corto($texto, 300), 'detalle' => $detalle]);

                return;
            }
            self::crear($agente, $instancia, $jid, ['estado' => 'omitido', 'motivo' => $motivo, 'detalle' => $detalle, 'pregunta' => self::corto($texto, 300)]);
        });
    }

    /** Una persona contestó antes que el bot: lo que estaba esperando ya no se responde. */
    public static function atendioPersona(AgenteCuenta $agente, string $instancia, string $jid): void
    {
        self::seguro(fn () => self::delChat($agente, $instancia, $jid)->whereIn('estado', self::PENDIENTES)
            ->update(['estado' => 'omitido', 'motivo' => 'persona', 'detalle' => null, 'updated_at' => now()]));
    }

    /** Chat de prueba del panel. */
    public static function prueba(AgenteCuenta $agente, string $pregunta, array $r, int $ms): void
    {
        self::seguro(fn () => AgenteRegistro::create([
            'id_agente_cuenta' => $agente->id,
            'origen' => 'prueba',
            'nombre' => 'Chat de prueba',
            'estado' => isset($r['error']) ? 'error' : ($r['derivar'] ? 'derivo' : 'respondio'),
            'motivo' => isset($r['error']) ? self::motivoIa($r['error'], ! empty($r['temporal'])) : null,
            'detalle' => isset($r['error']) ? self::corto($r['error'], 500) : null,
            'pregunta' => self::corto($pregunta, 300),
            'respuesta' => isset($r['error']) ? null : self::corto(implode("\n", $r['mensajes']), 500),
            'ms' => $ms,
        ]));
    }

    /** Clasifica el error de la IA para explicarlo en el panel (el texto original queda en detalle). */
    public static function motivoIa(string $error, bool $temporal = false): string
    {
        $e = mb_strtolower($error);

        return match (true) {
            str_contains($e, 'falta gemini_api_key') => 'ia_sin_clave',
            str_contains($e, 'api key') || str_contains($e, 'api_key') || str_contains($e, 'permission') => 'ia_clave',
            str_contains($e, 'quota') || str_contains($e, 'rate limit') || str_contains($e, 'exhausted') => 'ia_cuota',
            str_contains($e, 'no se pudo conectar') => 'ia_conexion',
            $temporal => 'ia_saturada',
            default => 'ia_error',
        };
    }

    /**
     * Lo que impide responder ahora mismo, haya o no mensajes.
     *
     * @return string[]
     */
    public static function problemas(AgenteCuenta $agente): array
    {
        $avisos = [];
        if (! app(Gemini::class)->disponible()) {
            $avisos[] = 'Falta la clave de la IA (GEMINI_API_KEY) en el servidor.';
        }
        if (! $agente->funcionando()) {
            $avisos[] = 'El agente está apagado o en pausa: no responde, y los mensajes que lleguen no aparecen aquí.';
        }
        Dispositivos::whereIn('instancia', $agente->instancias ?? [])->where('id_usuario', $agente->id_cuenta)->get()
            ->filter(fn ($d) => $d->estado_conexion && $d->estado_conexion !== 'open')
            ->each(function ($d) use (&$avisos) {
                $avisos[] = 'El número '.($d->numero ? '+'.$d->numero : ($d->nombre_perfil ?: 'elegido')).' está desconectado: no recibe ni envía mensajes.';
            });
        $atascados = AgenteRegistro::where('id_agente_cuenta', $agente->id)->whereIn('estado', self::PENDIENTES)
            ->whereBetween('updated_at', [now()->subDay(), now()->subMinutes(AgenteRegistro::MINUTOS_ATASCADO)])->count();
        if ($atascados) {
            $avisos[] = "{$atascados} ".($atascados === 1 ? 'mensaje quedó' : 'mensajes quedaron').' sin procesar en las últimas 24 h: revisa que el proceso de la cola (worker) esté corriendo.';
        }

        return $avisos;
    }

    private static function crear(AgenteCuenta $agente, string $instancia, string $jid, array $datos): void
    {
        AgenteRegistro::create($datos + [
            'id_agente_cuenta' => $agente->id,
            'instancia' => $instancia,
            'jid' => $jid,
            'nombre' => self::corto((string) Contacto::where('id_cuenta', $agente->id_cuenta)->where('jid', $jid)->value('nombre'), 255) ?: null,
        ]);
    }

    private static function delChat(AgenteCuenta $agente, string $instancia, string $jid): Builder
    {
        return AgenteRegistro::where('id_agente_cuenta', $agente->id)->where('instancia', $instancia)->where('jid', $jid);
    }

    private static function corto(string $texto, int $max): string
    {
        return mb_strlen($texto) > $max ? mb_substr($texto, 0, $max - 1).'…' : $texto;
    }

    private static function seguro(callable $f): void
    {
        try {
            $f();
        } catch (\Throwable $e) {
            Log::warning('Registro del agente IA: '.$e->getMessage());
        }
    }
}
