<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Estado extends Model
{
    protected $table = 'estados';

    protected $fillable = [
        'id_usuario',
        'instancia',
        'tipo',
        'texto',
        'color_fondo',
        'fuente',
        'media_path',
        'media_url',
        'media_mime',
        'todos_contactos',
        'destinatarios',
        'resultado',
        'total',
        'enviados',
        'fallidos',
        'numeros_fallidos',
        'motivos',
        'mensaje_id',
        'error',
    ];

    protected $casts = [
        'todos_contactos' => 'boolean',
        'destinatarios' => 'array',
        'numeros_fallidos' => 'array',
        'motivos' => 'array',
        'fuente' => 'integer',
        'total' => 'integer',
        'enviados' => 'integer',
        'fallidos' => 'integer',
    ];

    // WhatsApp mantiene visible un estado durante 24 horas. Un envío parcial también quedó publicado.
    public function getActivoAttribute(): bool
    {
        return in_array($this->resultado, ['enviado', 'parcial'], true)
            && $this->created_at && $this->created_at->gt(now()->subDay());
    }
}
