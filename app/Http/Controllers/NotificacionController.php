<?php

namespace App\Http\Controllers;

use App\Models\SuscripcionPush;
use App\Services\Notificar;
use App\Services\PushNotificaciones;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Auth;

/**
 * Notificaciones de cada persona: la campanita del panel (tabla notifications) y las suscripciones push
 * de sus navegadores / celulares. La campanita consulta index() cada 30 s.
 */
class NotificacionController extends Controller
{
    private const MAX = 30;

    public function index()
    {
        $user = Auth::user();

        return response()->json([
            'noLeidas' => $user->unreadNotifications()->count(),
            'lista' => $user->notifications()->latest()->limit(self::MAX)->get()->map(fn (DatabaseNotification $n) => [
                'id' => $n->id,
                'tipo' => $n->data['tipo'] ?? 'aviso',
                'titulo' => $n->data['titulo'] ?? '',
                'texto' => $n->data['texto'] ?? '',
                'url' => $n->data['url'] ?? null,
                'leida' => $n->read_at !== null,
                'creada' => $n->created_at?->toIso8601String(),
            ]),
        ]);
    }

    public function leer(string $id)
    {
        Auth::user()->notifications()->whereKey($id)->firstOrFail()->markAsRead();

        return response()->noContent();
    }

    public function leerTodas()
    {
        Auth::user()->unreadNotifications()->update(['read_at' => now()]);

        return response()->noContent();
    }

    /** El navegador aceptó las notificaciones: guarda (o actualiza) su suscripción. */
    public function suscribir(Request $request)
    {
        $data = $request->validate([
            'endpoint' => 'required|url|max:1000|starts_with:https://',
            'keys.p256dh' => 'required|string|max:255',
            'keys.auth' => 'required|string|max:255',
        ]);

        SuscripcionPush::updateOrCreate(['endpoint_hash' => SuscripcionPush::hash($data['endpoint'])], [
            'id_usuario' => Auth::id(),
            'endpoint' => $data['endpoint'],
            'p256dh' => $data['keys']['p256dh'],
            'auth' => $data['keys']['auth'],
            'agente' => mb_substr((string) $request->userAgent(), 0, 255),
        ]);

        return response()->json(['ok' => true]);
    }

    public function desuscribir(Request $request)
    {
        $endpoint = $request->validate(['endpoint' => 'required|string|max:1000'])['endpoint'];
        SuscripcionPush::where('id_usuario', Auth::id())->where('endpoint_hash', SuscripcionPush::hash($endpoint))->delete();

        return response()->noContent();
    }

    /** Botón «Probar»: se manda una notificación a uno mismo. */
    public function probar(PushNotificaciones $push)
    {
        abort_unless($push->disponible(), 422, 'Las notificaciones push no están configuradas en el servidor (VAPID).');
        Notificar::a(Auth::user(), 'prueba', 'Notificaciones activas', 'Así te llegarán los casos nuevos y pendientes.', route('crm'));

        return response()->json(['ok' => true]);
    }
}
