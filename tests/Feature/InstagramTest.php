<?php

namespace Tests\Feature;

use App\Models\Agente;
use App\Models\AgenteCuenta;
use App\Models\ChatLectura;
use App\Models\Contacto;
use App\Models\CuentaInstagram;
use App\Models\Dispositivos;
use App\Models\InstagramMensaje;
use App\Models\User;
use App\Services\Instagram;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as PeticionHttp;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Tests\TestCase;

/** Instagram: conexión por OAuth, webhook de Meta, chat (lista, mensajes, envío) y agente de IA. */
class InstagramTest extends TestCase
{
    use RefreshDatabase;

    private const IG_ID = '17841400000000001';

    private const CLIENTE = '9988776655';

    private User $empresa;

    private bool $fueraDeVentana = false;

    private int $enviados = 0;

    protected function setUp(): void
    {
        parent::setUp();
        Sleep::fake();
        config([
            'services.instagram.client_id' => 'app-id',
            'services.instagram.client_secret' => 'secreto-app',
            'services.instagram.config_id' => null, // inicio de sesión de Instagram (apps antiguas)
            'services.instagram.verify_token' => 'verificar-123',
            'services.gemini.key' => 'clave-prueba',
        ]);
        Http::fake([
            'api.instagram.com/oauth/access_token' => Http::response(['access_token' => 'corto', 'user_id' => 1, 'permissions' => []]),
            'graph.instagram.com/access_token*' => Http::response(['access_token' => 'largo', 'token_type' => 'bearer', 'expires_in' => 5184000]),
            'graph.instagram.com/*/me/subscribed_apps*' => Http::response(['success' => true]),
            'graph.instagram.com/*/me/messages' => function (PeticionHttp $r) {
                if (isset($r['sender_action'])) {
                    return Http::response(['recipient_id' => self::CLIENTE]);
                }
                if ($this->fueraDeVentana) {
                    return Http::response(['error' => ['message' => 'outside of allowed window', 'code' => 10, 'error_subcode' => 2534022]], 400);
                }

                return Http::response(['recipient_id' => self::CLIENTE, 'message_id' => 'mid.enviado.'.(++$this->enviados)]);
            },
            'graph.instagram.com/*/me?*' => Http::response(['user_id' => self::IG_ID, 'username' => 'ttgym', 'name' => 'TT Gym', 'profile_picture_url' => 'https://cdn/ttgym.jpg']),
            'graph.instagram.com/*/'.self::CLIENTE.'*' => Http::response(['name' => 'Carla Ruiz', 'username' => 'carla.r', 'profile_pic' => 'https://cdn/carla.jpg']),
            'generativelanguage.googleapis.com/*' => Http::response(['candidates' => [['content' => ['parts' => [['text' => json_encode(['mensajes' => ['¡Hola Carla! El plan mensual cuesta S/ 120.'], 'derivar' => false])]]]]]]),
        ]);

        $this->empresa = User::factory()->create();
    }

