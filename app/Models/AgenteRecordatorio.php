<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Recordatorio por WhatsApp a los inscritos y/o habituales de un evento (ver RecordatoriosAgente).
 * estado: pendiente | enviando | enviado | cancelado | vencido. origen: automatico | panel | admin.
 */
class AgenteRecordatorio extends Model
{
    protected $table = 'agente_recordatorios';

    protected $fillable = [
        'id_agente_cuenta', 'id_evento', 'fecha_evento', 'enviar_en', 'texto', 'destinatarios', 'estado', 'origen',
        'total', 'enviados', 'fallidos', 'creado_por',
    ];

    protected $casts = [
        'fecha_evento' => 'date:Y-m-d',
        'enviar_en' => 'datetime',
    ];

    public function agente(): BelongsTo
    {
        return $this->belongsTo(AgenteCuenta::class, 'id_agente_cuenta');
    }

    public function evento(): BelongsTo
    {
        return $this->belongsTo(AgenteEvento::class, 'id_evento');
    }

    public function resumen(): array
    {
        return [
            'id' => $this->id,
            'evento' => $this->evento?->nombre,
            'idEvento' => $this->id_evento,
            'fechaEvento' => $this->fecha_evento?->toDateString(),
            'enviarEn' => $this->enviar_en?->toIso8601String(),
            'texto' => $this->texto,
            'destinatarios' => $this->destinatarios,
            'estado' => $this->estado,
            'origen' => $this->origen,
            'total' => $this->total,
            'enviados' => $this->enviados,
            'fallidos' => $this->fallidos,
        ];
    }
}
