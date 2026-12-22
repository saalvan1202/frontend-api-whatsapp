<?php

namespace App\Console\Commands;

use App\Models\AgenteCuenta;
use Illuminate\Console\Command;

/**
 * Exporta un agente de una empresa (plantilla + su configuración + eventos) a JSON, para llevarlo a otra base
 * con agentes:importar. No incluye inscripciones, recordatorios ni documentos (los archivos se vuelven a subir).
 */
class ExportarAgente extends Command
{
    protected $signature = 'agentes:exportar {agente : id de agentes_cuenta} {archivo : ruta del JSON de salida}';

    protected $description = 'Exporta la plantilla, la configuración y los eventos de un agente de empresa a JSON';

    public function handle(): int
    {
        $copia = AgenteCuenta::with(['agente', 'eventos', 'documentos'])->find($this->argument('agente'));
        if (! $copia || ! $copia->agente) {
            $this->error('No existe ese agente.');

            return self::FAILURE;
        }

        $p = $copia->agente;
        $datos = [
            'version' => 1,
            'exportado_en' => now()->toIso8601String(),
            'plantilla' => $p->only(['nombre', 'descripcion', 'instrucciones', 'campos', 'capacidades', 'activo']),
            'copia' => $copia->only(['nombre', 'tono', 'tono_detalle', 'datos', 'instrucciones', 'pausa_minutos', 'mensaje_derivar',
                'espera_segundos', 'dividir_mensajes', 'admins', 'habituales_minimo']),
            'eventos' => $copia->eventos->map(fn ($e) => $e->only(['nombre', 'descripcion', 'dias', 'hora', 'duracion_minutos', 'cupo', 'promocionar', 'activo', 'recordatorio']) + ['fecha' => $e->fecha?->toDateString()])->all(),
        ];

        file_put_contents($this->argument('archivo'), json_encode($datos, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $this->info("Exportado «{$copia->nombre}»: plantilla «{$p->nombre}», ".count($datos['eventos']).' evento(s).');
        if ($copia->documentos->isNotEmpty()) {
            $this->warn("Tiene {$copia->documentos->count()} documento(s): no se exportan, vuelve a subirlos en la otra base.");
        }

        return self::SUCCESS;
    }
}
