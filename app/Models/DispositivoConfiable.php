<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Navegador que ya validó la sesión con el código OTP. Mientras no venza, no se vuelve a pedir el código.
 * `token` guarda el sha256 del valor de la cookie, nunca el valor.
 */
class DispositivoConfiable extends Model
{
    protected $table = 'dispositivos_confiables';

    protected $fillable = ['id_usuario', 'token', 'agente', 'ip', 'ultimo_uso', 'expira_en'];

    protected $casts = [
        'ultimo_uso' => 'datetime',
        'expira_en' => 'datetime',
    ];
}
