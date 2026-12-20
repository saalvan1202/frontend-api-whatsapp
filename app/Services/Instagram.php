<?php

namespace App\Services;

use App\Models\Contacto;
use App\Models\CuentaInstagram;
use App\Models\Dispositivos;
use App\Models\InstagramMensaje;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;

/**
 * Mensajes directos de Instagram con la API oficial de Meta ("Instagram API with Instagram Login").
 *
 * Cada cuenta conectada es un dispositivo (canal = instagram, instancia "ig_<hex>"). EvolutionApi le pasa a esta clase
 * las llamadas de esas instancias (chats, mensajes, archivos, envíos) y aquí se responden con la misma forma que
 * Evolution: el chat, el CRM, los agentes y los recordatorios funcionan sin saber que es Instagram.
 * Los mensajes se guardan en instagram_mensajes (Meta no da un historial para consultar).
 *
 * Reglas de Meta: solo se puede escribir hasta 24 h después del último mensaje del cliente; texto de máximo 1000
 * caracteres; los archivos se mandan por URL pública (se sirven con un enlace firmado de 1 hora).
 */
class Instagram
{
    public const PREFIJO = 'ig_';

    public const SUFIJO = '@instagram';

    public const SCOPES = ['instagram_business_basic', 'instagram_business_manage_messages'];

    private const MAX_TEXTO = 1000;

    // ───────────────────────── Configuración ─────────────────────────

    public static function configurado(): bool
    {
        return filled(config('services.instagram.client_id')) && filled(config('services.instagram.client_secret'));
    }

    public static function redirectUri(): string
    {
        return config('services.instagram.redirect') ?: route('integraciones.instagram.callback');
    }

    public static function esInstancia(?string $instancia): bool
    {
        return is_string($instancia) && str_starts_with($instancia, self::PREFIJO);
    }

    private static function graph(): string
    {
        return 'https://graph.instagram.com/'.config('services.instagram.version', 'v23.0');
    }

    // ───────────────────────── Conexión (OAuth) ─────────────────────────

    public function urlAutorizacion(string $state): string
    {
        return 'https://www.instagram.com/oauth/authorize?'.http_build_query([
            'client_id' => config('services.instagram.client_id'),
            'redirect_uri' => self::redirectUri(),
            'response_type' => 'code',
            'scope' => implode(',', self::SCOPES),
            'state' => $state,
            'enable_fb_login' => 0,
            'force_reauth' => 'true',
        ]);
    }

