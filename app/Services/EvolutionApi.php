<?php

namespace App\Services;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Pool;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;

/**
 * Cliente de la API de WhatsApp (Evolution API Lite) de Prime Code.
 */
class EvolutionApi
{
    private string $base;
    private string $key;

    public function __construct()
    {
        $this->base = rtrim((string) config('services.whatsapp.url'), '/');
        $this->key = (string) config('services.whatsapp.key');
    }

    private function http(): PendingRequest
    {
        return Http::withHeaders(['apiKey' => $this->key])->acceptJson()->timeout(10);
    }

    /**
     * GET /instance/fetchInstances, indexado por nombre de instancia.
     * Cada instancia trae `_count` con { Message, Contact, Chat }.
     */
    public function instances(): Collection
    {
        $response = $this->http()->get("{$this->base}/instance/fetchInstances");
        $response->throw();

        return collect($response->json())->keyBy('name');
    }

    /**
     * Cuenta los mensajes enviados (fromMe) de cada instancia: el total y los de cada día.
     * Usa POST /chat/findMessages/{instance} con offset 1 y lee `messages.total`,
     * así no se descarga el contenido de los mensajes. Todas las peticiones van en paralelo.
     *
     * @param  string[]  $instances
     * @param  Carbon[]  $days  Inicio de cada día a contar.
     * @return array<string, array{total: ?int, days: array<string, ?int>}>
     */
    public function sentCounts(array $instances, array $days): array
    {
        if (!$instances) {
            return [];
        }

        $responses = Http::pool(function (Pool $pool) use ($instances, $days) {
            $requests = [];
            foreach ($instances as $instance) {
                $url = "{$this->base}/chat/findMessages/{$instance}";
                $requests[] = $this->pooled($pool, "{$instance}|total")->post($url, $this->sentQuery());

                foreach ($days as $day) {
                    $requests[] = $this->pooled($pool, "{$instance}|{$day->toDateString()}")
                        ->post($url, $this->sentQuery($day->copy()->startOfDay(), $day->copy()->endOfDay()));
                }
            }
            return $requests;
        });

        $result = [];
        foreach ($instances as $instance) {
            $result[$instance] = [
                'total' => $this->total($responses["{$instance}|total"] ?? null),
                'days' => collect($days)->mapWithKeys(fn (Carbon $day) => [
                    $day->toDateString() => $this->total($responses["{$instance}|{$day->toDateString()}"] ?? null),
                ])->all(),
            ];
        }

        return $result;
    }

    /**
     * POST /message/sendStatus/{instance}: publica un estado (historia de 24 h).
     * El archivo va en base64 dentro del JSON: si se envía multipart, la API recibe los
     * booleanos como texto y su validación lo rechaza.
     *
     * La API responde en dos formatos y aquí se normalizan:
     *  - Resumen de envío: { status, success, mensaje, total, enviados, fallidos, numerosFallidos, motivos, data }.
     *    Se decide con `success`, no con el código HTTP: un envío parcial responde 207 (también es 2xx).
     *  - Error general (instancia desconectada, datos inválidos…): { status, error, response: { message } }.
     *
     * @return array{resultado: string, mensaje: ?string, total: ?int, enviados: ?int, fallidos: ?int,
     *               numerosFallidos: array, motivos: array, id: ?string, http: ?int}
     */
    public function sendStatus(string $instance, array $payload): array
    {
        $base = ['mensaje' => null, 'total' => null, 'enviados' => null, 'fallidos' => null,
                 'numerosFallidos' => [], 'motivos' => [], 'id' => null, 'http' => null];

        try {
            // Con muchos contactos la API puede tardar varios minutos.
            $response = Http::withHeaders(['apiKey' => $this->key])
                ->acceptJson()
                ->timeout(300)
                ->post("{$this->base}/message/sendStatus/{$instance}", $payload);
        } catch (\Throwable $e) {
            return ['resultado' => 'error', 'mensaje' => 'No hubo respuesta de la API: ' . $e->getMessage()] + $base;
        }

        $body = $response->json() ?? [];
        $base['http'] = $response->status();

        // Formato nuevo: resumen del envío.
        if (is_array($body) && array_key_exists('success', $body)) {
            $enviados = isset($body['enviados']) ? (int) $body['enviados'] : null;
            $resultado = $body['success'] === true
                ? 'enviado'
                : (($response->status() === 207 || $enviados > 0) ? 'parcial' : 'error');

            return [
                'resultado' => $resultado,
                'mensaje' => $this->texto($body['mensaje'] ?? null),
                'total' => isset($body['total']) ? (int) $body['total'] : null,
                'enviados' => $enviados,
                'fallidos' => isset($body['fallidos']) ? (int) $body['fallidos'] : null,
                'numerosFallidos' => array_values((array) ($body['numerosFallidos'] ?? [])),
                'motivos' => array_values(array_map(fn ($m) => $this->texto($m), (array) ($body['motivos'] ?? []))),
                'id' => data_get($body, 'data.key.id') ?? data_get($body, 'key.id'),
            ] + $base;
        }

        // Formato de error general.
        if (!$response->successful()) {
            $message = data_get($body, 'response.message') ?? ($body['message'] ?? null) ?? ($body['error'] ?? null) ?? $response->body();
            return ['resultado' => 'error', 'mensaje' => $this->texto($message)] + $base;
        }

        // Formato anterior (2xx sin resumen): solo se sabe que la API lo aceptó.
        return ['resultado' => 'enviado', 'id' => data_get($body, 'key.id')] + $base;
    }

    private function texto($value): ?string
    {
        if ($value === null) {
            return null;
        }
        if (is_array($value)) {
            $value = implode(' ', \Illuminate\Support\Arr::flatten($value));
        }

        return \Illuminate\Support\Str::limit((string) $value, 500);
    }

    private function pooled(Pool $pool, string $as)
    {
        return $pool->as($as)->withHeaders(['apiKey' => $this->key])->acceptJson()->timeout(10);
    }

    private function sentQuery(?Carbon $from = null, ?Carbon $to = null): array
    {
        $where = ['key' => ['fromMe' => true]];
        if ($from && $to) {
            $where['messageTimestamp'] = ['gte' => $from->toIso8601String(), 'lte' => $to->toIso8601String()];
        }

        return ['where' => $where, 'page' => 1, 'offset' => 1];
    }

    private function total($response): ?int
    {
        if (!$response instanceof \Illuminate\Http\Client\Response || !$response->successful()) {
            return null;
        }

        $total = $response->json('messages.total');

        return is_numeric($total) ? (int) $total : null;
    }
}
