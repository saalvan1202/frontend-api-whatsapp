<?php

namespace App\Jobs;

use App\Exceptions\IaOcupada;
use App\Services\AvanceIa;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/** Decide con IA si un caso abierto pasa a otra etapa. Ver AvanceIa. */
class EvaluarEtapa implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    // Reintentos cuando la IA está saturada (IaOcupada): a los 30 s, 2 min y 5 min.
    private const ESPERAS = [30, 120, 300];

    public int $tries = 4;

    public int $timeout = 60;

    public function __construct(public int $casoId, public string $token) {}

    public function handle(AvanceIa $avance): void
    {
        try {
            $avance->evaluar($this->casoId, $this->token, $this->attempts() < $this->tries);
        } catch (IaOcupada) {
            $this->release(self::ESPERAS[$this->attempts() - 1] ?? 300);
        }
    }
}
