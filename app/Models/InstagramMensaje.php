<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Mensaje directo de Instagram guardado por Hilead. registro() lo devuelve con la forma de un mensaje de Evolution API. */
class InstagramMensaje extends Model
{
    protected $table = 'instagram_mensajes';

    protected $fillable = ['instancia', 'jid', 'clave', 'mid', 'de_mi', 'tipo', 'texto', 'media_url', 'mime', 'estado', 'enviado_en'];

    protected $casts = ['de_mi' => 'boolean', 'enviado_en' => 'datetime'];

    // tipo → [messageType de Evolution, mime por defecto]
    private const TIPOS = [
        'imagen' => ['imageMessage', 'image/jpeg'],
        'video' => ['videoMessage', 'video/mp4'],
        'audio' => ['audioMessage', 'audio/mp4'],
        'documento' => ['documentMessage', 'application/octet-stream'],
    ];

    /** Id corto y estable de un mid de Meta (los mid son largos y con caracteres que no sirven en una URL). */
    public static function claveDe(string $mid): string
    {
        return 'IG'.substr(sha1($mid), 0, 30);
    }

    /** El mensaje como lo devuelve Evolution (findMessages / webhook): así lo entiende todo el resto de la app. */
    public function registro(?string $nombre = null): array
    {
        if (isset(self::TIPOS[$this->tipo])) {
            [$tipoApi, $mime] = self::TIPOS[$this->tipo];
            $contenido = ['mimetype' => $this->mime ?: $mime, 'caption' => $this->texto];
            if ($this->tipo === 'documento') {
                $contenido['fileName'] = 'archivo';
            }
            $message = [$tipoApi => $contenido];
        } else {
            $tipoApi = 'conversation';
            $message = ['conversation' => (string) $this->texto];
        }

        return array_filter([
            'key' => ['id' => $this->clave, 'remoteJid' => $this->jid, 'fromMe' => $this->de_mi],
            'pushName' => $this->de_mi ? null : $nombre,
            'message' => $message,
            'messageType' => $tipoApi,
            'messageTimestamp' => $this->enviado_en->timestamp,
            'status' => $this->de_mi ? ($this->estado === 'leido' ? 'READ' : 'SERVER_ACK') : null,
        ], fn ($v) => $v !== null);
    }
}