    /**
     * Canjea el código por un token de larga duración (60 días), lee la cuenta, la guarda como dispositivo de la cuenta
     * de Hilead y suscribe sus mensajes al webhook. Volver a conectar la misma cuenta solo renueva el token.
     */
    public function conectar(int $cuentaId, int $usuarioId, string $code): Dispositivos
    {
        $corto = Http::asForm()->timeout(20)->post('https://api.instagram.com/oauth/access_token', [
            'client_id' => config('services.instagram.client_id'),
            'client_secret' => config('services.instagram.client_secret'),
            'grant_type' => 'authorization_code',
            'redirect_uri' => self::redirectUri(),
            'code' => $code,
        ]);
        $tokenCorto = $corto->json('access_token') ?? $corto->json('data.0.access_token');
        if (! $corto->successful() || ! $tokenCorto) {
            throw new \RuntimeException('Instagram no aceptó el permiso: '.$this->error($corto));
        }

        $largo = Http::timeout(20)->get('https://graph.instagram.com/access_token', [
            'grant_type' => 'ig_exchange_token',
            'client_secret' => config('services.instagram.client_secret'),
            'access_token' => $tokenCorto,
        ]);
        $token = $largo->json('access_token') ?: $tokenCorto;
        $expira = now()->addSeconds((int) ($largo->json('expires_in') ?: 3600));

        $yo = Http::timeout(20)->get(self::graph().'/me', [
            'fields' => 'user_id,username,name,profile_picture_url,account_type',
            'access_token' => $token,
        ]);
        $igId = (string) ($yo->json('user_id') ?? '');
        if (! $yo->successful() || $igId === '') {
            throw new \RuntimeException('No se pudo leer la cuenta de Instagram: '.$this->error($yo));
        }

        $existente = CuentaInstagram::with('dispositivo')->where('ig_id', $igId)->first();
        if ($existente && $existente->dispositivo && $existente->dispositivo->id_usuario !== $cuentaId) {
            throw new \RuntimeException('Esa cuenta de Instagram ya está conectada en otra empresa.');
        }

        $dispositivo = $existente?->dispositivo ?? new Dispositivos([
            'instancia' => self::PREFIJO.Str::lower(Str::random(20)),
            'id_usuario' => $cuentaId,
            'canal' => 'instagram',
            'estado' => 'A',
            'vinculado_en' => now(),
        ]);
        $dispositivo->fill([
            'nombre_perfil' => '@'.$yo->json('username'),
            'foto' => $yo->json('profile_picture_url'),
            'estado_conexion' => 'open',
            'conectado_en' => now(),
        ])->save();

        CuentaInstagram::updateOrCreate(['id_dispositivo' => $dispositivo->id], [
            'ig_id' => $igId,
            'usuario' => $yo->json('username'),
            'token' => $token,
            'token_expira_en' => $expira,
            'conectado_por' => $usuarioId,
        ]);

        $suscripcion = Http::timeout(20)->withToken($token)->post(self::graph().'/me/subscribed_apps?'.http_build_query([
            'subscribed_fields' => 'messages,messaging_seen,message_reactions',
        ]));
        if (! $suscripcion->successful()) {
            Log::warning('Instagram: no se pudo suscribir el webhook', ['instancia' => $dispositivo->instancia, 'error' => $this->error($suscripcion)]);
        }

        return $dispositivo->fresh('instagram');
    }

    /** Deja de recibir mensajes de la cuenta y la quita (sus mensajes guardados también). */
    public function desconectar(Dispositivos $dispositivo): void
    {
        $cuenta = $dispositivo->instagram;
        if ($cuenta) {
            try {
                Http::timeout(15)->withToken($cuenta->token)->delete(self::graph().'/me/subscribed_apps');
            } catch (\Throwable $e) {
                Log::info('Instagram: no se pudo quitar la suscripción: '.$e->getMessage());
            }
        }
        InstagramMensaje::where('instancia', $dispositivo->instancia)->delete();
        Storage::deleteDirectory("chat-media/{$dispositivo->instancia}");
        $dispositivo->delete();
    }

    /**
     * Renueva los tokens que vencen en menos de 20 días (Meta lo permite si el token tiene más de 24 h).
     * Un token vencido deja la cuenta como desconectada: hay que volver a conectarla.
     */
    public function renovarTokens(): array
    {
        $resultado = ['renovados' => 0, 'vencidos' => 0];
        CuentaInstagram::with('dispositivo')->where('token_expira_en', '<', now()->addDays(20))->get()
            ->each(function (CuentaInstagram $c) use (&$resultado) {
                if ($c->token_expira_en && $c->token_expira_en->isPast()) {
                    $c->dispositivo?->update(['estado_conexion' => 'close']);
                    $resultado['vencidos']++;

                    return;
                }
                if ($c->updated_at && $c->updated_at->gt(now()->subDay())) {
                    return;
                }
                $r = Http::timeout(20)->get('https://graph.instagram.com/refresh_access_token', [
                    'grant_type' => 'ig_refresh_token', 'access_token' => $c->token,
                ]);
                if ($r->successful() && $r->json('access_token')) {
                    $c->update(['token' => $r->json('access_token'), 'token_expira_en' => now()->addSeconds((int) $r->json('expires_in', 5184000))]);
                    $resultado['renovados']++;
                } else {
                    Log::warning('Instagram: no se pudo renovar el token', ['cuenta' => $c->usuario, 'error' => $this->error($r)]);
                }
            });

        return $resultado;
    }

