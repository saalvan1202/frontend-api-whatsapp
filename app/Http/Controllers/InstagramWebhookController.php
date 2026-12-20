<?php

namespace App\Http\Controllers;

use App\Services\Instagram;
use App\Services\MensajeEntrante;
use App\Support\ChatEventos;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * Webhook de Meta para los mensajes directos de Instagram (uno para toda la app; se configura en la app de Meta).
 *  - GET: verificación (hub.verify_token = INSTAGRAM_WEBHOOK_VERIFY_TOKEN).
 *  - POST: eventos firmados con X-Hub-Signature-256 (secreto de la app). Cada mensaje se procesa igual que uno de WhatsApp.
 */
class InstagramWebhookController extends Controller
{
    public function verificar(Request $request)
    {
        $token = (string) config('services.instagram.verify_token');
        if ($request->query('hub_mode') === 'subscribe' && $token !== '' && hash_equals($token, (string) $request->query('hub_verify_token'))) {
            return response((string) $request->query('hub_challenge'), 200)->header('Content-Type', 'text/plain');
        }

        abort(403);
    }

    public function recibir(Request $request, Instagram $instagram, MensajeEntrante $entrante)
    {
        if (! Instagram::firmaValida($request->getContent(), $request->header('X-Hub-Signature-256'))) {
            abort(403);
        }

        $resultado = $instagram->recibir($request->json()->all());

        foreach ($resultado['mensajes'] as [$dispositivo, $raw]) {
            try {
                $entrante->procesar($dispositivo, $raw);
            } catch (\Throwable $e) {
                // Un error con un mensaje no debe hacer que Meta reintente (y duplique) los demás.
                Log::error('Instagram: no se pudo procesar un mensaje', ['error' => $e->getMessage()]);
                report($e);
            }
        }
        foreach ($resultado['leidos'] as [$instancia, $jid, $clave]) {
            ChatEventos::agregar($instancia, ['tipo' => 'estado', 'id' => $clave, 'jid' => $jid, 'estado' => 'leido']);
        }

        return response()->json(['ok' => true]);
    }

    /** Archivo que se envía por Instagram: Meta lo descarga de este enlace firmado (vence en 1 hora). */
    public function archivo(string $archivo)
    {
        abort_unless(preg_match('/^[a-f0-9\-]{36}\.[A-Za-z0-9]{1,8}$/', $archivo), 404);
        $ruta = "instagram-salida/{$archivo}";
        abort_unless(Storage::exists($ruta), 404);

        return response()->file(Storage::path($ruta));
    }
}
