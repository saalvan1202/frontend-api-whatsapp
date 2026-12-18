<?php

namespace App\Jobs;

use App\Models\User;
use App\Notifications\AsignacionRecibida;
use App\Services\Notificar;
use App\Services\WhatsappSistema;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/** Avisa al responsable por correo y, si dio su celular, por WhatsApp (desde el número de la plataforma). */
class AvisarAsignacion implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public function __construct(public int $usuarioId, public array $aviso) {}

    public function handle(WhatsappSistema $whatsapp): void
    {
        $user = User::find($this->usuarioId);
        if (! $user) {
            return;
        }

        try {
            $user->notify(new AsignacionRecibida($this->aviso));
        } catch (\Throwable $e) {
            report($e);
        }

        // Campanita + push al celular / computadora.
        try {
            $quien = $this->aviso['autor'] ?? 'El sistema';
            $esCaso = $this->aviso['tipo'] === 'caso';
            Notificar::a($user, $esCaso ? 'asignacion' : 'chat',
                $esCaso ? "Te asignaron {$this->aviso['codigo']}" : 'Te derivaron un chat',
                $esCaso ? "{$quien} · {$this->aviso['titulo']}".(! empty($this->aviso['contacto']) ? " ({$this->aviso['contacto']})" : '') : "{$quien} · {$this->aviso['contacto']}".(! empty($this->aviso['nota']) ? ": {$this->aviso['nota']}" : ''),
                $this->aviso['url'],
                isset($this->aviso['caso']) ? ['caso' => $this->aviso['caso'], 'codigo' => $this->aviso['codigo']] : [],
            );
        } catch (\Throwable $e) {
            report($e);
        }

        if ($user->telefono) {
            $whatsapp->enviarTexto($user->telefono, self::texto($this->aviso), 'asignacion', $user->id);
        }
    }

    public static function texto(array $a): string
    {
        $quien = $a['autor'] ?? 'El sistema';
        $linea = $a['tipo'] === 'caso'
            ? "{$quien} te asignó el caso *{$a['codigo']} · {$a['titulo']}*".(! empty($a['contacto']) ? " ({$a['contacto']})" : '').'.'
            : "{$quien} te derivó el chat con *{$a['contacto']}*.";

        return '*'.config('app.name')."* · {$linea}"
            .(! empty($a['nota']) ? "\nNota: {$a['nota']}" : '')
            ."\n".($a['tipo'] === 'caso' ? 'Ver el caso' : 'Abrir el chat').": {$a['url']}";
    }
}