    // ───────────────────────── Webhook (Meta → Hilead) ─────────────────────────

    /** Firma X-Hub-Signature-256 = sha256 HMAC del cuerpo con el secreto de la app. */
    public static function firmaValida(string $cuerpo, ?string $firma): bool
    {
        $secreto = (string) config('services.instagram.client_secret');

        return $secreto !== '' && is_string($firma)
            && hash_equals('sha256='.hash_hmac('sha256', $cuerpo, $secreto), $firma);
    }

    /**
     * Convierte el payload de Meta en mensajes con la forma de Evolution y los guarda.
     * Devuelve [dispositivo, mensaje crudo] para procesarlos igual que los de WhatsApp, y los "leído" de nuestros mensajes.
     *
     * @return array{mensajes: array<int, array{0: Dispositivos, 1: array}>, leidos: array<int, array{0: string, 1: string, 2: string}>}
     */
    public function recibir(array $payload): array
    {
        $salida = ['mensajes' => [], 'leidos' => []];
        if (($payload['object'] ?? null) !== 'instagram') {
            return $salida;
        }

        foreach ((array) ($payload['entry'] ?? []) as $entrada) {
            $cuenta = CuentaInstagram::with('dispositivo')->where('ig_id', (string) ($entrada['id'] ?? ''))->first();
            $dispositivo = $cuenta?->dispositivo;
            if (! $dispositivo) {
                continue;
            }

            foreach ((array) ($entrada['messaging'] ?? []) as $evento) {
                $emisor = (string) data_get($evento, 'sender.id', '');
                $receptor = (string) data_get($evento, 'recipient.id', '');
                $deMi = (bool) data_get($evento, 'message.is_echo', false) || $emisor === $cuenta->ig_id;
                $cliente = $deMi ? $receptor : $emisor;
                if ($cliente === '' || $cliente === $cuenta->ig_id) {
                    continue;
                }
                $jid = $cliente.self::SUFIJO;

                // Nuestros mensajes vistos por el cliente.
                if (isset($evento['read']['mid'])) {
                    $salida['leidos'][] = [$dispositivo->instancia, $jid, InstagramMensaje::claveDe((string) $evento['read']['mid'])];
                    InstagramMensaje::where('instancia', $dispositivo->instancia)->where('jid', $jid)->where('de_mi', true)
                        ->where('estado', '!=', 'leido')->update(['estado' => 'leido']);

                    continue;
                }

                $m = $evento['message'] ?? null;
                if (! is_array($m) || empty($m['mid']) || ! empty($m['is_deleted']) || ! empty($m['is_unsupported'])) {
                    continue;
                }

                $hora = isset($evento['timestamp']) ? (int) floor($evento['timestamp'] / 1000) : now()->timestamp;
                $nombre = $deMi ? null : $this->perfil($dispositivo, $cuenta, $cliente)['nombre'];
                foreach ($this->guardar($dispositivo->instancia, $jid, $m, $deMi, $hora) as $guardado) {
                    $salida['mensajes'][] = [$dispositivo, $guardado->registro($nombre)];
                }
            }
        }

        return $salida;
    }

