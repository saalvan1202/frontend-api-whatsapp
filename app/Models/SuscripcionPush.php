<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Un navegador o celular de una persona que aceptó las notificaciones push (Web Push). */
class SuscripcionPush extends Model
{
    protected $table = 'suscripciones_push';

    protected $fillable = ['id_usuario', 'endpoint', 'endpoint_hash', 'p256dh', 'auth', 'agente'];

    protected $hidden = ['p256dh', 'auth'];

    public static function hash(string $endpoint): string
    {
        return hash('sha256', $endpoint);
    }
}
