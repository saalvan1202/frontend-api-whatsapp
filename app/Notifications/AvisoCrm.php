<?php

namespace App\Notifications;

use App\Notifications\Canales\CanalPush;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

/**
 * Notificación del panel (campanita) y push al celular / computadora.
 * $aviso: {tipo, titulo, texto, url, caso?, push?: bool (false = solo campanita)}.
 * Tipos: caso_nuevo, para_ti, derivar (la IA sugiere a quién), derivado (la IA lo derivó), asignacion, chat, pendiente.
 * Se envía con App\Services\Notificar.
 */
class AvisoCrm extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public function __construct(public array $aviso) {}

    public function via(object $notifiable): array
    {
        return ($this->aviso['push'] ?? true) ? ['database', CanalPush::class] : ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return array_diff_key($this->aviso, ['push' => true]);
    }

    public function toPush(object $notifiable): array
    {
        return [
            'titulo' => $this->aviso['titulo'],
            'texto' => $this->aviso['texto'] ?? '',
            'url' => $this->aviso['url'] ?? '/',
            'tipo' => $this->aviso['tipo'] ?? null,
            // El mismo caso reemplaza su notificación anterior en el celular en lugar de apilarse.
            'tag' => isset($this->aviso['caso']) ? 'caso-'.$this->aviso['caso'] : null,
        ];
    }
}
