<?php

namespace App\Services;

use App\Events\CasoEntroAEtapa;
use App\Models\Caso;
use App\Models\CasoEvento;
use App\Models\Contacto;
use App\Models\Embudo;
use App\Models\Etapa;
use App\Models\User;
use App\Support\ChatEquipo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Toda modificación de un caso pasa por aquí: deja historial y avisa (evento CasoEntroAEtapa) para las automatizaciones.
 * $autor null = el sistema (automatizaciones).
 */
class Crm
{
    public function crear(Embudo $embudo, array $datos, ?User $autor): Caso
    {
        $etapa = isset($datos['id_etapa'])
            ? $embudo->etapas()->whereKey($datos['id_etapa'])->firstOrFail()
            : $embudo->etapas()->where('tipo', 'abierta')->first() ?? $embudo->etapas()->firstOrFail();

        $caso = $this->conNumero($embudo->id_cuenta, fn (int $numero) => DB::transaction(function () use ($embudo, $etapa, $datos, $autor, $numero) {
            $caso = Caso::create([
                'id_cuenta' => $embudo->id_cuenta,
                'numero' => $numero,
                'id_embudo' => $embudo->id,
                'id_etapa' => $etapa->id,
                'id_contacto' => $datos['id_contacto'] ?? null,
                'instancia' => $datos['instancia'] ?? null,
                'titulo' => $datos['titulo'],
                'descripcion' => $datos['descripcion'] ?? null,
                'clasificacion' => ['origen' => 'manual', 'motivo' => $autor ? 'Lo creó '.$autor->nombreCompleto().'.' : null, 'en' => now()->toIso8601String()],
                'id_asignado' => $datos['id_asignado'] ?? null,
                'valor' => $datos['valor'] ?? null,
                'prioridad' => $datos['prioridad'] ?? null,
                'campos' => $this->limpiarCampos($embudo, $datos['campos'] ?? []),
                'estado' => Etapa::ESTADO_CASO[$etapa->tipo],
                'etapa_desde' => now(),
                'cerrado_en' => $etapa->esFinal() ? now() : null,
                'creado_por' => $autor?->id,
            ]);
            $this->evento($caso, $autor, 'creado', "Caso creado en «{$etapa->nombre}».");

            return $caso;
        }));

        $this->sincronizarChat($caso, $autor);
        event(new CasoEntroAEtapa($caso, null));

        return $caso;
    }

    /** Caso nuevo en la cola de entrada (sin embudo): espera a que se identifique su tipo. */
    public function crearEnCola(int $cuentaId, Contacto $contacto, string $instancia): Caso
    {
        // En transacción: si choca el número, el reintento no deja la conexión en error (PostgreSQL).
        return $this->conNumero($cuentaId, fn (int $numero) => DB::transaction(function () use ($cuentaId, $contacto, $instancia, $numero) {
            $caso = Caso::create([
                'id_cuenta' => $cuentaId,
                'numero' => $numero,
                'id_contacto' => $contacto->id,
                'instancia' => $instancia,
                'titulo' => mb_substr('Conversación con '.$contacto->etiqueta(), 0, 150),
                'estado' => 'cola',
                'etapa_desde' => now(),
                'clasificacion' => ['estado' => 'pendiente', 'mensajes' => [], 'intentos' => 0],
            ]);
            $this->evento($caso, null, 'creado', 'Entró a la cola: conversación nueva.');

            return $caso;
        }));
    }

