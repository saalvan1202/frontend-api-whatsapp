<?php

namespace App\Notifications\Canales;

use App\Services\PushNotificaciones;
use Illuminate\Notifications\Notification;

/** Canal de notificaciones de Laravel que envía push al celular / computadora (la notificación define toPush()). */
class CanalPush
{
    public function __construct(private PushNotificaciones $push) {}

    public function send(object $notifiable, Notification $notification): void
    {
        if (method_exists($notification, 'toPush')) {
            $this->push->enviar($notifiable, $notification->toPush($notifiable));
        }
    }
}
