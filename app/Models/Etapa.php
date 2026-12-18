<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Etapa extends Model
{
    public const TIPOS = ['abierta', 'ganada', 'perdida', 'cerrada'];

    // Estado del caso según el tipo de su etapa.
    public const ESTADO_CASO = ['abierta' => 'abierto', 'ganada' => 'ganado', 'perdida' => 'perdido', 'cerrada' => 'cerrado'];

    protected $table = 'etapas';

    protected $fillable = ['id_embudo', 'nombre', 'color', 'orden', 'tipo', 'criterio', 'sla_horas', 'acciones'];

    protected $casts = ['acciones' => 'array'];

    public function embudo(): BelongsTo
    {
        return $this->belongsTo(Embudo::class, 'id_embudo');
    }

    public function esFinal(): bool
    {
        return $this->tipo !== 'abierta';
    }

    /** Mensajes automáticos al entrar a la etapa: [{texto, minutos, activo}]. */
    public function mensajes(): array
    {
        return collect($this->acciones ?? [])
            ->filter(fn ($a) => ($a['tipo'] ?? null) === 'mensaje' && trim((string) ($a['texto'] ?? '')) !== '')
            ->map(fn ($a) => ['texto' => (string) $a['texto'], 'minutos' => (int) ($a['minutos'] ?? 0), 'activo' => (bool) ($a['activo'] ?? true)])
            ->values()->all();
    }

    /** Automatización "pasar a otra etapa": {activo, cuando: entrar|mensajes|respuesta, minutos, destino: 'siguiente'|id}. */
    public function mover(): ?array
    {
        $a = collect($this->acciones ?? [])->first(fn ($a) => ($a['tipo'] ?? null) === 'mover');

        return $a ? [
            'activo' => (bool) ($a['activo'] ?? true),
            'cuando' => in_array($a['cuando'] ?? null, ['entrar', 'mensajes', 'respuesta'], true) ? $a['cuando'] : 'entrar',
            'minutos' => (int) ($a['minutos'] ?? 0),
            'destino' => (string) ($a['destino'] ?? 'siguiente'),
        ] : null;
    }

    public const MENSAJE_REUNION = "Hola {nombre}, te comparto el enlace de nuestra reunión del {fecha} a las {hora}:\n{enlace}";

    /**
     * "Agendar reunión" al entrar: quien mueve el caso aquí elige fecha y hora, se crea la reunión de Google Meet
     * y (si quiere) se envía el enlace con este mensaje. {activo, duracion, mensaje}.
     */
    public function reunion(): ?array
    {
        $a = collect($this->acciones ?? [])->first(fn ($a) => ($a['tipo'] ?? null) === 'reunion');

        return $a ? [
            'activo' => (bool) ($a['activo'] ?? true),
            'duracion' => (int) ($a['duracion'] ?? 30) ?: 30,
            'mensaje' => trim((string) ($a['mensaje'] ?? '')) ?: self::MENSAJE_REUNION,
        ] : null;
    }

    /** Etapa a la que lleva la automatización: la siguiente en orden o una elegida del mismo embudo. */
    public function destinoMover(): ?self
    {
        $destino = $this->mover()['destino'] ?? null;
        $etapas = self::where('id_embudo', $this->id_embudo);

        return match (true) {
            $destino === 'siguiente' => $etapas->where('orden', '>', $this->orden)->orderBy('orden')->first(),
            ctype_digit((string) $destino) && (int) $destino !== $this->id => $etapas->whereKey((int) $destino)->first(),
            default => null,
        };
    }
}
