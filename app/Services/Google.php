<?php

namespace App\Services;

use App\Models\Integracion;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Integración con Google (OAuth 2.0 + Calendar API). Las reuniones son eventos del calendario principal
 * de la cuenta conectada con un enlace de Google Meet (conferenceData). Credenciales solo en backend.
 */
class Google
{
    private const AUTH_URL = 'https://accounts.google.com/o/oauth2/v2/auth';

    private const TOKEN_URL = 'https://oauth2.googleapis.com/token';

    private const REVOKE_URL = 'https://oauth2.googleapis.com/revoke';

    private const USERINFO_URL = 'https://openidconnect.googleapis.com/v1/userinfo';

    private const CALENDAR_URL = 'https://www.googleapis.com/calendar/v3';

    // Solo lo necesario: saber qué cuenta se conectó y crear eventos (con Meet) en su calendario.
    public const SCOPES = ['openid', 'email', 'https://www.googleapis.com/auth/calendar.events'];

    public static function configurado(): bool
    {
        return filled(config('services.google.client_id')) && filled(config('services.google.client_secret'));
    }

    public static function redirectUri(): string
    {
        return config('services.google.redirect') ?: route('integraciones.google.callback');
    }

    /** URL de la pantalla de consentimiento de Google. `prompt=consent` asegura recibir el refresh_token. */
    public function urlAutorizacion(string $state): string
    {
        return self::AUTH_URL.'?'.http_build_query([
            'client_id' => config('services.google.client_id'),
            'redirect_uri' => self::redirectUri(),
            'response_type' => 'code',
            'scope' => implode(' ', self::SCOPES),
            'access_type' => 'offline',
            'prompt' => 'consent',
            'include_granted_scopes' => 'true',
            'state' => $state,
        ]);
    }

    /** Cambia el código por tokens y guarda la conexión de la cuenta. */
    public function conectar(int $cuentaId, int $usuarioId, string $codigo): Integracion
    {
        $tokens = Http::asForm()->timeout(20)->post(self::TOKEN_URL, [
            'code' => $codigo,
            'client_id' => config('services.google.client_id'),
            'client_secret' => config('services.google.client_secret'),
            'redirect_uri' => self::redirectUri(),
            'grant_type' => 'authorization_code',
        ]);

        if ($tokens->failed() || ! $tokens->json('access_token')) {
            throw new RuntimeException('Google no aceptó la autorización: '.($tokens->json('error_description') ?? $tokens->json('error') ?? $tokens->status()));
        }

        if (! str_contains((string) $tokens->json('scope'), 'calendar.events')) {
            throw new RuntimeException('Falta el permiso para crear eventos en Google Calendar. Vuelve a conectar y marca la casilla del calendario.');
        }

        $email = Http::withToken($tokens->json('access_token'))->timeout(15)->get(self::USERINFO_URL)->json('email');

        $existente = Integracion::google($cuentaId);

        return Integracion::updateOrCreate(
            ['id_cuenta' => $cuentaId, 'proveedor' => 'google'],
            [
                'email' => $email,
                'access_token' => $tokens->json('access_token'),
                // Google solo manda el refresh_token la primera vez; si no viene, se conserva el anterior.
                'refresh_token' => $tokens->json('refresh_token') ?? $existente?->refresh_token,
                'expira_en' => now()->addSeconds((int) $tokens->json('expires_in', 3600) - 60),
                'conectado_por' => $usuarioId,
            ],
        );
    }

    /** Revoca el acceso en Google (si se puede) y borra la conexión. */
    public function desconectar(Integracion $integracion): void
    {
        $token = $integracion->refresh_token ?: $integracion->access_token;
        if ($token) {
            try {
                Http::asForm()->timeout(10)->post(self::REVOKE_URL, ['token' => $token]);
            } catch (\Throwable $e) {
                report($e);
            }
        }

        $integracion->delete();
    }

