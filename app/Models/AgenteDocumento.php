<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Archivo de conocimiento de un agente de una empresa (storage/app/agentes/{cuenta}/…), con su texto extraído. */
class AgenteDocumento extends Model
{
    protected $table = 'agente_documentos';

    protected $fillable = ['id_agente_cuenta', 'nombre', 'ruta', 'mime', 'tamano', 'texto', 'estado', 'error'];

    protected $hidden = ['texto'];

    public function agente(): BelongsTo
    {
        return $this->belongsTo(AgenteCuenta::class, 'id_agente_cuenta');
    }

    /** Lo que recibe el frontend (sin el texto completo). */
    public function resumen(): array
    {
        return [
            'id' => $this->id,
            'nombre' => $this->nombre,
            'tamano' => $this->tamano,
            'estado' => $this->estado,
            'error' => $this->error,
            'caracteres' => $this->texto ? mb_strlen($this->texto) : 0,
            'creado' => $this->created_at?->toIso8601String(),
        ];
    }
}