    /** @return InstagramMensaje[] Un registro por adjunto (o uno de texto). Si ya estaba (eco de un envío nuestro), se devuelve el guardado. */
    private function guardar(string $instancia, string $jid, array $m, bool $deMi, int $hora): array
    {
        $partes = [];
        foreach (array_values((array) ($m['attachments'] ?? [])) as $i => $adjunto) {
            $tipo = (string) ($adjunto['type'] ?? '');
            $url = data_get($adjunto, 'payload.url');
            [$nuestro, $texto] = match ($tipo) {
                'image' => ['imagen', null],
                'video' => ['video', null],
                'audio' => ['audio', null],
                'file' => ['documento', null],
                'animated_image' => ['imagen', null],
                // Publicaciones, reels e historias compartidas: se muestra el enlace.
                default => ['texto', trim('📎 '.($tipo === 'story_mention' ? 'Te mencionó en su historia' : 'Compartió una publicación').($url ? "\n{$url}" : ''))],
            };
            $partes[] = ['mid' => $i ? "{$m['mid']}#{$i}" : $m['mid'], 'tipo' => $nuestro, 'texto' => $texto, 'media_url' => $nuestro === 'texto' ? null : $url];
        }
        if (filled($m['text'] ?? null)) {
            $partes[] = ['mid' => $partes ? "{$m['mid']}#t" : $m['mid'], 'tipo' => 'texto', 'texto' => (string) $m['text'], 'media_url' => null];
        }

        return array_map(fn ($p) => $this->registrar($instancia, $jid, $p['mid'], $deMi, $p['tipo'], $p['texto'], $p['media_url'], null, $hora), $partes);
    }

    private function registrar(string $instancia, string $jid, string $mid, bool $deMi, string $tipo, ?string $texto, ?string $url, ?string $mime, ?int $hora = null): InstagramMensaje
    {
        try {
            return InstagramMensaje::firstOrCreate(['clave' => InstagramMensaje::claveDe($mid)], [
                'instancia' => $instancia, 'jid' => $jid, 'mid' => $mid, 'de_mi' => $deMi, 'tipo' => $tipo,
                'texto' => $texto, 'media_url' => $url, 'mime' => $mime, 'estado' => $deMi ? 'enviado' : null,
                'enviado_en' => $hora ? now()->setTimestamp($hora) : now(),
            ]);
        } catch (\Illuminate\Database\UniqueConstraintViolationException) {
            // El eco del webhook y la respuesta del envío llegaron a la vez.
            return InstagramMensaje::where('clave', InstagramMensaje::claveDe($mid))->firstOrFail();
        }
    }

    /**
     * Nombre y foto de quien escribe (Meta solo manda su id). Se guarda unos días: la foto es una URL que vence.
     *
     * @return array{nombre: ?string, usuario: ?string, foto: ?string}
     */
    public function perfil(Dispositivos $dispositivo, CuentaInstagram $cuenta, string $igsid): array
    {
        $clave = "ig:perfil:{$dispositivo->instancia}:{$igsid}";
        $guardado = Cache::get($clave);
        if (is_array($guardado)) {
            return $guardado;
        }

        $perfil = ['nombre' => null, 'usuario' => null, 'foto' => null];
        try {
            $r = Http::timeout(10)->get(self::graph()."/{$igsid}", ['fields' => 'name,username,profile_pic', 'access_token' => $cuenta->token]);
            if ($r->successful()) {
                $usuario = $r->json('username');
                $perfil = [
                    'nombre' => $r->json('name') ?: ($usuario ? '@'.$usuario : null),
                    'usuario' => $usuario,
                    'foto' => $r->json('profile_pic'),
                ];
            }
        } catch (\Throwable $e) {
            Log::info('Instagram: no se pudo leer el perfil: '.$e->getMessage());
        }
        Cache::put($clave, $perfil, $perfil['nombre'] ? now()->addDays(3) : now()->addMinutes(10));

        return $perfil;
    }

    // ───────────────────────── Lo que EvolutionApi delega ─────────────────────────

