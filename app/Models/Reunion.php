<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Reunión de Google Meet creada desde el chat (evento en el calendario de la cuenta conectada).
 */
class Reunion extends Model
{
    protected $table = 'reuniones';

    protected $fillable = [
        'id_cuenta', 'id_usuario', 'id_caso', 'instancia', 'jid', 'titulo', 'inicio', 'fin',
        'enlace', 'enlace_calendario', 'evento_id', 'enviado_en',
    ];

    protected $casts = [
        'inicio' => 'datetime',
        'fin' => 'datetime',
        'enviado_en' => 'datetime',
    ];

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_usuario');
    }

    public function resumen(): array
    {
        return [
            'id' => $this->id,
            'titulo' => $this->titulo,
            'inicio' => $this->inicio?->toIso8601String(),
            'fin' => $this->fin?->toIso8601String(),
            'duracion' => $this->inicio && $this->fin ? (int) $this->inicio->diffInMinutes($this->fin) : 30,
            'futura' => (bool) $this->fin?->isFuture(),
            'idCaso' => $this->id_caso,
            'puedeAvisar' => (bool) ($this->instancia && $this->jid),
            'enlace' => $this->enlace,
            'enlaceCalendario' => $this->enlace_calendario,
            'jid' => $this->jid,
            'instancia' => $this->instancia,
            'creadaPor' => $this->usuario?->nombreCompleto(),
            'enviado' => $this->enviado_en !== null,
        ];
    }
}
