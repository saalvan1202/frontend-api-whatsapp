<?php

namespace App\Events;

use App\Models\Caso;
use App\Models\Etapa;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Un caso se creó en una etapa o pasó a otra. Las automatizaciones (mensajes, reuniones) se enganchan aquí.
 * $anterior null = caso recién creado.
 */
class CasoEntroAEtapa
{
    use Dispatchable;

    public function __construct(public Caso $caso, public ?Etapa $anterior)
    {
    }
}
