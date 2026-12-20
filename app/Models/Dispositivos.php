<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Dispositivos extends Model
{
    use HasFactory;

    protected $fillable = [
        'instancia',
        'id_usuario',
        'estado',
        'estado_conexion',
        'numero',
        'nombre_perfil',
        'foto',
        'conectado_en',
        'vinculado_en',
        'canal',
        'updated_at',
        'created_at',
    ];

    protected $casts = [
        'conectado_en' => 'datetime',
        'vinculado_en' => 'datetime',
    ];

    public function instagram(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(CuentaInstagram::class, 'id_dispositivo');
    }

    public function esInstagram(): bool
    {
        return $this->canal === 'instagram';
    }

    /** Solo números de WhatsApp (Evolution): dispositivos, estados, estadísticas, número de la plataforma. */
    public function scopeWhatsapp($query)
    {
        return $query->where(fn ($q) => $q->where('canal', 'whatsapp')->orWhereNull('canal'));
    }
}
