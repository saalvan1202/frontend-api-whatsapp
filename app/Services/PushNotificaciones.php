<?php

namespace App\Services;

use App\Models\SuscripcionPush;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\VAPID;
use Minishlink\WebPush\WebPush;

/**
 * Notificaciones push (Web Push con VAPID) a los navegadores y celulares de una persona: llegan aunque Hilead esté cerrado.
 * Android: Chrome directo. iPhone: iOS 16.4+ con Hilead agregado a la pantalla de inicio.
 * Las claves (VAPID_PUBLIC_KEY / VAPID_PRIVATE_KEY) se crean con `php artisan push:claves`. Sin claves no hace nada.
 */
class PushNotificaciones
{
    public function disponible(): bool
    {
        return (bool) (config('services.webpush.public_key') && config('services.webpush.private_key'));
    }

    public function clavePublica(): ?string
    {
        return config('services.webpush.public_key') ?: null;
    }

    /** $aviso: {titulo, texto, url, tag?}. Borra las suscripciones vencidas (el navegador ya no las acepta). */
    public function enviar(User $user, array $aviso): int
    {
        if (! $this->disponible()) {
            return 0;
        }
        $suscripciones = SuscripcionPush::where('id_usuario', $user->id)->get();
        if ($suscripciones->isEmpty()) {
            return 0;
        }
        // Con logger, la librería anota sus avisos de requisitos (p. ej. "instala GMP o BCMath") en el log en vez de
        // lanzar un E_USER_NOTICE, que Laravel convierte en excepción y hacía fallar todo el envío en Railway.
        $webPush = new WebPush(['VAPID' => [
            'subject' => config('services.webpush.subject'),
            'publicKey' => config('services.webpush.public_key'),
            'privateKey' => config('services.webpush.private_key'),
        ]], ['TTL' => 6 * 3600, 'urgency' => 'high'], logger: Log::channel());

        $payload = json_encode([
            'title' => $aviso['titulo'],
            'body' => $aviso['texto'] ?? '',
            'url' => $aviso['url'] ?? '/',
            'tag' => $aviso['tag'] ?? null,
            'tipo' => $aviso['tipo'] ?? null, // el service worker deja en pantalla los urgentes
        ], JSON_UNESCAPED_UNICODE);

        foreach ($suscripciones as $s) {
            $webPush->queueNotification(Subscription::create([
                'endpoint' => $s->endpoint, 'publicKey' => $s->p256dh, 'authToken' => $s->auth, 'contentEncoding' => 'aes128gcm',
            ]), $payload);
        }

        $enviados = 0;
        try {
            $reportes = iterator_to_array($webPush->flush());
        } catch (\Throwable $e) {
            Log::warning('Push: no se pudo cifrar o enviar. '.$e->getMessage().self::ayudaOpenSsl());

            return 0;
        }
        foreach ($reportes as $reporte) {
            if ($reporte->isSuccess()) {
                $enviados++;
            } elseif ($reporte->isSubscriptionExpired()) {
                SuscripcionPush::where('endpoint_hash', SuscripcionPush::hash($reporte->getEndpoint()))->delete();
            } else {
                Log::warning('Push no enviado: '.$reporte->getReason());
            }
        }

        return $enviados;
    }

    /** @return array{publicKey: string, privateKey: string} */
    public static function crearClaves(): array
    {
        try {
            return VAPID::createVapidKeys();
        } catch (\Throwable $e) {
            throw new \RuntimeException($e->getMessage().'.'.self::ayudaOpenSsl(), 0, $e);
        }
    }

    /**
     * En Windows (Laragon), crear las claves VAPID falla si el proceso no arrancó con OPENSSL_CONF apuntando al openssl.cnf
     * de PHP (lo lee solo al iniciar; putenv() no sirve). Solo afecta a `push:claves`; el envío cifra sin problema:
     *   OPENSSL_CONF="D:/laragon/laragon/bin/php/<versión>/extras/ssl/openssl.cnf" php artisan push:claves --guardar
     * En Linux (Railway) no hace falta.
     */
    private static function ayudaOpenSsl(): string
    {
        return PHP_OS_FAMILY === 'Windows' && ! getenv('OPENSSL_CONF')
            ? ' En Windows arranca el proceso con OPENSSL_CONF='.dirname(PHP_BINARY).'\extras\ssl\openssl.cnf'
            : '';
    }
}
