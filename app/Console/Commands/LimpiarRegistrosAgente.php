<?php

namespace App\Console\Commands;

use App\Models\AgenteRegistro;
use App\Services\RegistroAgente;
use Illuminate\Console\Command;

class LimpiarRegistrosAgente extends Command
{
    protected $signature = 'agentes:limpiar-registros';

    protected $description = 'Borra el registro de los agentes de IA más antiguo que '.RegistroAgente::DIAS.' días';

    public function handle(): int
    {
        $n = AgenteRegistro::where('created_at', '<', now()->subDays(RegistroAgente::DIAS))->delete();
        $this->info("Registros borrados: {$n}");

        return self::SUCCESS;
    }
}
