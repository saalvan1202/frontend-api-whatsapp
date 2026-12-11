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

        $caso = DB::transaction(function () use ($embudo, $etapa, $datos, $autor) {
            $caso = Caso::create([
                'id_cuenta' => $embudo->id_cuenta,
                'id_embudo' => $embudo->id,
                'id_etapa' => $etapa->id,
                'id_contacto' => $datos['id_contacto'] ?? null,
                'instancia' => $datos['instancia'] ?? null,
                'titulo' => $datos['titulo'],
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
        });

        $this->sincronizarChat($caso, $autor);
        event(new CasoEntroAEtapa($caso, null));

        return $caso;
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
        if (array_key_exists('titulo', $datos) && $datos['titulo'] !== $caso->titulo) {
            $cambios[] = 'título';
            $caso->titulo = $datos['titulo'];
        }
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