    private function conectar(?User $usuario = null): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($usuario ?? $this->empresa)
            ->withSession(['instagram_oauth_state' => 'estado'])
            ->get('/integraciones/instagram/callback?code=codigo%23_&state=estado');
    }

    private function webhook(array $messaging, ?string $firma = null): \Illuminate\Testing\TestResponse
    {
        $cuerpo = json_encode(['object' => 'instagram', 'entry' => [['id' => self::IG_ID, 'time' => time(), 'messaging' => $messaging]]]);

        return $this->call('POST', '/api/webhooks/instagram', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_HUB_SIGNATURE_256' => $firma ?? 'sha256='.hash_hmac('sha256', $cuerpo, 'secreto-app'),
        ], $cuerpo);
    }

    private function mensajeCliente(string $texto, string $mid = 'mid.cliente.1'): array
    {
        return ['sender' => ['id' => self::CLIENTE], 'recipient' => ['id' => self::IG_ID], 'timestamp' => now()->getTimestampMs(), 'message' => ['mid' => $mid, 'text' => $texto]];
    }

    private function envios(): array
    {
        return Http::recorded(fn (PeticionHttp $r) => str_ends_with($r->url(), '/me/messages') && isset($r['message']))
            ->map(fn ($p) => [$p[0]['recipient']['id'], $p[0]['message']['text'] ?? 'adjunto'])->values()->all();
    }

    public function test_conecta_la_cuenta_como_un_dispositivo_de_instagram(): void
    {
        $this->conectar()->assertRedirect(route('integraciones'))->assertSessionHasNoErrors();

        $d = Dispositivos::sole();
        $this->assertSame('instagram', $d->canal);
        $this->assertStringStartsWith('ig_', $d->instancia);
        $this->assertSame('@ttgym', $d->nombre_perfil);
        $this->assertSame('open', $d->estado_conexion);
        $this->assertSame('largo', $d->instagram->token);
        $this->assertSame(self::IG_ID, $d->instagram->ig_id);
        Http::assertSent(fn (PeticionHttp $r) => str_contains($r->url(), 'oauth/access_token') && $r['code'] === 'codigo');
        Http::assertSent(fn (PeticionHttp $r) => str_contains($r->url(), 'subscribed_apps') && str_contains($r->url(), 'messages'));

        // Volver a conectar no duplica; otra empresa no puede tomar la misma cuenta.
        $this->conectar();
        $this->assertSame(1, Dispositivos::count());
        $this->conectar(User::factory()->create())->assertSessionHasErrors('error');
        $this->assertSame(1, Dispositivos::count());

        // El token no llega al frontend.
        $this->actingAs($this->empresa)->get('/integraciones')->assertOk()
            ->assertInertia(fn ($p) => $p->where('instagram.cuentas.0.usuario', 'ttgym')->missing('instagram.cuentas.0.token'));
    }

    public function test_webhook_verificacion_y_firma(): void
    {
        $this->get('/api/webhooks/instagram?hub.mode=subscribe&hub.verify_token=verificar-123&hub.challenge=777')->assertOk()->assertSee('777');
        $this->get('/api/webhooks/instagram?hub.mode=subscribe&hub.verify_token=otro&hub.challenge=777')->assertForbidden();

        $this->conectar();
        $this->webhook([$this->mensajeCliente('Hola')], 'sha256=falsa')->assertForbidden();
        $this->assertSame(0, InstagramMensaje::count());
    }

    public function test_mensaje_entrante_llega_al_chat_y_se_responde(): void
    {
        $this->conectar();
        $instancia = Dispositivos::sole()->instancia;
        $jid = self::CLIENTE.Instagram::SUFIJO;

        $this->webhook([$this->mensajeCliente('Hola, ¿precios?')])->assertOk();
        // Meta puede repetir el evento: no se duplica.
        $this->webhook([$this->mensajeCliente('Hola, ¿precios?')])->assertOk();

        $this->assertSame(1, InstagramMensaje::count());
        $this->assertSame('Carla Ruiz', Contacto::where('jid', $jid)->value('nombre'));
        $this->assertSame(1, ChatLectura::mapa($instancia)[$jid] ?? 0);

        $this->actingAs($this->empresa)->get('/chat')->assertOk()
            ->assertInertia(fn ($p) => $p->where('instancia', $instancia)->where('dispositivos.0.canal', 'instagram'));

        $this->actingAs($this->empresa)->getJson("/chat/{$instancia}/chats")->assertOk()
            ->assertJsonPath('chats.0.jid', $jid)
            ->assertJsonPath('chats.0.nombre', 'Carla Ruiz')
            ->assertJsonPath('chats.0.ultimo', 'Hola, ¿precios?')
            ->assertJsonPath('chats.0.noLeidos', 1);
        $this->actingAs($this->empresa)->getJson("/chat/{$instancia}/mensajes?jid=".urlencode($jid))->assertOk()
            ->assertJsonPath('mensajes.0.texto', 'Hola, ¿precios?')
            ->assertJsonPath('mensajes.0.deMi', false);

        // Responder desde el chat.
        $this->actingAs($this->empresa)->postJson("/chat/{$instancia}/enviar", ['jid' => $jid, 'tipo' => 'texto', 'texto' => 'El mensual cuesta S/ 120'])
            ->assertOk()->assertJsonPath('mensaje.texto', 'El mensual cuesta S/ 120')->assertJsonPath('mensaje.deMi', true);
        $this->assertSame([[self::CLIENTE, 'El mensual cuesta S/ 120']], $this->envios());

        // El eco de nuestro envío no se guarda dos veces y deja el chat como respondido.
        $this->webhook([['sender' => ['id' => self::IG_ID], 'recipient' => ['id' => self::CLIENTE], 'timestamp' => now()->getTimestampMs(),
            'message' => ['mid' => 'mid.enviado.1', 'text' => 'El mensual cuesta S/ 120', 'is_echo' => true]]])->assertOk();
        $this->assertSame(2, InstagramMensaje::count());
        $this->assertSame(0, ChatLectura::mapa($instancia)[$jid] ?? 0);

        // Lo que Instagram no permite.
        $this->actingAs($this->empresa)->postJson("/chat/{$instancia}/enviar", ['jid' => $jid, 'tipo' => 'ubicacion', 'lat' => 1, 'lng' => 1])->assertStatus(502);

        // Fuera de la ventana de 24 h: mensaje claro.
        $this->fueraDeVentana = true;
        $this->actingAs($this->empresa)->postJson("/chat/{$instancia}/enviar", ['jid' => $jid, 'tipo' => 'texto', 'texto' => 'Hola de nuevo'])
            ->assertStatus(502)->assertJsonFragment(['message' => 'No se pudo enviar: Pasaron más de 24 horas desde el último mensaje del cliente: Instagram no permite escribirle hasta que vuelva a escribir.']);
    }

    public function test_adjuntos_entrantes_y_texto_largo_partido(): void
    {
        $this->conectar();
        $this->webhook([['sender' => ['id' => self::CLIENTE], 'recipient' => ['id' => self::IG_ID], 'timestamp' => now()->getTimestampMs(),
            'message' => ['mid' => 'mid.foto', 'attachments' => [['type' => 'image', 'payload' => ['url' => 'https://cdn/foto.jpg']]]]]])->assertOk();

        $m = InstagramMensaje::sole();
        $this->assertSame('imagen', $m->tipo);
        $this->assertSame('imageMessage', $m->registro()['messageType']);

        $partes = Instagram::partir(str_repeat('Hola mundo. ', 150));
        $this->assertCount(2, $partes);
        $this->assertTrue(collect($partes)->every(fn ($p) => mb_strlen($p) <= 1000));
    }

    public function test_el_agente_de_ia_responde_por_instagram(): void
    {
        $this->conectar();
        $instancia = Dispositivos::sole()->instancia;
        $plantilla = Agente::create(['nombre' => 'Bot gym', 'instrucciones' => 'Atiendes un gimnasio.', 'campos' => [], 'activo' => true]);
        AgenteCuenta::create([
            'id_agente' => $plantilla->id, 'id_cuenta' => $this->empresa->id, 'nombre' => 'Sofía', 'instancias' => [$instancia],
            'activo' => true, 'habilitado' => true, 'espera_segundos' => 10,
        ]);

        $this->webhook([$this->mensajeCliente('¿Cuánto cuesta el plan mensual?')])->assertOk();

        $this->assertSame([[self::CLIENTE, '¡Hola Carla! El plan mensual cuesta S/ 120.']], $this->envios());
        // "Escribiendo…" antes de enviar.
        Http::assertSent(fn (PeticionHttp $r) => ($r['sender_action'] ?? null) === 'typing_on');
        $this->assertTrue(InstagramMensaje::where('de_mi', true)->where('texto', '¡Hola Carla! El plan mensual cuesta S/ 120.')->exists());
    }

    public function test_un_dm_nuevo_entra_a_la_cola_del_crm(): void
    {
        $this->conectar();
        $instancia = Dispositivos::sole()->instancia;
        \App\Models\CrmAjuste::create(['id_cuenta' => $this->empresa->id, 'cola_activa' => true]);

        $this->webhook([$this->mensajeCliente('Hola, quiero info de los planes')])->assertOk();

        $caso = \App\Models\Caso::with('contacto')->sole();
        $this->assertSame($instancia, $caso->instancia);
        $this->assertSame(self::CLIENTE.Instagram::SUFIJO, $caso->contacto->jid);
        // Con la cola activa, el chat sale en la lista porque tiene caso.
        $this->actingAs($this->empresa)->getJson("/chat/{$instancia}/chats")->assertOk()->assertJsonPath('chats.0.jid', self::CLIENTE.Instagram::SUFIJO);
    }

    public function test_desconectar_quita_la_cuenta_y_sus_mensajes(): void
    {
        $this->conectar();
        $d = Dispositivos::sole();
        $this->webhook([$this->mensajeCliente('Hola')]);

        // Otra empresa no puede.
        $this->actingAs(User::factory()->create())->delete("/integraciones/instagram/{$d->instancia}")->assertNotFound();

        $this->actingAs($this->empresa)->delete("/integraciones/instagram/{$d->instancia}")->assertRedirect();
        $this->assertSame(0, Dispositivos::count());
        $this->assertSame(0, CuentaInstagram::count());
        $this->assertSame(0, InstagramMensaje::count());
    }
}
