<?php

namespace App\Support;

/**
 * Convierte un mensaje de Evolution API (registro de findMessages o payload del webhook MESSAGES_UPSERT / SEND_MESSAGE)
 * al formato que usa el módulo de chat.
 *
 * tipo: texto | imagen | video | audio | documento | sticker | ubicacion | contacto | encuesta | reaccion | otro
 */
class ChatMensaje
{
    // Tipos de mensaje que no se muestran (control interno de WhatsApp).
    private const IGNORADOS = [
        'protocolMessage', 'senderKeyDistributionMessage', 'associatedChildMessage', 'messageContextInfo',
        'pollUpdateMessage', 'keepInChatMessage', 'encReactionMessage',
    ];

    // Envoltorios que guardan el mensaje real en `.message`.
    private const ENVOLTORIOS = [
        'viewOnceMessage', 'viewOnceMessageV2', 'viewOnceMessageV2Extension', 'ephemeralMessage',
        'documentWithCaptionMessage', 'editedMessage', 'groupMentionedMessage',
    ];

    public static function desde(array $raw): ?array
    {
        $key = $raw['key'] ?? [];
        $id = $key['id'] ?? null;
        if (! $id) {
            return null;
        }

        [$tipoApi, $contenido] = self::desenvolver($raw['message'] ?? [], $raw['messageType'] ?? null);
        if (! $tipoApi || in_array($tipoApi, self::IGNORADOS, true)) {
            return null;
        }

        $base = [
            'id' => $id,
            'jid' => $key['remoteJid'] ?? null,
            'deMi' => (bool) ($key['fromMe'] ?? false),
            'participante' => $key['participant'] ?? ($raw['participant'] ?? null),
            'autor' => $raw['pushName'] ?? null,
            'hora' => self::timestamp($raw['messageTimestamp'] ?? null),
            'estado' => self::estado($raw),
            'tipo' => 'otro',
            'texto' => null,
            'media' => false,
            'mime' => null,
            'archivo' => null,
            'citado' => data_get($contenido, 'contextInfo.quotedMessage') ? self::vistaPrevia(data_get($contenido, 'contextInfo.quotedMessage')) : null,
            'extra' => null,
        ];

        return array_merge($base, self::porTipo($tipoApi, is_array($contenido) ? $contenido : ['text' => $contenido]));
    }

    /**
     * Texto corto para la lista de chats ("📷 Foto", "Hola…").
     */
    public static function vistaPrevia(array $message, ?string $messageType = null): ?string
    {
        [$tipoApi, $contenido] = self::desenvolver($message, $messageType);
        if (! $tipoApi || in_array($tipoApi, self::IGNORADOS, true)) {
            return null;
        }

        $m = self::porTipo($tipoApi, is_array($contenido) ? $contenido : ['text' => $contenido]);

        return match ($m['tipo']) {
            'texto' => $m['texto'],
            'imagen' => '📷 '.($m['texto'] ?: 'Foto'),
            'video' => '🎥 '.($m['texto'] ?: 'Video'),
            'audio' => '🎤 Audio',
            'documento' => '📄 '.($m['archivo'] ?: 'Documento'),
            'sticker' => '💟 Sticker',
            'ubicacion' => '📍 Ubicación',
            'contacto' => '👤 '.($m['extra']['nombre'] ?? 'Contacto'),
            'encuesta' => '📊 '.($m['extra']['pregunta'] ?? 'Encuesta'),
            'reaccion' => 'Reaccionó '.($m['extra']['emoji'] ?? ''),
            default => $m['texto'] ?? 'Mensaje',
        };
    }

    /**
     * @return array{0: ?string, 1: mixed} [tipo de la API, contenido]
     */
    private static function desenvolver(array $message, ?string $messageType): array
    {
        for ($i = 0; $i < 4; $i++) {
            $tipo = null;
            foreach (self::ENVOLTORIOS as $envoltorio) {
                if (isset($message[$envoltorio]['message']) && is_array($message[$envoltorio]['message'])) {
                    $message = $message[$envoltorio]['message'];
                    $tipo = $envoltorio;
                    break;
                }
            }
            if (! $tipo) {
                break;
            }
            $messageType = null; // El tipo real está dentro del envoltorio.
        }

        $candidatos = array_values(array_diff(array_keys($message), ['messageContextInfo', 'base64', 'mediaUrl']));
        $tipo = ($messageType && array_key_exists($messageType, $message)) ? $messageType : ($candidatos[0] ?? $messageType);

        return [$tipo, $tipo ? ($message[$tipo] ?? null) : null];
    }

