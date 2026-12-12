<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Ajustes del CRM por cuenta: cola de entrada, IA y qué hacer con las charlas personales. */
class CrmAjuste extends Model
{
    protected $table = 'crm_ajustes';

    protected $fillable = ['id_cuenta', 'cola_activa', 'ia_activa', 'descartar_personales', 'reevaluar_descartadas'];

    protected $casts = ['cola_activa' => 'boolean', 'ia_activa' => 'boolean', 'descartar_personales' => 'boolean', 'reevaluar_descartadas' => 'boolean'];

    public static function de(int $cuentaId): self
    {
        return static::firstOrNew(['id_cuenta' => $cuentaId], ['cola_activa' => false, 'ia_activa' => false, 'descartar_personales' => true, 'reevaluar_descartadas' => false]);
    }
}