    /** Igual que EvolutionApi::chats: chats con su último mensaje, del más reciente al más antiguo. */
    public function chats(string $instancia, ?int $take = null, int $skip = 0, ?string $jid = null): array
    {
        $ultimos = InstagramMensaje::where('instancia', $instancia)
            ->when($jid, fn ($q) => $q->where('jid', $jid))
            ->selectRaw('jid, max(id) as ultimo')->groupBy('jid')
            ->orderByDesc('ultimo')
            ->when($take, fn ($q) => $q->skip($skip)->take($take))
            ->pluck('ultimo');
        $mensajes = InstagramMensaje::whereIn('id', $ultimos)->get()->keyBy('id');
        $nombres = $this->nombres($instancia, $mensajes->pluck('jid')->all());

        return $ultimos->map(fn ($id) => $mensajes[$id] ?? null)->filter()->map(fn (InstagramMensaje $m) => [
            'remoteJid' => $m->jid,
            'pushName' => $nombres[$m->jid]['nombre'] ?? null,
            'profilePicUrl' => $nombres[$m->jid]['foto'] ?? null,
            'lastMessage' => $m->registro($nombres[$m->jid]['nombre'] ?? null),
            'updatedAt' => $m->enviado_en->toIso8601String(),
        ])->values()->all();
    }

    /** Igual que EvolutionApi::contacts. */
    public function contactos(string $instancia): array
    {
        $jids = InstagramMensaje::where('instancia', $instancia)->distinct()->pluck('jid')->all();

        return collect($this->nombres($instancia, $jids))->map(fn ($n, $jid) => [
            'remoteJid' => $jid, 'pushName' => $n['nombre'], 'profilePicUrl' => $n['foto'],
        ])->values()->all();
    }

    /** Nombre (contacto del CRM o perfil guardado) y foto por jid, sin llamar a Meta. */
    private function nombres(string $instancia, array $jids): array
    {
        $cuentaId = Dispositivos::where('instancia', $instancia)->value('id_usuario');
        $contactos = Contacto::where('id_cuenta', $cuentaId)->whereIn('jid', $jids)->pluck('nombre', 'jid');

        return collect($jids)->mapWithKeys(function ($jid) use ($instancia, $contactos) {
            $perfil = Cache::get("ig:perfil:{$instancia}:".Str::before($jid, '@'));

            return [$jid => ['nombre' => $contactos[$jid] ?? ($perfil['nombre'] ?? null), 'foto' => $perfil['foto'] ?? null]];
        })->all();
    }

    /** Igual que EvolutionApi::messages (where: key.remoteJid, key.fromMe, key.id), del más nuevo al más viejo. */
    public function mensajes(string $instancia, array $where, int $pagina = 1, int $porPagina = 30): array
    {
        $q = InstagramMensaje::where('instancia', $instancia)
            ->when(isset($where['key']['remoteJid']), fn ($q) => $q->where('jid', $where['key']['remoteJid']))
            ->when(isset($where['key']['fromMe']), fn ($q) => $q->where('de_mi', (bool) $where['key']['fromMe']))
            ->when(isset($where['key']['id']), fn ($q) => $q->where('clave', $where['key']['id']))
            // Instagram no tiene estados ni grupos.
            ->when(($where['key']['remoteJid'] ?? null) === 'status@broadcast', fn ($q) => $q->whereRaw('1 = 0'));

        $total = (clone $q)->count();
        $registros = $q->orderByDesc('id')->skip(($pagina - 1) * $porPagina)->take($porPagina)->get();
        $nombres = $this->nombres($instancia, $registros->where('de_mi', false)->pluck('jid')->unique()->all());

        return [
            'total' => $total,
            'pages' => (int) ceil($total / max(1, $porPagina)),
            'records' => $registros->map(fn (InstagramMensaje $m) => $m->registro($nombres[$m->jid]['nombre'] ?? null))->all(),
        ];
    }

    /** Igual que EvolutionApi::media: descarga el archivo (Meta da una URL que vence en unos días). */
    public function media(string $instancia, string $clave): ?array
    {
        $m = InstagramMensaje::where('instancia', $instancia)->where('clave', $clave)->first();
        if (! $m?->media_url) {
            return null;
        }
        try {
            $r = Http::timeout(60)->get($m->media_url);
        } catch (\Throwable $e) {
            return null;
        }
        if (! $r->successful()) {
            return null;
        }
        $mime = explode(';', (string) $r->header('Content-Type'))[0] ?: $m->mime;

        return ['mimetype' => $mime, 'fileName' => $m->tipo === 'documento' ? 'archivo' : null, 'base64' => base64_encode($r->body())];
    }

