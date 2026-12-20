<?php

namespace App\Jobs;

use App\Services\RecordatoriosAgente;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/** Envía un recordatorio de evento a una persona (ver RecordatoriosAgente). Sin reintentos: podría duplicarlo. */
class EnviarRecordatorio implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 60;

    public function __construct(public int $recordatorioId, public int $contactoId) {}

    public function handle(RecordatoriosAgente $recordatorios): void
    {
        $recordatorios->enviarA($this->recordatorioId, $this->contactoId);
    }
}
