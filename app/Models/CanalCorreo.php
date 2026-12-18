<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

/**
 * Cuenta SMTP para enviar correos (Mailtrap, Gmail…). La activa reemplaza a MAIL_* del .env.
 */
class CanalCorreo extends Model
{
    protected $table = 'canales_correo';

    public const CACHE = 'canal_correo_activo';

    protected $fillable = [
        'nombre', 'proveedor', 'host', 'puerto', 'usuario', 'password', 'cifrado',
        'remitente_correo', 'remitente_nombre', 'activo',
    ];

    protected $hidden = ['password'];

    protected $casts = [
        'password' => 'encrypted',
        'activo' => 'boolean',
        'prueba_ok' => 'boolean',
        'probado_en' => 'datetime',
        'puerto' => 'integer',
    ];

    protected static function booted(): void
    {
        // La configuración del canal activo se guarda en caché; cualquier cambio la renueva.
        static::saved(fn () => Cache::forget(self::CACHE));
        static::deleted(fn () => Cache::forget(self::CACHE));
    }

    /** Configuración de mailer SMTP de Laravel para este canal. */
    public function configMailer(): array
    {
        // Mailtrap Email Sending va por su API HTTPS (Railway bloquea SMTP en el plan Hobby); el sandbox sigue por SMTP.
        if ($this->host === 'live.smtp.mailtrap.io') {
            return ['transport' => 'mailtrap-api', 'token' => $this->password, 'timeout' => 15];
        }

        return [
            'transport' => 'smtp',
            'host' => $this->host,
            'port' => $this->puerto,
            'encryption' => $this->cifrado ?: null,
            'username' => $this->usuario,
            'password' => $this->password,
            'timeout' => 15,
            'local_domain' => null,
        ];
    }
}
