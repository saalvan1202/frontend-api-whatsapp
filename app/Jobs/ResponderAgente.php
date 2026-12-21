<?php

namespace App\Jobs;

use App\Exceptions\IaOcupada;
use App\Services\AgenteIa;
use App\Services\RegistroAgente;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/** Respuesta de un agente de IA a un chat de WhatsApp (ver AgenteIa). */
class ResponderAgente implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    // Reintentos cuando la IA está saturada (IaOcupada): a los 10 s y 30 s. Una respuesta tardía ya no sirve.
    private const ESPERAS = [10, 30];

    public int $tries = 3;

    // Incluye la IA y el "escribiendo…" de cada parte (hasta 3).
    public int $timeout = 120;

    // $revisiones: veces que ya se esperó porque el cliente seguía escribiendo.
    public function __construct(public int $agenteId, public string $instancia, public string $jid, public string $token, public int $revisiones = 0) {}

    public function handle(AgenteIa $agentes): void
    {
        try {
            $agentes->responder($this->agenteId, $this->instancia, $this->jid, $this->token, $this->revisiones);
        } catch (IaOcupada $e) {
            $reintenta = $this->attempts() < $this->tries;
            RegistroAgente::resultado($this->token, $reintenta ? 'reintentando' : 'error', [
                'motivo' => RegistroAgente::motivoIa($e->getMessage(), true),
                'detalle' => "Intento {$this->attempts()} de {$this->tries}: ".$e->getMessage(),
            ]);
            if ($reintenta) {
                $this->release(self::ESPERAS[$this->attempts() - 1] ?? 30);
            }
        } catch (\Throwable $e) {
            // Un fallo al enviar no se reintenta: podría duplicar la respuesta.
            Log::warning("Agente IA {$this->agenteId}: ".$e->getMessage());
            RegistroAgente::fallo($this->token, 'envio', $e->getMessage());
        }
    }

    /** El proceso murió o se pasó del tiempo (no llega al catch de handle). */
    public function failed(?\Throwable $e): void
    {
        RegistroAgente::fallo($this->token, 'proceso', (string) $e?->getMessage());
    }
}
