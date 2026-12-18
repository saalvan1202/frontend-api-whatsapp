<?php

namespace App\Services;

use App\Models\CuentaWaba;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Cliente de la Graph API de Meta para una cuenta de WhatsApp Business (WABA):
 * datos de la cuenta, números vinculados, perfil de cada número y plantillas.
 * El token nunca sale al frontend.
 */
class MetaWaba
{
    private const BASE = 'https://graph.facebook.com';

    public function __construct(private CuentaWaba $cuenta)
    {
    }

    public static function para(CuentaWaba $cuenta): self
    {
        return new self($cuenta);
    }

    /** Datos de la WABA (sirve también para probar las credenciales). */
    public function cuenta(): array
    {
        return $this->get($this->cuenta->waba_id, [
            'fields' => 'id,name,currency,timezone_id,message_template_namespace,account_review_status',
        ]);
    }

    /** Números vinculados a la WABA. */
    public function numeros(): array
    {
        return $this->get("{$this->cuenta->waba_id}/phone_numbers", [
            'fields' => 'id,display_phone_number,verified_name,quality_rating,code_verification_status,platform_type,throughput,name_status,status,messaging_limit_tier',
            'limit' => 100,
        ])['data'] ?? [];
    }

    /** Perfil de empresa de un número. */
    public function perfil(string $numeroId): array
    {
        return $this->get("{$numeroId}/whatsapp_business_profile", [
            'fields' => 'about,address,description,email,profile_picture_url,websites,vertical',
        ])['data'][0] ?? [];
    }

    /** Todas las plantillas (sigue la paginación hasta 1000). */
    public function plantillas(): array
    {
        $todas = [];
        $params = [
            'fields' => 'id,name,status,category,language,components,quality_score,rejected_reason',
            'limit' => 200,
        ];
        $despues = null;

        do {
            $res = $this->get("{$this->cuenta->waba_id}/message_templates", $params + ($despues ? ['after' => $despues] : []));
            $todas = array_merge($todas, $res['data'] ?? []);
            $despues = isset($res['paging']['next']) ? ($res['paging']['cursors']['after'] ?? null) : null;
        } while ($despues && count($todas) < 1000);

        return $todas;
    }

    /** Crea una plantilla; Meta la deja en revisión (PENDING) o la aprueba al momento. */
    public function crearPlantilla(array $plantilla): array
    {
        return $this->respuesta($this->http()->post($this->url("{$this->cuenta->waba_id}/message_templates"), $plantilla));
    }

    /** Elimina una plantilla (todas sus traducciones, o solo una si se da su id). */
    public function eliminarPlantilla(string $nombre, ?string $id = null): array
    {
        $query = array_filter(['name' => $nombre, 'hsm_id' => $id]);

        return $this->respuesta($this->http()->delete($this->url("{$this->cuenta->waba_id}/message_templates").'?'.http_build_query($query)));
    }

    // ───────────────────────── Internos ─────────────────────────

    private function get(string $ruta, array $query = []): array
    {
        return $this->respuesta($this->http()->get($this->url($ruta), $query));
    }

    private function http(): PendingRequest
    {
        return Http::withToken($this->cuenta->token)->acceptJson()->timeout(20);
    }

    private function url(string $ruta): string
    {
        return self::BASE.'/'.($this->cuenta->version ?: 'v23.0').'/'.ltrim($ruta, '/');
    }

    private function respuesta(Response $res): array
    {
        if ($res->successful()) {
            return $res->json() ?? [];
        }

        $error = $res->json('error') ?? [];
        $mensaje = $error['error_user_msg'] ?? $error['message'] ?? "Meta respondió HTTP {$res->status()}";
        if (($error['code'] ?? null) === 190) {
            $mensaje = 'El token de Meta no es válido o venció. Actualízalo en las credenciales.';
        }

        throw new RuntimeException($mensaje);
    }
}
