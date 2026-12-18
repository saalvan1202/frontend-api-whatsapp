<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Credenciales de una cuenta de WhatsApp Business (Meta Cloud API) del super admin.
 */
class CuentaWaba extends Model
{
    protected $table = 'cuentas_waba';

    protected $fillable = ['nombre', 'waba_id', 'token', 'version'];

    protected $hidden = ['token'];

    protected $casts = ['token' => 'encrypted'];
}