    /** Igual que EvolutionApi::markAsRead: el cliente ve que leímos su mensaje. */
    public function marcarLeido(string $instancia, array $keys): void
    {
        $jid = data_get($keys, '0.remoteJid');
        if ($jid) {
            $this->accion($instancia, $jid, 'mark_seen');
        }
    }

    /**
     * Igual que EvolutionApi::send. Acepta sendText (con delay = "escribiendo…"), sendMedia y sendReaction.
     * Devuelve el mensaje guardado con la forma de Evolution.
     */
    public function enviar(string $instancia, string $endpoint, array $payload): array
    {
        $jid = (string) ($payload['number'] ?? data_get($payload, 'key.remoteJid', ''));
        if (! str_ends_with($jid, self::SUFIJO)) {
            throw new \RuntimeException('Ese chat no es de Instagram.');
        }

        return match ($endpoint) {
            'sendText' => $this->enviarTexto($instancia, $jid, (string) ($payload['text'] ?? ''), (int) ($payload['delay'] ?? 0)),
            'sendMedia' => $this->enviarArchivo($instancia, $jid, $payload),
            'sendReaction' => $this->reaccionar($instancia, $jid, (string) data_get($payload, 'key.id'), (string) ($payload['reaction'] ?? '')),
            default => throw new \RuntimeException('Instagram no permite este tipo de mensaje.'),
        };
    }

    private function enviarTexto(string $instancia, string $jid, string $texto, int $delay = 0): array
    {
        $texto = trim($texto);
        if ($texto === '') {
            throw new \RuntimeException('El mensaje está vacío.');
        }
        if ($delay > 0) {
            // Como el "delay" de Evolution: se muestra "escribiendo…" y se espera antes de enviar.
            $this->accion($instancia, $jid, 'typing_on');
            Sleep::for(min($delay, 20000))->milliseconds();
        }

        $ultimo = [];
        foreach (self::partir($texto) as $parte) {
            $r = $this->post($instancia, ['recipient' => ['id' => Str::before($jid, '@')], 'message' => ['text' => $parte]]);
            $ultimo = $this->registrar($instancia, $jid, (string) $r->json('message_id', Str::uuid()), true, 'texto', $parte, null, null)->registro();
        }

        return $ultimo;
    }

    /** El archivo se guarda y se le pasa a Meta un enlace firmado (1 hora); el texto va aparte (Instagram no tiene "caption"). */
    private function enviarArchivo(string $instancia, string $jid, array $payload): array
    {
        $tipo = match ($payload['mediatype'] ?? 'document') {
            'image' => ['image', 'imagen'],
            'video' => ['video', 'video'],
            'audio' => ['audio', 'audio'],
            default => ['file', 'documento'],
        };
        $mime = (string) ($payload['mimetype'] ?? 'application/octet-stream');
        $nombre = Str::uuid().'.'.(Str::afterLast((string) ($payload['fileName'] ?? ''), '.') ?: 'bin');
        Storage::put("instagram-salida/{$nombre}", base64_decode((string) ($payload['media'] ?? '')));
        $url = URL::temporarySignedRoute('instagram.archivo', now()->addHour(), ['archivo' => $nombre]);

        $r = $this->post($instancia, ['recipient' => ['id' => Str::before($jid, '@')], 'message' => ['attachment' => ['type' => $tipo[0], 'payload' => ['url' => $url]]]]);
        $mensaje = $this->registrar($instancia, $jid, (string) $r->json('message_id', Str::uuid()), true, $tipo[1], null, $url, $mime);
        // El archivo ya es nuestro: se deja en el disco del chat para no depender del enlace.
        $dir = "chat-media/{$instancia}";
        Storage::copy("instagram-salida/{$nombre}", "{$dir}/{$mensaje->clave}");
        Storage::put("{$dir}/{$mensaje->clave}.json", json_encode(['mime' => $mime, 'nombre' => $payload['fileName'] ?? null]));

        if (filled($payload['caption'] ?? null)) {
            $this->enviarTexto($instancia, $jid, (string) $payload['caption']);
        }

        return $mensaje->registro();
    }

