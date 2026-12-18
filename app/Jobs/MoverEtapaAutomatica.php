<?php

namespace App\Jobs;

use App\Services\AvanceAutomatico;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/** Pasa el caso a la etapa configurada en su automatización "pasar a otra etapa" (si sigue donde estaba). */
class MoverEtapaAutomatica implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public function __construct(public int $casoId, public int $etapaId, public ?string $desde) {}

    public function handle(AvanceAutomatico $avance): void
    {
        $avance->ejecutar($this->casoId, $this->etapaId, $this->desde);
    }
}
