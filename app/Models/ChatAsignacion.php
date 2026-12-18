<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Chat (instancia + jid) derivado a una persona del equipo. estado: abierto | resuelto.
 */
class ChatAsignacion extends Model
{
    protected $table = 'chat_asignaciones';

    protected $fillable = [
        'id_cuenta', 'instancia', 'jid', 'id_asignado', 'estado', 'asignado_por', 'resuelto_por', 'resuelto_en',
    ];

    protected $casts = [
        'resuelto_en' => 'datetime',
    ];

    public function asignado(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_asignado');
    }

    /** Lo que recibe el frontend. */
    public function resumen(): array
    {
        return [
            'idAsignado' => $this->id_asignado,
            'asignadoA' => $this->asignado?->nombreCompleto(),
            'estado' => $this->estado,
        ];
    }
}
