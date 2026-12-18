<?php

namespace App\Jobs;

use App\Exceptions\IaOcupada;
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

    // Reintentos cuando la IA está saturada (IaOcupada): a los 20 s, 1 min y 2 min.
    private const ESPERAS = [20, 60, 120];

    public int $tries = 4;
    public int $timeout = 60;

    public function __construct(public int $casoId, public string $token)
    {
    }

    public function handle(EntradaCrm $entrada): void
    {
        try {
            $entrada->clasificar($this->casoId, $this->token, $this->attempts() < $this->tries);
        } catch (IaOcupada) {
            $this->release(self::ESPERAS[$this->attempts() - 1] ?? 120);
        }
    }
}
