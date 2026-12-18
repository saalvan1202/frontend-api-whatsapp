<?php

namespace App\Support;

use App\Models\Contacto;
use App\Models\Dispositivos;
use App\Services\EvolutionApi;
use Illuminate\Support\Facades\Log;

/**
 * Identidad de los contactos.
 *
 * La API lista los chats con el jid "@lid", pero en el webhook (MESSAGES_UPSERT) reemplaza ese jid por el número
 * ("<número>@s.whatsapp.net") cuando lo conoce. Aquí se devuelve el mensaje al jid de la lista de chats, para que
 * calce con el chat abierto, las asignaciones y el CRM, y se guarda el contacto con su número real.
 */
class Contactos
{
    private const OMITIR = ['@g.us', '@broadcast', '@newsletter'];

    /** Corrige el jid del mensaje crudo del webhook y registra el contacto. Devuelve el mensaje corregido. */
    public static function normalizarMensaje(Dispositivos $dispositivo, array $raw): array
    {
        $key = $raw['key'] ?? [];
        $jid = (string) ($key['remoteJid'] ?? '');
        if ($jid === '' || self::omitir($jid)) {
            return $raw;
        }

        $telefono = null;
        if (str_ends_with($jid, '@s.whatsapp.net')) {
            $telefono = self::digitos($jid);
            if (($key['addressingMode'] ?? null) === 'lid') {
                $lid = self::lidDe($dispositivo, $telefono, $key['id'] ?? null);
                if ($lid) {
                    $raw['key']['remoteJid'] = $lid;
                    $raw['key']['remoteJidAlt'] = $jid;
                    $jid = $lid;
                }
            }
        } elseif (str_ends_with((string) ($key['remoteJidAlt'] ?? ''), '@s.whatsapp.net')) {
            $telefono = self::digitos($key['remoteJidAlt']);
        }

        $deMi = (bool) ($key['fromMe'] ?? false);
        self::registrar($dispositivo->id_usuario, $jid, $telefono, $deMi ? null : ($raw['pushName'] ?? null), ! $deMi);

        return $raw;
    }

    /** Crea o actualiza el contacto. No borra datos que ya tenga (teléfono, nombre). */
    public static function registrar(int $cuentaId, string $jid, ?string $telefono = null, ?string $nombre = null, bool $mensajeEntrante = false): ?Contacto
    {
        if (self::omitir($jid)) {
            return null;
        }

        try {
            $contacto = Contacto::firstOrNew(['id_cuenta' => $cuentaId, 'jid' => $jid]);
            if ($telefono && ! $contacto->telefono) {
                $contacto->telefono = $telefono;
            }
            $nombre = trim((string) $nombre);
            if ($nombre !== '' && ! $contacto->nombre) {
                $contacto->nombre = mb_substr($nombre, 0, 255);
            }
            if ($mensajeEntrante) {
                $contacto->ultimo_mensaje_en = now();
            }
            if ($contacto->isDirty() || ! $contacto->exists) {
                $contacto->save();
            }

            return $contacto;
        } catch (\Illuminate\Database\UniqueConstraintViolationException) {
            // Dos webhooks del mismo contacto al mismo tiempo: el otro ya lo creó.
            return Contacto::where('id_cuenta', $cuentaId)->where('jid', $jid)->first();
        }
    }

    /**
     * Contacto de un chat (para abrir un caso desde el chat). Si es "@lid" y no se conoce el número,
     * se busca en sus mensajes guardados en la API (remoteJidAlt).
     */
    public static function deChat(Dispositivos $dispositivo, string $jid, ?string $nombre = null): ?Contacto
    {
        $contacto = self::registrar($dispositivo->id_usuario, $jid, str_ends_with($jid, '@s.whatsapp.net') ? self::digitos($jid) : null, $nombre);

        if ($contacto && ! $contacto->telefono && str_ends_with($jid, '@lid')) {
            try {
                $records = app(EvolutionApi::class)->messages($dispositivo->instancia, ['key' => ['remoteJid' => $jid]], 1, 20)['records'];
                $alt = collect($records)->map(fn ($r) => data_get($r, 'key.remoteJidAlt'))->first(fn ($a) => is_string($a) && str_ends_with($a, '@s.whatsapp.net'));
                if ($alt) {
                    $contacto->update(['telefono' => self::digitos($alt)]);
                }
            } catch (\Throwable $e) {
                Log::info('No se pudo completar el teléfono del contacto: '.$e->getMessage());
            }
        }

        return $contacto;
    }

    /** jid "@lid" de un número: primero en contactos; si no, en el mensaje guardado por la API (la API lo guarda antes de avisar). */
    private static function lidDe(Dispositivos $dispositivo, string $telefono, ?string $mensajeId): ?string
    {
        $lid = Contacto::where('id_cuenta', $dispositivo->id_usuario)
            ->where('telefono', $telefono)
            ->where('jid', 'like', '%@lid')
            ->value('jid');
        if ($lid || ! $mensajeId) {
            return $lid;
        }

        try {
            $records = app(EvolutionApi::class)->messages($dispositivo->instancia, ['key' => ['id' => $mensajeId]], 1, 1)['records'];
            $guardado = data_get($records, '0.key.remoteJid');

            return is_string($guardado) && str_ends_with($guardado, '@lid') ? $guardado : null;
        } catch (\Throwable $e) {
            Log::info('No se pudo resolver el @lid de un mensaje: '.$e->getMessage());

            return null;
        }
    }

    private static function omitir(string $jid): bool
    {
        foreach (self::OMITIR as $sufijo) {
            if (str_ends_with($jid, $sufijo)) {
                return true;
            }
        }

        return false;
    }

    private static function digitos(string $jid): string
    {
        return preg_replace('/\D/', '', explode('@', explode(':', $jid)[0])[0]);
    }

    /**
     * Cambia el nombre del contacto (solo en nuestra base; WhatsApp no se toca). Queda marcado como editado, así
     * manda sobre el pushName en la lista de chats. Los títulos automáticos "Conversación con …" de sus casos se ajustan.
     */
    public static function renombrar(Contacto $contacto, string $nombre): Contacto
    {
        $anterior = 'Conversación con '.$contacto->etiqueta();
        $contacto->update(['nombre' => mb_substr(trim($nombre), 0, 255), 'nombre_editado_en' => now()]);

        $contacto->casos()->where('titulo', $anterior)
            ->update(['titulo' => mb_substr('Conversación con '.$contacto->etiqueta(), 0, 150)]);

        return $contacto;
    }

    /**
     * Nombres puestos a mano en la cuenta, por jid (el del chat y el del número), para la lista de chats.
     *
     * @return array<string, string>
     */
    public static function nombresEditados(int $cuentaId): array
    {
        $mapa = [];
        Contacto::where('id_cuenta', $cuentaId)->whereNotNull('nombre_editado_en')->whereNotNull('nombre')
            ->get(['jid', 'telefono', 'nombre'])
            ->each(function (Contacto $c) use (&$mapa) {
                $mapa[$c->jid] = $c->nombre;
                if ($c->telefono) {
                    $mapa[$c->telefono.'@s.whatsapp.net'] ??= $c->nombre;
                }
            });

        return $mapa;
    }
}
