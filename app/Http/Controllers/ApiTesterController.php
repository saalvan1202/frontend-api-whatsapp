<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\Rule;

/**
 * Probador de la documentación de la API: reenvía la petición a la API de WhatsApp desde el
 * servidor, para que la API key nunca llegue al navegador. Solo permite los endpoints de envío
 * documentados y los dispositivos del usuario autenticado.
 */
class ApiTesterController extends Controller
{
    private const ENDPOINTS = ['sendText', 'sendMedia', 'sendWhatsAppAudio', 'sendSticker'];

    public function __invoke(Request $request)
    {
        $data = $request->validate([
            'endpoint' => ['required', Rule::in(self::ENDPOINTS)],
            'instanceName' => [
                'required', 'string',
                Rule::exists('dispositivos', 'instancia')->where('id_usuario', Auth::id()),
            ],
            'body' => ['required', 'array'],
            'body.number' => ['required', 'string', 'max:30'],
        ], [
            'instanceName.exists' => 'Solo puedes probar con tus propios dispositivos.',
        ]);

        $base = rtrim((string) config('services.whatsapp.url'), '/');

        try {
            $response = Http::withHeaders(['apiKey' => config('services.whatsapp.key')])
                ->acceptJson()
                ->timeout(60)
                ->post("{$base}/message/{$data['endpoint']}/{$data['instanceName']}", $data['body']);
        } catch (\Throwable $e) {
            return response()->json(['status' => 504, 'ok' => false, 'data' => ['error' => 'La API no respondió: ' . $e->getMessage()]]);
        }

        return response()->json([
            'status' => $response->status(),
            'ok' => $response->successful(),
            'data' => $response->json() ?? $response->body(),
        ]);
    }
}
