<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Ajustes del CRM por cuenta: cola de entrada e IA. */
class CrmAjuste extends Model
{
    protected $table = 'crm_ajustes';

    protected $fillable = ['id_cuenta', 'cola_activa', 'ia_activa'];

    protected $casts = ['cola_activa' => 'boolean', 'ia_activa' => 'boolean'];

    public static function de(int $cuentaId): self
    {
        return static::firstOrNew(['id_cuenta' => $cuentaId], ['cola_activa' => false, 'ia_activa' => false]);
    }
}
