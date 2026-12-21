<?php

namespace Tests\Feature;

use App\Models\CuentaInstagram;
use App\Models\Dispositivos;
use App\Models\InstagramMensaje;
use App\Models\User;
use App\Services\Instagram;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as PeticionHttp;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Instagram con "Unified login" de Meta (config_id, graph.facebook.com). */
class InstagramUnificadoTest extends TestCase
{
    use RefreshDatabase;

    private User $empresa;

    private array $cuentas = [['id' => '178410001', 'username' => 'ttgym'], ['id' => '178410002', 'username' => 'ttshop']];

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'services.instagram.client_id' => 'app-meta',
            'services.instagram.client_secret' => 'secreto-meta',
            'services.instagram.config_id' => 'config-1',
        ]);
        Http::preventStrayRequests();
        Http::fake([
            'graph.facebook.com/*/oauth/access_token*' => Http::response(['access_token' => 'token-negocio', 'token_type' => 'bearer']),
            'graph.facebook.com/*/me/assigned_instagram_accounts*' => fn () => Http::response(['data' => $this->cuentas]),
            'graph.facebook.com/*/subscribed_apps*' => Http::response(['success' => true]),
            'graph.facebook.com/*/messages' => Http::response(['recipient_id' => '99', 'message_id' => 'mid.1']),
            'graph.facebook.com/*/99?*' => Http::response(['name' => 'Carla Ruiz', 'username' => 'carla.r']),
            'graph.facebook.com/*' => Http::response(['profile_picture_url' => 'https://cdn/foto.jpg']),
        ]);
        $this->empresa = User::factory()->create();
    }

    private function conectar(?User $usuario = null): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($usuario ?? $this->empresa)->withSession(['instagram_oauth_state' => 'estado'])
            ->get('/integraciones/instagram/callback?code=codigo&state=estado');
    }

    private function webhook(array $entrada): void
    {
        $cuerpo = json_encode(['object' => 'instagram', 'entry' => [$entrada]]);
        $this->call('POST', '/api/webhooks/instagram', [], [], [], [
            'CONTENT_TYPE' => 'application/json', 'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $cuerpo, 'secreto-meta'),
        ], $cuerpo)->assertOk();
    }

    public function test_abre_el_dialogo_de_facebook_con_la_configuracion(): void
    {
        $url = app(Instagram::class)->urlAutorizacion('estado');
        parse_str(parse_url($url, PHP_URL_QUERY), $q);

        $this->assertStringStartsWith('https://www.facebook.com/dialog/oauth?', $url);
        $this->assertSame(['app-meta', 'config-1', 'code', 'estado'], [$q['client_id'], $q['config_id'], $q['response_type'], $q['state']]);
        $this->assertSame(Instagram::redirectUri(), $q['redirect_uri']);
        $this->assertArrayNotHasKey('scope', $q);
    }

    public function test_conecta_todas_las_cuentas_compartidas_con_un_token_que_no_vence(): void
    {
        $this->conectar()->assertSessionHasNoErrors()->assertSessionHas('message', fn ($m) => str_contains($m, '@ttgym y @ttshop'));

        $this->assertSame(2, Dispositivos::where('canal', 'instagram')->count());
        $c = CuentaInstagram::where('ig_id', '178410001')->sole();
        $this->assertTrue($c->unificado);
        $this->assertSame('token-negocio', $c->token);
        $this->assertNull($c->token_expira_en);
        Http::assertSent(fn (PeticionHttp $r) => str_contains($r->url(), '/178410001/subscribed_apps'));

        // Volver a conectar no duplica; el token sin vencimiento no se renueva; otra empresa no puede tomarlas.
        $this->conectar();
        $this->assertSame(2, CuentaInstagram::count());
        $this->assertSame(['renovados' => 0, 'vencidos' => 0], app(Instagram::class)->renovarTokens());
        $this->conectar(User::factory()->create())->assertSessionHasErrors('error');
        $this->assertSame(2, CuentaInstagram::count());
    }

    public function test_recibe_en_los_dos_formatos_y_responde_por_graph_facebook(): void
    {
        $this->conectar();
        $evento = fn (string $mid, $hora) => ['sender' => ['id' => '99'], 'recipient' => ['id' => '178410001'], 'timestamp' => $hora, 'message' => ['mid' => $mid, 'text' => 'Hola']];
        $this->webhook(['id' => '178410001', 'messaging' => [$evento('mid.a', now()->getTimestampMs())]]);
        $this->webhook(['id' => '178410001', 'changes' => [['field' => 'messages', 'value' => $evento('mid.b', (string) now()->timestamp)]]]);

        $this->assertSame(2, InstagramMensaje::count());
        $this->assertTrue(InstagramMensaje::get()->every(fn ($m) => $m->enviado_en->diffInMinutes(now()) < 2));

        $instancia = CuentaInstagram::where('ig_id', '178410001')->sole()->dispositivo->instancia;
        $this->actingAs($this->empresa)->postJson("/chat/{$instancia}/enviar", ['jid' => '99@instagram', 'tipo' => 'texto', 'texto' => 'Buenas'])->assertOk();
        Http::assertSent(fn (PeticionHttp $r) => str_starts_with($r->url(), 'https://graph.facebook.com/') && str_ends_with($r->url(), '/178410001/messages')
            && $r->hasHeader('Authorization', 'Bearer token-negocio') && $r['message']['text'] === 'Buenas');
        Http::assertNotSent(fn (PeticionHttp $r) => str_contains($r->url(), 'graph.instagram.com'));
    }

    public function test_explica_los_errores_de_meta(): void
    {
        $this->cuentas = [];
        $this->conectar()->assertSessionHasErrors('error');
        $this->assertSame(0, Dispositivos::count());

        $this->actingAs($this->empresa)->get('/integraciones/instagram/callback?error_code=1349048&error_message=URL+no+permitida')
            ->assertSessionHasErrors(['error' => 'Meta no permitió conectar: URL no permitida']);
    }
}
