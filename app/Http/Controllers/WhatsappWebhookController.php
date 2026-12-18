<?php

namespace App\Http\Controllers;

use App\Models\ChatLectura;
use App\Models\Dispositivos;
use App\Services\AvanceAutomatico;
use App\Services\AvanceIa;
use App\Services\EntradaCrm;
use App\Support\ChatEquipo;
use App\Support\ChatEventos;
use App\Support\ChatMensaje;
use App\Support\Contactos;
use App\Support\UsoWhatsapp;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * Recibe los webhooks de la API de WhatsApp (Evolution API 2.3.8).
 *
 * Payload: { event: "connection.update", instance: "<instancia>", data: {...}, date_time, server_url, apikey }
 *  - connection.update → data: { state: open|connecting|close|refused, statusReason, wuid?, profileName?, profilePictureUrl? }
 *  - qrcode.updated    → data: { qrcode: { instance, pairingCode, code, base64 } }
 */
class WhatsappWebhookController extends Controller
{
    // Cuánto dura en caché el último QR que mandó la API (la API lo renueva antes de que venza).
    private const QR_TTL = 60;

    public function __invoke(Request $request)
    {
        $secret = (string) config('services.whatsapp.webhook_secret');
        if ($secret === '' || ! hash_equals($secret, (string) $request->header('X-Webhook-Secret'))) {
            abort(401);
        }

        // La API manda el evento en minúsculas con punto ("connection.update"); se normaliza a CONNECTION_UPDATE.
        $event = strtoupper(str_replace(['.', '-'], '_', (string) $request->input('event')));
        $instancia = (string) $request->input('instance');

        $dispositivo = $instancia !== '' ? Dispositivos::where('instancia', $instancia)->first() : null;
        if (! $dispositivo) {
            // Instancia que no es de esta app: se responde 200 para que la API no reintente.
            return response()->json(['ok' => true, 'ignorado' => true]);
        }

        match ($event) {
            'CONNECTION_UPDATE' => $this->connectionUpdate($dispositivo, (array) $request->input('data', [])),
            'QRCODE_UPDATED' => $this->qrcodeUpdated($dispositivo, (array) $request->input('data', [])),
            'MESSAGES_UPSERT', 'SEND_MESSAGE' => $this->mensajeNuevo($dispositivo, (array) $request->input('data', [])),
            'MESSAGES_UPDATE' => $this->mensajeActualizado($instancia, (array) $request->input('data', [])),
            default => null,
        };

        return response()->json(['ok' => true]);
    }

    // Mensaje recibido, enviado desde el teléfono (MESSAGES_UPSERT) o enviado por la API (SEND_MESSAGE).
    private function mensajeNuevo(Dispositivos $dispositivo, array $data): void
    {
        $instancia = $dispositivo->instancia;

        // Normalmente llega un solo mensaje; algunas versiones mandan una lista.
        $mensajes = array_is_list($data) ? $data : [$data];

        foreach ($mensajes as $raw) {
            // La API cambia el jid "@lid" por el número: se devuelve al jid de la lista de chats y se guarda el contacto.
            $mensaje = is_array($raw) ? ChatMensaje::desde(Contactos::normalizarMensaje($dispositivo, $raw)) : null;
            if ($mensaje) {
                ChatEventos::agregar($instancia, ['tipo' => 'mensaje', 'mensaje' => $mensaje]);
                UsoWhatsapp::registrar($instancia, $mensaje, $dispositivo->vinculado_en);
                $this->contarSinVer($instancia, $mensaje);
                // CRM: con el caso ya en un embudo, la IA sigue la conversación (cliente y respuestas) para moverlo de etapa.
                app(AvanceIa::class)->alMensaje($dispositivo, $mensaje);

                // Si el cliente vuelve a escribir en un chat resuelto, se reabre con la misma persona.
                if (! $mensaje['deMi'] && $mensaje['tipo'] !== 'reaccion' && $mensaje['jid'] && $mensaje['jid'] !== 'status@broadcast') {
                    ChatEquipo::reabrirSiResuelto($instancia, $mensaje['jid']);
                    // CRM: etapas que pasan a otra cuando el cliente responde.
                    app(AvanceAutomatico::class)->alResponder($dispositivo, $mensaje);
                    // CRM: conversación nueva → cola de entrada; se clasifica en segundo plano.
                    app(EntradaCrm::class)->alRecibir($dispositivo, $mensaje);
                }
            }
        }
    }