    private static function porTipo(string $tipo, array $c): array
    {
        return match ($tipo) {
            'conversation' => ['tipo' => 'texto', 'texto' => $c['text'] ?? null],
            'extendedTextMessage' => ['tipo' => 'texto', 'texto' => $c['text'] ?? null],
            'imageMessage' => ['tipo' => 'imagen', 'texto' => $c['caption'] ?? null, 'media' => true, 'mime' => $c['mimetype'] ?? 'image/jpeg'],
            'videoMessage', 'ptvMessage' => [
                'tipo' => 'video', 'texto' => $c['caption'] ?? null, 'media' => true, 'mime' => $c['mimetype'] ?? 'video/mp4',
                'extra' => ['circular' => $tipo === 'ptvMessage', 'gif' => (bool) ($c['gifPlayback'] ?? false)],
            ],
            'audioMessage' => [
                'tipo' => 'audio', 'media' => true, 'mime' => $c['mimetype'] ?? 'audio/ogg',
                'extra' => ['notaDeVoz' => (bool) ($c['ptt'] ?? false), 'segundos' => $c['seconds'] ?? null],
            ],
            'documentMessage' => [
                'tipo' => 'documento', 'texto' => $c['caption'] ?? null, 'media' => true,
                'mime' => $c['mimetype'] ?? 'application/octet-stream', 'archivo' => $c['fileName'] ?? ($c['title'] ?? 'documento'),
                'extra' => ['paginas' => $c['pageCount'] ?? null, 'bytes' => isset($c['fileLength']) ? (int) (is_array($c['fileLength']) ? ($c['fileLength']['low'] ?? 0) : $c['fileLength']) : null],
            ],
            'stickerMessage' => ['tipo' => 'sticker', 'media' => true, 'mime' => $c['mimetype'] ?? 'image/webp', 'extra' => ['animado' => (bool) ($c['isAnimated'] ?? false)]],
            'locationMessage', 'liveLocationMessage' => [
                'tipo' => 'ubicacion',
                'extra' => [
                    'lat' => $c['degreesLatitude'] ?? null, 'lng' => $c['degreesLongitude'] ?? null,
                    'nombre' => $c['name'] ?? null, 'direccion' => $c['address'] ?? null,
                ],
            ],
            'contactMessage' => ['tipo' => 'contacto', 'extra' => self::contacto($c)],
            'contactsArrayMessage' => ['tipo' => 'contacto', 'extra' => self::contacto($c['contacts'][0] ?? [])],
            'pollCreationMessage', 'pollCreationMessageV2', 'pollCreationMessageV3' => [
                'tipo' => 'encuesta',
                'extra' => ['pregunta' => $c['name'] ?? null, 'opciones' => array_map(fn ($o) => $o['optionName'] ?? '', $c['options'] ?? [])],
            ],
            'reactionMessage' => ['tipo' => 'reaccion', 'extra' => ['emoji' => $c['text'] ?? '', 'mensajeId' => $c['key']['id'] ?? null]],
            default => ['tipo' => 'otro', 'texto' => self::textoGenerico($c), 'extra' => ['tipoApi' => $tipo]],
        };
    }

    private static function contacto(array $c): array
    {
        $vcard = (string) ($c['vcard'] ?? '');
        preg_match('/waid=(\d+)/', $vcard, $waid);
        preg_match('/TEL[^:]*:([+\d\s\-()]+)/', $vcard, $tel);

        return [
            'nombre' => $c['displayName'] ?? null,
            'numero' => $waid[1] ?? (isset($tel[1]) ? preg_replace('/\D/', '', $tel[1]) : null),
        ];
    }

    private static function textoGenerico(array $c): ?string
    {
        return $c['text'] ?? $c['caption'] ?? data_get($c, 'body.text') ?? data_get($c, 'header.title') ?? null;
    }

    private static function timestamp($valor): ?int
    {
        if (is_array($valor)) {
            $valor = $valor['low'] ?? null;
        }

        return is_numeric($valor) ? (int) $valor : null;
    }

    // Estado de entrega de un mensaje propio: enviado | entregado | leido | error.
    private static function estado(array $raw): ?string
    {
        if (! ($raw['key']['fromMe'] ?? false)) {
            return null;
        }

        $updates = $raw['MessageUpdate'] ?? [];
        $status = $updates ? (end($updates)['status'] ?? null) : ($raw['status'] ?? null);

        return self::estadoDesde($status);
    }

    public static function estadoDesde($status): ?string
    {
        return match ($status) {
            'READ', 'PLAYED', 4, 5 => 'leido',
            'DELIVERY_ACK', 3 => 'entregado',
            'ERROR', 0 => 'error',
            null => null,
            default => 'enviado',
        };
    }
}
