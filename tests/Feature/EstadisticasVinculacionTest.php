<?php

namespace Tests\Feature;

use App\Models\Dispositivos;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Las estadísticas cuentan desde que se vinculó el número, no el historial que WhatsApp sincroniza. */
class EstadisticasVinculacionTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Dispositivos $dispositivo;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.whatsapp.url' => 'http://api.test', 'services.whatsapp.webhook_secret' => 'secreto']);
        Cache::flush();
        $vinculado = now()->subHour();
        Http::fake([
            'api.test/instance/fetchInstances' => Http::response([['name' => 'inst1', 'connectionStatus' => 'open', '_count' => ['Message' => 9000, 'Contact' => 800, 'Chat' => 550]]]),
            // Dos chats con mensajes antes de vincular (historial) y uno después.
            'api.test/chat/findChats/*' => Http::response([
                ['remoteJid' => 'a@lid', 'lastMessage' => ['messageTimestamp' => $vinculado->getTimestamp() - 86400]],
                ['remoteJid' => 'b@lid', 'lastMessage' => ['messageTimestamp' => $vinculado->getTimestamp() - 60]],
                ['remoteJid' => 'c@lid', 'lastMessage' => ['messageTimestamp' => $vinculado->getTimestamp() + 60]],
            ]),
            '*' => Http::response([]),
        ]);

        $this->admin = User::factory()->create();
        $this->dispositivo = Dispositivos::create(['instancia' => 'inst1', 'id_usuario' => $this->admin->id, 'estado' => 'A', 'numero' => '51900000001', 'vinculado_en' => $vinculado]);
    }

    private function mensaje(string $id, int $hora, bool $deMi = false): void
    {
        $this->postJson('/api/webhooks/whatsapp', [
            'event' => 'messages.upsert',
            'instance' => 'inst1',
            'data' => [
                'key' => ['id' => $id, 'remoteJid' => '51999000111@s.whatsapp.net', 'fromMe' => $deMi],
                'message' => ['conversation' => 'hola'],
                'messageType' => 'conversation',
                'messageTimestamp' => $hora,
            ],
        ], ['X-Webhook-Secret' => 'secreto'])->assertOk();
    }

    public function test_el_dashboard_cuenta_desde_la_vinculacion(): void
    {
        $hoy = now('America/Lima')->toDateString();
        DB::table('uso_whatsapp')->insert([
            ['instancia' => 'inst1', 'fecha' => now('America/Lima')->subDays(3)->toDateString(), 'enviados' => 500, 'recibidos' => 700], // antes: no
        ]);
        $this->mensaje('ANTES', now()->subHours(2)->getTimestamp());          // anterior a la vinculación: no cuenta
        $this->mensaje('R1', now()->getTimestamp());
        $this->mensaje('E1', now()->getTimestamp(), deMi: true);
        $this->assertSame(1, (int) DB::table('uso_whatsapp')->where('instancia', 'inst1')->where('fecha', $hoy)->value('recibidos'));

        $this->actingAs($this->admin)->get('/')->assertOk()->assertInertia(fn (Assert $p) => $p
            ->where('stats.enviados', 1)
            ->where('stats.recibidos', 1)
            ->where('stats.mensajes', 2)
            ->where('stats.chats', 1)            // solo el chat con mensajes después de vincular
            ->missing('stats.contactos'));
    }

    public function test_reconectar_o_volver_a_vincular_el_mismo_numero_no_reinicia(): void
    {
        $antes = $this->dispositivo->vinculado_en->getTimestamp();
        $conexion = fn (string $numero) => $this->postJson('/api/webhooks/whatsapp', [
            'event' => 'connection.update', 'instance' => 'inst1', 'data' => ['state' => 'open', 'wuid' => "{$numero}@s.whatsapp.net"],
        ], ['X-Webhook-Secret' => 'secreto'])->assertOk();

        $conexion('51900000001');
        $this->assertSame($antes, $this->dispositivo->fresh()->vinculado_en->getTimestamp());

        // Otro número: empieza de cero.
        $conexion('51900000002');
        $this->assertGreaterThan($antes, $this->dispositivo->fresh()->vinculado_en->getTimestamp());
    }
}