    /**
     * Mensajes sin ver (los cuenta Hilead; el número de la API no baja al leer en el celular): uno recibido suma 1 y
     * una respuesta nuestra (desde Hilead o el celular) lo deja en 0. El webhook puede repetir un mensaje.
     */
    private function contarSinVer(string $instancia, array $m): void
    {
        $jid = $m['jid'] ?? null;
        if (! $jid || $jid === 'status@broadcast' || empty($m['id']) || ($m['tipo'] ?? null) === 'reaccion') {
            return;
        }
        if (! Cache::add("lectura:visto:{$instancia}:{$m['id']}", 1, now()->addHours(6))) {
            return;
        }
        if (! empty($m['deMi'])) {
            ChatLectura::respondido($instancia, $jid);

            return;
        }
        // Mensajes viejos que la API reenvía al sincronizar no cuentan.
        if (! empty($m['hora']) && $m['hora'] < now()->subHours(6)->timestamp) {
            return;
        }
        ChatLectura::recibido($instancia, $jid);
    }

    // Cambio de estado de entrega (enviado → entregado → leído).
    private function mensajeActualizado(string $instancia, array $data): void
    {
        $items = array_is_list($data) ? $data : [$data];

        foreach ($items as $u) {
            $estado = ChatMensaje::estadoDesde($u['status'] ?? null);
            if (! empty($u['keyId']) && ($u['fromMe'] ?? false) && $estado) {
                ChatEventos::agregar($instancia, [
                    'tipo' => 'estado', 'id' => $u['keyId'], 'jid' => $u['remoteJid'] ?? null, 'estado' => $estado,
                ]);
            }
        }
    }

    private function connectionUpdate(Dispositivos $dispositivo, array $data): void
    {
        $state = $data['state'] ?? null;
        if (! in_array($state, ['open', 'connecting', 'close', 'refused'], true)) {
            return;
        }

        $dispositivo->estado_conexion = $state;

        if ($state === 'open') {
            $numeroAnterior = $dispositivo->numero;
            if (! empty($data['wuid'])) {
                $dispositivo->numero = explode('@', $data['wuid'])[0];
            }
            // Vinculación: la primera vez, o si ahora es otro número. Reconectar o volver a vincular el mismo no la cambia.
            if (! $dispositivo->vinculado_en || ($numeroAnterior && $dispositivo->numero && $numeroAnterior !== $dispositivo->numero)) {
                $dispositivo->vinculado_en = now();
            }
            $dispositivo->nombre_perfil = $data['profileName'] ?? $dispositivo->nombre_perfil;
            $dispositivo->foto = $data['profilePictureUrl'] ?? $dispositivo->foto;
            $dispositivo->conectado_en = now();
            Cache::forget($this->qrKey($dispositivo->instancia));
        }

        $dispositivo->save();

        Cache::forget('dashboard:'.$dispositivo->id_usuario);
    }

    private function qrcodeUpdated(Dispositivos $dispositivo, array $data): void
    {
        $base64 = data_get($data, 'qrcode.base64');
        if (is_string($base64) && $base64 !== '') {
            Cache::put($this->qrKey($dispositivo->instancia), $base64, self::QR_TTL);
        }
    }

    public static function qrKey(string $instancia): string
    {
        return "whatsapp:qr:{$instancia}";
    }
}
