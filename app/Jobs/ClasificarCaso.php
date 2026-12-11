<?php

namespace App\Jobs;

use App\Services\EntradaCrm;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/** Clasifica un caso de la cola de entrada (palabras clave o IA). Ver EntradaCrm. */
class ClasificarCaso implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;
    public int $timeout = 60;

    public function __construct(public int $casoId, public string $token)
    {
    }

    public function handle(EntradaCrm $entrada): void
    {
        $entrada->clasificar($this->casoId, $this->token);
    }
}