    /**
     * Crea un evento con enlace de Google Meet en el calendario principal.
     *
     * @return array{id: string, enlace: ?string, enlaceCalendario: ?string}
     */
    public function crearReunion(Integracion $integracion, string $titulo, CarbonInterface $inicio, CarbonInterface $fin, ?string $descripcion = null, array $invitados = [], string $zona = 'America/Lima'): array
    {
        $respuesta = Http::withToken($this->token($integracion))
            ->timeout(20)
            ->post(self::CALENDAR_URL.'/calendars/primary/events?'.http_build_query([
                'conferenceDataVersion' => 1,
                'sendUpdates' => $invitados ? 'all' : 'none',
            ]), array_filter([
                'summary' => $titulo,
                'description' => $descripcion,
                'start' => ['dateTime' => $inicio->toRfc3339String(), 'timeZone' => $zona],
                'end' => ['dateTime' => $fin->toRfc3339String(), 'timeZone' => $zona],
                'attendees' => array_map(fn ($e) => ['email' => $e], $invitados) ?: null,
                'conferenceData' => ['createRequest' => [
                    'requestId' => (string) Str::uuid(),
                    'conferenceSolutionKey' => ['type' => 'hangoutsMeet'],
                ]],
            ], fn ($v) => $v !== null));

        if ($respuesta->status() === 401) {
            throw new RuntimeException('Google rechazó el acceso. Vuelve a conectar la cuenta en Integraciones.');
        }
        if ($respuesta->failed()) {
            throw new RuntimeException('Google Calendar respondió: '.($respuesta->json('error.message') ?? $respuesta->status()));
        }

        $meet = $respuesta->json('hangoutLink')
            ?? collect($respuesta->json('conferenceData.entryPoints', []))->firstWhere('entryPointType', 'video')['uri'] ?? null;

        return [
            'id' => (string) $respuesta->json('id'),
            'enlace' => $meet,
            'enlaceCalendario' => $respuesta->json('htmlLink'),
        ];
    }

    /** Cambia la fecha y hora de un evento ya creado (el enlace de Meet se conserva). Avisa a los invitados, si hay. */
    public function moverReunion(Integracion $integracion, string $eventoId, CarbonInterface $inicio, CarbonInterface $fin, string $zona = 'America/Lima'): void
    {
        $respuesta = Http::withToken($this->token($integracion))
            ->timeout(20)
            ->patch(self::CALENDAR_URL.'/calendars/primary/events/'.rawurlencode($eventoId).'?sendUpdates=all', [
                'start' => ['dateTime' => $inicio->toRfc3339String(), 'timeZone' => $zona],
                'end' => ['dateTime' => $fin->toRfc3339String(), 'timeZone' => $zona],
            ]);

        if ($respuesta->status() === 404 || $respuesta->status() === 410) {
            throw new RuntimeException('El evento ya no existe en Google Calendar (¿lo borraron?). Crea una reunión nueva.');
        }
        if ($respuesta->failed()) {
            throw new RuntimeException('Google Calendar respondió: '.($respuesta->json('error.message') ?? $respuesta->status()));
        }
    }

    /** Access token vigente; lo renueva con el refresh_token si venció. */
    private function token(Integracion $integracion): string
    {
        if ($integracion->access_token && $integracion->expira_en?->isFuture()) {
            return $integracion->access_token;
        }

        if (! $integracion->refresh_token) {
            throw new RuntimeException('La conexión con Google venció. Vuelve a conectarla en Integraciones.');
        }

        $r = Http::asForm()->timeout(20)->post(self::TOKEN_URL, [
            'client_id' => config('services.google.client_id'),
            'client_secret' => config('services.google.client_secret'),
            'refresh_token' => $integracion->refresh_token,
            'grant_type' => 'refresh_token',
        ]);

        if ($r->failed() || ! $r->json('access_token')) {
            throw new RuntimeException('No se pudo renovar el acceso a Google ('.($r->json('error') ?? $r->status()).'). Vuelve a conectar la cuenta en Integraciones.');
        }

        $integracion->update([
            'access_token' => $r->json('access_token'),
            'expira_en' => now()->addSeconds((int) $r->json('expires_in', 3600) - 60),
        ]);

        return $integracion->access_token;
    }
}
