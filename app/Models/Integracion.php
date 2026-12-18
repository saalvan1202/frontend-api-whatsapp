<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Conexión de una cuenta con un servicio externo (por ahora Google). Los tokens van cifrados y nunca llegan al frontend.
 */
class Integracion extends Model
{
    protected $table = 'integraciones';

    protected $fillable = ['id_cuenta', 'proveedor', 'email', 'access_token', 'refresh_token', 'expira_en', 'conectado_por'];

    protected $hidden = ['access_token', 'refresh_token'];

    protected $casts = [
        'access_token' => 'encrypted',
        'refresh_token' => 'encrypted',
        'expira_en' => 'datetime',
    ];

    public static function google(int $cuentaId): ?self
    {
        return self::where('id_cuenta', $cuentaId)->where('proveedor', 'google')->first();
    }
}
