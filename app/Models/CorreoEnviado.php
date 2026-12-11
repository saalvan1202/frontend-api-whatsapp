<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CorreoEnviado extends Model
{
    protected $table = 'correos_enviados';

    public const UPDATED_AT = null;

    protected $fillable = ['id_canal', 'tipo', 'destinatario', 'asunto', 'estado'];

    public function canal()
    {
        return $this->belongsTo(CanalCorreo::class, 'id_canal');
    }
}