    /** Instagram solo tiene la reacción ❤️: cualquier emoji la pone, vacío la quita. */
    private function reaccionar(string $instancia, string $jid, string $clave, string $emoji): array
    {
        $mid = InstagramMensaje::where('instancia', $instancia)->where('clave', $clave)->value('mid');
        if (! $mid) {
            throw new \RuntimeException('No se encontró el mensaje.');
        }
        $this->post($instancia, [
            'recipient' => ['id' => Str::before($jid, '@')],
            'sender_action' => $emoji === '' ? 'unreact' : 'react',
            'payload' => array_filter(['message_id' => Str::before($mid, '#'), 'reaction' => $emoji === '' ? null : 'love']),
        ]);

        return [];
    }

    private function accion(string $instancia, string $jid, string $accion): void
    {
        try {
            $this->post($instancia, ['recipient' => ['id' => Str::before($jid, '@')], 'sender_action' => $accion]);
        } catch (\Throwable $e) {
            // "Escribiendo…" y "visto" no son críticos.
        }
    }

    private function post(string $instancia, array $cuerpo): Response
    {
        $cuenta = CuentaInstagram::whereHas('dispositivo', fn ($q) => $q->where('instancia', $instancia))->first();
        if (! $cuenta) {
            throw new \RuntimeException('La cuenta de Instagram no está conectada.');
        }

        $r = $this->http($cuenta)->post(self::graph().'/me/messages', $cuerpo);
        if (! $r->successful()) {
            // Token vencido o revocado: la cuenta queda desconectada hasta que la vuelvan a conectar.
            if ((int) $r->json('error.code') === 190) {
                $cuenta->dispositivo?->update(['estado_conexion' => 'close']);
            }
            throw new \RuntimeException($this->error($r));
        }

        return $r;
    }

    private function http(CuentaInstagram $cuenta): PendingRequest
    {
        return Http::withToken($cuenta->token)->acceptJson()->timeout(30);
    }

    /** Texto en partes de hasta 1000 caracteres (el máximo de Instagram), cortando por párrafos o espacios. */
    public static function partir(string $texto): array
    {
        $partes = [];
        while (mb_strlen($texto) > self::MAX_TEXTO) {
            $trozo = mb_substr($texto, 0, self::MAX_TEXTO);
            $corte = max((int) mb_strrpos($trozo, "\n"), (int) mb_strrpos($trozo, ' '));
            $corte = $corte > self::MAX_TEXTO / 2 ? $corte : self::MAX_TEXTO;
            $partes[] = rtrim(mb_substr($texto, 0, $corte));
            $texto = ltrim(mb_substr($texto, $corte));
        }

        return [...$partes, $texto];
    }

    /** Mensaje de error de Meta en palabras de la empresa. */
    private function error(Response $r): string
    {
        $e = $r->json('error') ?? [];
        $sub = (int) ($e['error_subcode'] ?? 0);
        if ($sub === 2534022 || (int) ($e['code'] ?? 0) === 10 && str_contains((string) ($e['message'] ?? ''), 'window')) {
            return 'Pasaron más de 24 horas desde el último mensaje del cliente: Instagram no permite escribirle hasta que vuelva a escribir.';
        }
        if ((int) ($e['code'] ?? 0) === 190) {
            return 'El permiso de Instagram venció. Vuelve a conectar la cuenta en Integraciones.';
        }

        return (string) ($e['message'] ?? $e['error_message'] ?? $r->json('error_message') ?? "Instagram respondió {$r->status()}.");
    }
}
