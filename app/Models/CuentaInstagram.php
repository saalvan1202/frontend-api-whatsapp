<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Cuenta de Instagram conectada (token cifrado; nunca llega al frontend). */
class CuentaInstagram extends Model
{
    protected $table = 'cuentas_instagram';

    protected $fillable = ['id_dispositivo', 'ig_id', 'usuario', 'token', 'token_expira_en', 'unificado', 'conectado_por'];

    protected $hidden = ['token'];

    protected $casts = [
        'token' => 'encrypted',
        'token_expira_en' => 'datetime',
        'unificado' => 'boolean',
    ];

    public function dispositivo(): BelongsTo
    {
        return $this->belongsTo(Dispositivos::class, 'id_dispositivo');
    }
}
