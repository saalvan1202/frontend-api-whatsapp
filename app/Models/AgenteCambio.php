<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Cambio que un administrador del bot hizo por WhatsApp (dato del negocio o evento), con el valor anterior. */
class AgenteCambio extends Model
{
    protected $table = 'agente_cambios';

    protected $fillable = ['id_agente_cuenta', 'tipo', 'que', 'antes', 'despues', 'autor'];

    public function resumen(): array
    {
        return $this->only(['id', 'tipo', 'que', 'antes', 'despues', 'autor']) + ['fecha' => $this->created_at?->toIso8601String()];
    }
}
