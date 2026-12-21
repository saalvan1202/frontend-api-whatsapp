<?php

namespace App\Console\Commands;

use App\Services\EstadisticasAgente;
use App\Services\RegistroAgente;
use App\Support\MensajesIa;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class LimpiarRegistrosAgente extends Command
{
    protected $signature = 'agentes:limpiar-registros';

    protected $description = 'Resume por día y borra el registro de los agentes de IA más antiguo que '.RegistroAgente::DIAS.' días';

    public function handle(EstadisticasAgente $estadisticas): int
    {
        $n = $estadisticas->archivar(RegistroAgente::DIAS);
        DB::table('agente_mensajes')->where('created_at', '<', now()->subDays(MensajesIa::DIAS))->delete();
        $this->info("Registros borrados: {$n}");

        return self::SUCCESS;
    }
}
