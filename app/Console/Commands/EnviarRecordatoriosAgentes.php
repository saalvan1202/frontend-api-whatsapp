<?php

namespace App\Console\Commands;

use App\Services\RecordatoriosAgente;
use Illuminate\Console\Command;

/** Cada minuto: crea los recordatorios automáticos de los eventos y pone en marcha los que ya tocan. */
class EnviarRecordatoriosAgentes extends Command
{
    protected $signature = 'agentes:recordatorios';

    protected $description = 'Recordatorios de eventos de los agentes de IA por WhatsApp';

    public function handle(RecordatoriosAgente $recordatorios): int
    {
        $creados = $recordatorios->generarAutomaticos();
        $iniciados = $recordatorios->despachar();
        if ($creados || $iniciados) {
            $this->info("Automáticos creados: {$creados}. En envío: {$iniciados}.");
        }

        return self::SUCCESS;
    }
}
