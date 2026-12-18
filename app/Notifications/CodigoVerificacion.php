<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class CodigoVerificacion extends Notification
{
    public function __construct(private string $codigo, private int $minutos)
    {
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject("Tu código de verificación: {$this->codigo}")
            ->greeting(isset($notifiable->name) ? "Hola, {$notifiable->name}" : "Hola")
            ->line('Usa este código para validar tu inicio de sesión:')
            ->line("**{$this->codigo}**")
            ->line("Vence en {$this->minutos} minutos.")
            ->line('Si no fuiste tú, ignora este correo y cambia tu contraseña.')
            ->salutation('— ' . config('app.name'));
    }
}
