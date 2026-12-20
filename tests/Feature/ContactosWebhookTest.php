<?php

namespace Tests\Feature;

use App\Models\ChatAsignacion;
use App\Models\Contacto;
use App\Models\Dispositivos;
use App\Models\User;
use App\Support\ChatEventos;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ContactosWebhookTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Dispositivos $dispositivo;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.whatsapp.webhook_secret' => 'secreto', 'services.whatsapp.url' => 'http://api.test']);
        $this->admin = User::factory()->create();
        $this->dispositivo = Dispositivos::create(['instancia' => 'inst1', 'id_usuario' => $this->admin->id, 'estado' => 'A']);
    }

    private function webhook(array $key, string $texto = 'hola', ?string $pushName = 'Ana')
    {
        return $this->postJson('/api/webhooks/whatsapp', [
            'event' => 'messages.upsert',
            'instance' => 'inst1',
            'data' => [
                'key' => $key + ['id' => 'MSG'.random_int(1, 99999), 'fromMe' => false],
                'pushName' => $pushName,
                'message' => ['conversation' => $texto],
                'messageType' => 'conversation',
                'messageTimestamp' => time(),
            ],
        ], ['X-Webhook-Secret' => 'secreto']);
    }

    public function test_devuelve_el_jid_lid_que_la_api_reemplazo_por_el_numero(): void
    {
        // La API guardó el mensaje con el @lid; el webhook llega con el número.
        Http::fake(['api.test/chat/findMessages/*' => Http::response(['messages' => ['total' => 1, 'pages' => 1, 'records' => [
            ['key' => ['id' => 'MSG1', 'remoteJid' => '111222333@lid', 'remoteJidAlt' => '51999888777@s.whatsapp.net']],
        ]]])]);

        $this->webhook(['id' => 'MSG1', 'remoteJid' => '51999888777@s.whatsapp.net', 'remoteJidAlt' => '51999888777@s.whatsapp.net', 'addressingMode' => 'lid'])->assertOk();

        $contacto = Contacto::firstOrFail();
        $this->assertSame('111222333@lid', $contacto->jid);
        $this->assertSame('51999888777', $contacto->telefono);
        $this->assertSame('Ana', $contacto->nombre);
        $this->assertSame('111222333@lid', ChatEventos::desde('inst1', 0)['eventos'][0]['mensaje']['jid'] ?? null);

        // El segundo mensaje ya no consulta la API: el contacto guarda el par número ↔ @lid.
        $this->webhook(['remoteJid' => '51999888777@s.whatsapp.net', 'addressingMode' => 'lid'])->assertOk();
        Http::assertSentCount(1);
        $this->assertSame(1, Contacto::count());
    }

    public function test_reabre_el_chat_resuelto_aunque_el_webhook_traiga_el_numero(): void
    {
        Contacto::create(['id_cuenta' => $this->admin->id, 'jid' => '111222333@lid', 'telefono' => '51999888777']);
        $asignacion = ChatAsignacion::create(['id_cuenta' => $this->admin->id, 'instancia' => 'inst1', 'jid' => '111222333@lid', 'estado' => 'resuelto']);

        Http::fake();
        $this->webhook(['remoteJid' => '51999888777@s.whatsapp.net', 'addressingMode' => 'lid'])->assertOk();

        $this->assertSame('abierto', $asignacion->fresh()->estado);
        Http::assertNothingSent();
    }

    public function test_numeros_normales_y_grupos(): void
    {
        Http::fake();
        $this->webhook(['remoteJid' => '51911111111@s.whatsapp.net', 'addressingMode' => 'pn'])->assertOk();
        $this->webhook(['remoteJid' => '12345@g.us', 'participant' => '51922@s.whatsapp.net'])->assertOk();
        $this->webhook(['remoteJid' => '51911111111@s.whatsapp.net', 'fromMe' => true], 'respuesta', 'Mi negocio')->assertOk();

        $this->assertSame(1, Contacto::count());
        $c = Contacto::first();
        $this->assertSame('51911111111@s.whatsapp.net', $c->jid);
        $this->assertSame('51911111111', $c->telefono);
        $this->assertSame('Ana', $c->nombre); // el pushName de un mensaje propio no pisa el nombre
    }
}
