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
}
