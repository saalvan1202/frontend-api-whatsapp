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

    // Las instancias "ig_…" son cuentas de Instagram: sus llamadas las responde AppServicesInstagram con la misma forma.
    private function instagram(): Instagram
    {
        return app(Instagram::class);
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
        if (! $instances) {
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
            return ['resultado' => 'error', 'mensaje' => 'No hubo respuesta de la API: '.$e->getMessage()] + $base;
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
        if (! $response->successful()) {
            $message = data_get($body, 'response.message') ?? ($body['message'] ?? null) ?? ($body['error'] ?? null) ?? $response->body();

            return ['resultado' => 'error', 'mensaje' => $this->texto($message)] + $base;
        }

        // Formato anterior (2xx sin resumen): solo se sabe que la API lo aceptó.
        return ['resultado' => 'enviado', 'id' => data_get($body, 'key.id')] + $base;
    }

    // ───────────────────────── Webhook ─────────────────────────

    // Eventos que la API manda al webhook de cada instancia (conexión + chat).
    // PRESENCE_UPDATE: "escribiendo…" del cliente, para que el agente de IA espere a que termine.
    public const WEBHOOK_EVENTS = ['QRCODE_UPDATED', 'CONNECTION_UPDATE', 'MESSAGES_UPSERT', 'MESSAGES_UPDATE', 'SEND_MESSAGE', 'PRESENCE_UPDATE'];

    public static function webhookConfig(): array
    {
        return [
            'enabled' => true,
            'url' => config('services.whatsapp.webhook_url') ?: route('webhooks.whatsapp'),
            'byEvents' => false,
            'base64' => false,
            'events' => self::WEBHOOK_EVENTS,
            'headers' => ['X-Webhook-Secret' => (string) config('services.whatsapp.webhook_secret')],
        ];
    }

    /**
     * POST /webhook/set/{instance}: la API hace upsert, así que se puede llamar cada vez.
     */
    public function setWebhook(string $instance): bool
    {
        if (Instagram::esInstancia($instance)) {
            return true; // Instagram se suscribe al conectar la cuenta.
        }
        try {
            $response = $this->http()->post("{$this->base}/webhook/set/{$instance}", ['webhook' => self::webhookConfig()]);
            if (! $response->successful()) {
                \Log::warning('No se pudo configurar el webhook de la instancia', [
                    'instancia' => $instance, 'status' => $response->status(), 'body' => $response->body(),
                ]);
            }

            return $response->successful();
        } catch (\Throwable $e) {
            \Log::warning('No se pudo configurar el webhook de la instancia', ['instancia' => $instance, 'error' => $e->getMessage()]);

            return false;
        }
    }

    // ───────────────────────── Chat ─────────────────────────

    /**
     * POST /chat/findChats: chats con su último mensaje, del más reciente al más antiguo.
     * Con $take/$skip, una página (la API pagina en ese mismo orden); con $jid, solo ese chat.
     */
    public function chats(string $instance, ?int $take = null, int $skip = 0, ?string $jid = null): array
    {
        if (Instagram::esInstancia($instance)) {
            return $this->instagram()->chats($instance, $take, $skip, $jid);
        }
        $cuerpo = array_filter(['take' => $take, 'skip' => $skip ?: null, 'where' => $jid ? ['remoteJid' => $jid] : null]);

        return $this->http()->timeout(30)->post("{$this->base}/chat/findChats/{$instance}", $cuerpo ?: (object) [])->throw()->json() ?? [];
    }

    /** POST /chat/findContacts: contactos guardados de la instancia. */
    public function contacts(string $instance): array
    {
        if (Instagram::esInstancia($instance)) {
            return $this->instagram()->contactos($instance);
        }

        return $this->http()->timeout(30)->post("{$this->base}/chat/findContacts/{$instance}", (object) [])->throw()->json() ?? [];
    }

    /** GET /group/fetchAllGroups: nombre (subject) de cada grupo, indexado por jid. */
    public function groupNames(string $instance): array
    {
        if (Instagram::esInstancia($instance)) {
            return [];
        }
        // Falla con excepción: quien la usa decide (el chat usa la última lista buena).
        $response = $this->http()->timeout(10)->get("{$this->base}/group/fetchAllGroups/{$instance}", ['getParticipants' => 'false'])->throw();

        return collect($response->json())->mapWithKeys(fn ($g) => [($g['id'] ?? '') => $g['subject'] ?? null])->filter()->all();
    }

    /**
     * POST /chat/findMessages: mensajes de la API, del más nuevo al más viejo.
     *
     * @return array{total: int, pages: int, records: array}
     */
    public function messages(string $instance, array $where, int $page = 1, int $offset = 30): array
    {
        if (Instagram::esInstancia($instance)) {
            return $this->instagram()->mensajes($instance, $where, $page, $offset);
        }
        $data = $this->http()->timeout(30)->post("{$this->base}/chat/findMessages/{$instance}", [
            'where' => $where, 'page' => $page, 'offset' => $offset,
        ])->throw()->json('messages') ?? [];

        return [
            'total' => (int) ($data['total'] ?? 0),
            'pages' => (int) ($data['pages'] ?? 0),
            'records' => $data['records'] ?? [],
        ];
    }

    /**
     * POST /chat/getBase64FromMediaMessage: descarga el archivo de un mensaje (la API lo busca por key.id).
     *
     * @return array{mimetype: ?string, fileName: ?string, base64: string}|null
     */
    public function media(string $instance, string $messageId): ?array
    {
        if (Instagram::esInstancia($instance)) {
            return $this->instagram()->media($instance, $messageId);
        }
        $response = $this->http()->timeout(120)->post("{$this->base}/chat/getBase64FromMediaMessage/{$instance}", [
            'message' => ['key' => ['id' => $messageId]],
        ]);

        if (! $response->successful() || ! $response->json('base64')) {
            return null;
        }

        return [
            'mimetype' => $response->json('mimetype'),
            'fileName' => $response->json('fileName'),
            'base64' => $response->json('base64'),
        ];
    }

    /** POST /chat/markMessageAsRead. Cada key: { remoteJid, fromMe, id }. */
    public function markAsRead(string $instance, array $keys): void
    {
        if (Instagram::esInstancia($instance)) {
            $this->instagram()->marcarLeido($instance, $keys);

            return;
        }
        if ($keys) {
            $this->http()->post("{$this->base}/chat/markMessageAsRead/{$instance}", ['readMessages' => array_values($keys)]);
        }
    }

    /**
     * POST /message/{endpoint}/{instance}: envía un mensaje (sendText, sendMedia, sendSticker, …).
     * Devuelve el mensaje creado tal como lo guarda la API.
     */
    public function send(string $instance, string $endpoint, array $payload): array
    {
        if (Instagram::esInstancia($instance)) {
            return $this->instagram()->enviar($instance, $endpoint, $payload);
        }
        $response = $this->http()->timeout(120)->post("{$this->base}/message/{$endpoint}/{$instance}", $payload);

        if (! $response->successful()) {
            $body = $response->json() ?? [];
            $message = data_get($body, 'response.message') ?? ($body['message'] ?? null) ?? $response->body();
            throw new \RuntimeException($this->texto($message) ?: 'La API rechazó el mensaje.');
        }

        return $response->json() ?? [];
    }

    // ───────────────────────── Ajustes ─────────────────────────

    /** GET /settings/find. */
    public function settings(string $instance): array
    {
        if (Instagram::esInstancia($instance)) {
            return [];
        }

        return $this->http()->get("{$this->base}/settings/find/{$instance}")->throw()->json() ?? [];
    }

    /** POST /settings/set: la API exige todos los campos, así que se mezclan con los actuales. */
    public function updateSettings(string $instance, array $changes): array
    {
        if (Instagram::esInstancia($instance)) {
            throw new RuntimeException('Instagram no tiene estos ajustes.');
        }
        $current = $this->settings($instance);
        $payload = array_merge([
            'rejectCall' => false, 'msgCall' => '', 'groupsIgnore' => false, 'alwaysOnline' => false,
            'readMessages' => false, 'readStatus' => false, 'syncFullHistory' => false,
        ], array_intersect_key($current, array_flip(['rejectCall', 'msgCall', 'groupsIgnore', 'alwaysOnline', 'readMessages', 'readStatus', 'syncFullHistory'])), $changes);

        $this->http()->post("{$this->base}/settings/set/{$instance}", $payload)->throw();

        return $payload;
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

    /**
     * Mensajes por instancia y día, enviados (fromMe) o recibidos. Para importar el historial de uso.
     *
     * @param  Carbon[]  $days
     * @return array<string, array<string, ?int>> [instancia][Y-m-d] => total (null si la API falló)
     */
    public function dailyCounts(array $instances, array $days, bool $fromMe): array
    {
        if (! $instances || ! $days) {
            return [];
        }

        $responses = Http::pool(function (Pool $pool) use ($instances, $days, $fromMe) {
            $requests = [];
            foreach ($instances as $instance) {
                foreach ($days as $day) {
                    $requests[] = $this->pooled($pool, "{$instance}|{$day->toDateString()}")
                        ->post("{$this->base}/chat/findMessages/{$instance}", [
                            'where' => [
                                'key' => ['fromMe' => $fromMe],
                                'messageTimestamp' => [
                                    'gte' => $day->copy()->startOfDay()->toIso8601String(),
                                    'lte' => $day->copy()->endOfDay()->toIso8601String(),
                                ],
                            ],
                            'page' => 1,
                            'offset' => 1,
                        ]);
                }
            }

            return $requests;
        });

        $result = [];
        foreach ($instances as $instance) {
            foreach ($days as $day) {
                $result[$instance][$day->toDateString()] = $this->total($responses["{$instance}|{$day->toDateString()}"] ?? null);
            }
        }

        return $result;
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
        if (! $response instanceof \Illuminate\Http\Client\Response || ! $response->successful()) {
            return null;
        }

        $total = $response->json('messages.total');

        return is_numeric($total) ? (int) $total : null;
    }
}