    /**
     * Lleva un caso a un embudo: desde la cola (identificado por palabra clave, IA o una persona) o desde otro embudo.
     * Entra a la etapa indicada o a la primera abierta. Los campos que no existen en el nuevo embudo se descartan.
     */
    public function ubicar(Caso $caso, Embudo $embudo, ?Etapa $etapa, ?User $autor, string $origen = 'manual', ?string $motivo = null): void
    {
        if ($embudo->id_cuenta !== $caso->id_cuenta || ($etapa && $etapa->id_embudo !== $embudo->id)) {
            throw ValidationException::withMessages(['id_embudo' => 'Ese embudo no es de esta cuenta.']);
        }
        $etapa ??= $embudo->etapas()->where('tipo', 'abierta')->first() ?? $embudo->etapas()->firstOrFail();
        $desde = $caso->id_embudo ? $caso->embudo?->nombre : 'la cola';

        // "¿Por qué está aquí?": se guarda quién lo puso en este embudo y por qué.
        if ($origen === 'manual' && ! $motivo) {
            $motivo = $autor ? 'Lo envió '.$autor->nombreCompleto().'.' : null;
        }
        $clasificacion = array_merge($caso->clasificacion ?? [], [
            'estado' => 'identificado', 'origen' => $origen, 'motivo' => $motivo, 'en' => now()->toIso8601String(), 'desde' => $desde,
        ]);

        $caso->update([
            'id_embudo' => $embudo->id,
            'id_etapa' => $etapa->id,
            'estado' => Etapa::ESTADO_CASO[$etapa->tipo],
            'etapa_desde' => now(),
            'cerrado_en' => $etapa->esFinal() ? now() : null,
            'campos' => $this->limpiarCampos($embudo, $caso->campos ?? []),
            'clasificacion' => $clasificacion,
        ]);

        $quien = ['palabra' => 'Palabra clave', 'ia' => 'IA', 'manual' => null][$origen] ?? null;
        $texto = "De {$desde} a «{$embudo->nombre}» ({$etapa->nombre})".($quien ? " · {$quien}" : '').($motivo ? ": {$motivo}" : '.');
        $this->evento($caso, $autor, $origen === 'manual' ? 'etapa' : 'clasificado', $texto, ['embudo' => $embudo->id, 'origen' => $origen]);

        $this->sincronizarChat($caso, $autor);
        event(new CasoEntroAEtapa($caso->fresh(), null));
    }

    public function mover(Caso $caso, Etapa $etapa, ?User $autor): bool
    {
        if ($etapa->id_embudo !== $caso->id_embudo) {
            throw ValidationException::withMessages(['id_etapa' => 'La etapa no es de este embudo.']);
        }
        if ($etapa->id === $caso->id_etapa) {
            return false;
        }

        $anterior = $caso->etapa;
        $caso->update([
            'id_etapa' => $etapa->id,
            'estado' => Etapa::ESTADO_CASO[$etapa->tipo],
            'etapa_desde' => now(),
            'cerrado_en' => $etapa->esFinal() ? ($caso->cerrado_en ?? now()) : null,
        ]);
        $this->evento($caso, $autor, 'etapa', "«{$anterior?->nombre}» → «{$etapa->nombre}»", ['de' => $anterior?->id, 'a' => $etapa->id]);

        event(new CasoEntroAEtapa($caso, $anterior));

        return true;
    }

    public function asignar(Caso $caso, ?User $destino, ?User $autor): bool
    {
        if ($destino && $destino->cuentaId() !== $caso->id_cuenta) {
            throw ValidationException::withMessages(['id_asignado' => 'Esa persona no es de tu equipo.']);
        }
        if (($destino?->id) === $caso->id_asignado) {
            return false;
        }

        $caso->update(['id_asignado' => $destino?->id]);
        $this->evento($caso, $autor, 'asignado', $destino ? "Responsable: {$destino->nombreCompleto()}" : 'Sin responsable', ['a' => $destino?->id]);
        $this->sincronizarChat($caso, $autor);

        return true;
    }

