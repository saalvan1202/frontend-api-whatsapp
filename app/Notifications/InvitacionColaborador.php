<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class InvitacionColaborador extends Notification
{
    public function __construct(
        private string $token,
        private string $admin,
        private ?string $area,
        private int $dias,
    ) {
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Te invitaron a ' . config('app.name'))
            ->greeting("Hola, {$notifiable->name}")
            ->line("{$this->admin} te agregó a su equipo" . ($this->area ? " en el área de **{$this->area}**." : '.'))
            ->line('Para empezar, crea tu contraseña:')
            ->action('Activar mi cuenta', route('invitacion.mostrar', $this->token))
            ->line("El enlace vence en {$this->dias} días. Tu usuario es este correo: {$notifiable->email}")
            ->salutation('— ' . config('app.name'));
    }
}
