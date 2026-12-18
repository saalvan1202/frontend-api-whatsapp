<?php

namespace Tests\Feature;

use App\Models\ChatLectura;
use App\Models\Dispositivos;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Mensajes sin ver contados por Hilead: suben al recibir, bajan a 0 al responder o al abrir el chat. */
class ChatSinVerTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private const JID = '51999000111@s.whatsapp.net';

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.whatsapp.url' => 'http://api.test', 'services.whatsapp.webhook_secret' => 'secreto']);
        Cache::flush();
        // La API dice 1691 sin leer: ya no se usa.
        Http::fake([
            'api.test/chat/findChats/*' => Http::response([['remoteJid' => self::JID, 'unreadCount' => 1691, 'lastMessage' => ['key' => ['fromMe' => false], 'messageTimestamp' => time()]]]),
            '*' => Http::response([]),
        ]);
        $this->admin = User::factory()->create();
        Dispositivos::create(['instancia' => 'inst1', 'id_usuario' => $this->admin->id, 'estado' => 'A']);
    }

    private function mensaje(string $id, bool $deMi = false, ?int $hora = null): void
    {
        $this->postJson('/api/webhooks/whatsapp', [
            'event' => 'messages.upsert',
            'instance' => 'inst1',
            'data' => [
                'key' => ['id' => $id, 'remoteJid' => self::JID, 'fromMe' => $deMi],
                'pushName' => 'Carla',
                'message' => ['conversation' => 'hola'],
                'messageType' => 'conversation',
                'messageTimestamp' => $hora ?? time(),
            ],
        ], ['X-Webhook-Secret' => 'secreto'])->assertOk();
    }

    private function sinVer(): int
    {
        return (int) ChatLectura::where('instancia', 'inst1')->where('jid', self::JID)->value('no_leidos');
    }

    public function test_cuenta_responde_y_abre(): void
    {
        $this->mensaje('A1');
        $this->mensaje('A2');
        $this->mensaje('A2');                              // repetido por el webhook: no cuenta
        $this->mensaje('VIEJO', hora: time() - 86400);    // sincronización de historial: no cuenta
        $this->assertSame(2, $this->sinVer());

        $chat = collect($this->actingAs($this->admin)->getJson('/chat/inst1/chats')->json('chats'))->firstWhere('jid', self::JID);
        $this->assertSame(2, $chat['noLeidos']);           // no el 1691 de la API

        // Respondemos (desde el celular o Hilead): queda en 0.
        $this->mensaje('B1', deMi: true);
        $this->assertSame(0, $this->sinVer());

        // Escribe de nuevo y alguien abre el chat en Hilead: queda en 0.
        $this->mensaje('A3');
        $this->assertSame(1, $this->sinVer());
        $this->postJson('/chat/inst1/leer', ['jid' => self::JID, 'ids' => ['A3']])->assertOk();
        $this->assertSame(0, $this->sinVer());
    }
}
