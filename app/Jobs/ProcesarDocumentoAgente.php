<?php

namespace App\Jobs;

use App\Exceptions\IaOcupada;
use App\Services\DocumentosAgente;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/** Extrae el texto de un documento subido al agente de una empresa (ver DocumentosAgente). */
class ProcesarDocumentoAgente implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    private const ESPERAS = [30, 90, 300];

    public int $tries = 4;

    public int $timeout = 240;

    public function __construct(public int $documentoId) {}

    public function handle(DocumentosAgente $documentos): void
    {
        try {
            $documentos->procesar($this->documentoId, $this->attempts() >= $this->tries);
        } catch (IaOcupada) {
            $this->release(self::ESPERAS[$this->attempts() - 1] ?? 300);
        }
    }
}