    /** Título, valor, prioridad y campos propios. Deja en el historial qué cambió. */
    public function actualizar(Caso $caso, array $datos, ?User $autor): void
    {
        $cambios = [];
        $clasificacion = $caso->clasificacion ?? [];
        if (array_key_exists('titulo', $datos) && $datos['titulo'] !== $caso->titulo) {
            $cambios[] = 'título';
            $caso->titulo = $datos['titulo'];
            $clasificacion['titulo_auto'] = false; // ya no lo reemplaza la IA
        }
        if (array_key_exists('descripcion', $datos) && ($datos['descripcion'] ?: null) !== $caso->descripcion) {
            $cambios[] = 'descripción';
            $caso->descripcion = $datos['descripcion'] ?: null;
            $clasificacion['descripcion_auto'] = false;
        }
        $caso->clasificacion = $clasificacion ?: null;
        if (array_key_exists('valor', $datos) && (float) $datos['valor'] !== (float) $caso->valor) {
            $cambios[] = 'valor';
            $caso->valor = $datos['valor'];
        }
        if (array_key_exists('prioridad', $datos) && $datos['prioridad'] !== $caso->prioridad) {
            $cambios[] = 'prioridad';
            $caso->prioridad = $datos['prioridad'];
        }
        if (array_key_exists('campos', $datos)) {
            $campos = $this->limpiarCampos($caso->embudo, (array) $datos['campos']);
            $definidos = collect($caso->embudo->campos ?? [])->keyBy('clave');
            foreach ($campos + ($caso->campos ?? []) as $clave => $_) {
                if (($campos[$clave] ?? null) !== ($caso->campos[$clave] ?? null)) {
                    $cambios[] = $definidos[$clave]['nombre'] ?? $clave;
                }
            }
            $caso->campos = $campos;
        }

        if ($cambios) {
            $caso->save();
            $this->evento($caso, $autor, 'campo', 'Actualizó '.implode(', ', array_unique($cambios)).'.');
        }
    }

    public function nota(Caso $caso, User $autor, string $texto): CasoEvento
    {
        $caso->touch();

        return $this->evento($caso, $autor, 'nota', $texto);
    }

    public function evento(Caso $caso, ?User $autor, string $tipo, ?string $texto = null, ?array $datos = null): CasoEvento
    {
        return CasoEvento::create([
            'id_caso' => $caso->id, 'id_usuario' => $autor?->id, 'tipo' => $tipo, 'texto' => $texto ? mb_substr($texto, 0, 1000) : null, 'datos' => $datos,
        ]);
    }

    /** Crea con el siguiente número de la cuenta; si otro caso tomó el mismo número a la vez, reintenta. */
    private function conNumero(int $cuentaId, callable $crear): Caso
    {
        for ($intento = 1; ; $intento++) {
            try {
                return $crear(Caso::siguienteNumero($cuentaId));
            } catch (\Illuminate\Database\UniqueConstraintViolationException $e) {
                if ($intento >= 3) {
                    throw $e;
                }
            }
        }
    }

    /** Solo guarda los campos definidos en el embudo, con su tipo. */
    public function limpiarCampos(Embudo $embudo, array $valores): array
    {
        $limpios = [];
        foreach ($embudo->campos ?? [] as $campo) {
            $v = $valores[$campo['clave']] ?? null;
            if ($v === null || $v === '') {
                continue;
            }
            $v = match ($campo['tipo']) {
                'numero' => is_numeric($v) ? $v + 0 : null,
                'fecha' => $this->fecha($v),
                'opcion' => in_array($v, $campo['opciones'] ?? [], true) ? $v : null,
                default => mb_substr(trim((string) $v), 0, 500),
            };
            if ($v !== null && $v !== '') {
                $limpios[$campo['clave']] = $v;
            }
        }

        return $limpios;
    }

    /**
     * El responsable del caso abierto atiende también el chat: se deriva el chat a esa persona
     * (usa la misma derivación del chat, con su nota y aviso en tiempo real).
     */
    private function sincronizarChat(Caso $caso, ?User $autor): void
    {
        if (! $autor || ! $caso->instancia || ! $caso->id_contacto || $caso->estado !== 'abierto' || ! $caso->id_asignado) {
            return;
        }

        $jid = Contacto::whereKey($caso->id_contacto)->value('jid');
        $destino = User::find($caso->id_asignado);
        $actual = \App\Models\ChatAsignacion::where('instancia', $caso->instancia)->where('jid', $jid)->first();
        if (! $jid || ! $destino || ($actual?->id_asignado === $destino->id && $actual?->estado === 'abierto')) {
            return;
        }

        ChatEquipo::derivar($caso->id_cuenta, $caso->instancia, $jid, $destino, $autor, "Responsable del caso «{$caso->titulo}».");
    }

    private function fecha(mixed $v): ?string
    {
        try {
            return Carbon::parse((string) $v)->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }
}
