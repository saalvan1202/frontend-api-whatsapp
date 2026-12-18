<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Correo al responsable cuando le derivan un chat o le asignan un caso (App\Services\AvisoAsignacion).
 * $aviso: {tipo: chat|caso, autor: ?string, contacto, nota, codigo, titulo, embudo, etapa, url}.
 */
class AsignacionRecibida extends Notification
{
    public function __construct(public array $aviso) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $a = $this->aviso;
        $quien = $a['autor'] ?? 'El sistema';
        $correo = (new MailMessage)->greeting("Hola, {$notifiable->name}");

        if ($a['tipo'] === 'caso') {
            $correo->subject("Te asignaron el caso {$a['codigo']}")
                ->line("{$quien} te asignó el caso **{$a['codigo']} · {$a['titulo']}**.")
                ->line(collect(['Contacto' => $a['contacto'] ?? null, 'Embudo' => $a['embudo'] ?? null, 'Etapa' => $a['etapa'] ?? null])
                    ->filter()->map(fn ($v, $k) => "{$k}: {$v}")->implode(' · '));
        } else {
            $correo->subject("Te derivaron un chat: {$a['contacto']}")
                ->line("{$quien} te derivó el chat con **{$a['contacto']}**.");
        }
        if (! empty($a['nota'])) {
            $correo->line("Nota: {$a['nota']}");
        }

        return $correo->action($a['tipo'] === 'caso' ? 'Ver el caso' : 'Abrir el chat', $a['url'])
            ->salutation('— '.config('app.name'));
    }
}
