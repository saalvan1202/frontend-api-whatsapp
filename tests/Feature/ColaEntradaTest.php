<?php

namespace Tests\Feature;

use App\Models\Caso;
use App\Models\CrmAjuste;
use App\Models\Dispositivos;
use App\Models\Embudo;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as PeticionHttp;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ColaEntradaTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Embudo $ventas;

    private Embudo $soporte;

    private ?array $respuestaIa = ['embudo_id' => 0, 'confianza' => 0.2, 'motivo' => 'No queda claro.'];

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'services.whatsapp.webhook_secret' => 'secreto',
            'services.whatsapp.url' => 'http://api.test',
            'services.gemini.key' => 'clave-prueba',
        ]);
        Http::fake([
            // respuestaIa null = Gemini saturado (503).
            'generativelanguage.googleapis.com/*' => fn () => $this->respuestaIa === null
                ? Http::response(['error' => ['message' => 'high demand']], 503)
                : Http::response(['candidates' => [['content' => ['parts' => [['text' => json_encode($this->respuestaIa)]]]]]]),
            '*' => Http::response([]),
        ]);

        $this->admin = User::factory()->create();
        Dispositivos::create(['instancia' => 'inst1', 'id_usuario' => $this->admin->id, 'estado' => 'A']);
        $this->actingAs($this->admin)->post('/crm/embudos', ['plantilla' => 'ventas']);
        $this->actingAs($this->admin)->post('/crm/embudos', ['plantilla' => 'soporte']);
        [$this->ventas, $this->soporte] = Embudo::orderBy('id')->get()->all();
        // Sin palabras clave: todo lo decide la IA salvo en la prueba de palabras.
        Embudo::query()->update(['entrada' => null]);
        CrmAjuste::create(['id_cuenta' => $this->admin->id, 'cola_activa' => true, 'ia_activa' => true]);
    }

    private function escribe(string $texto, string $jid = '51999000111@s.whatsapp.net', bool $deMi = false): void
    {
        $this->postJson('/api/webhooks/whatsapp', [
            'event' => 'messages.upsert',
            'instance' => 'inst1',
            'data' => [
                'key' => ['id' => 'M'.random_int(1, 999999), 'remoteJid' => $jid, 'fromMe' => $deMi],
                'pushName' => 'Carla',
                'message' => ['conversation' => $texto],
                'messageType' => 'conversation',
                'messageTimestamp' => time(),
            ],
        ], ['X-Webhook-Secret' => 'secreto'])->assertOk();
    }

    private function llamadasIa(): int
    {
        return count(Http::recorded(fn (PeticionHttp $r) => str_contains($r->url(), 'generativelanguage')));
    }

    public function test_hola_entra_a_la_cola_y_el_siguiente_mensaje_lo_clasifica_la_ia(): void
    {
        $this->escribe('Hola!!');
        $caso = Caso::sole();
        $this->assertSame('cola', $caso->estado);
        $this->assertSame('COLA-0001', $caso->codigo());
        $this->assertSame('sin_identificar', $caso->clasificacion['estado']);
        $this->assertSame(0, $this->llamadasIa()); // un saludo no gasta IA

        $this->respuestaIa = ['embudo_id' => $this->ventas->id, 'confianza' => 0.92, 'motivo' => 'Pide información de un plan.', 'asunto' => 'Información del plan premium', 'resumen' => 'El cliente quiere saber qué incluye el plan premium.'];
        $this->escribe('quiero información sobre el plan premium');

        $caso->refresh();
        $this->assertSame('abierto', $caso->estado);
        $this->assertSame($this->ventas->id, $caso->id_embudo);
        $this->assertSame('Nuevo contacto', $caso->etapa->nombre);
        $this->assertSame('VEN-0001', $caso->codigo());
        $this->assertSame('ia', $caso->clasificacion['origen']);
        $this->assertSame('Pide información de un plan.', $caso->clasificacion['motivo']);
        $this->assertSame('Información del plan premium', $caso->titulo);
        $this->assertSame('El cliente quiere saber qué incluye el plan premium.', $caso->descripcion);
        $this->actingAs($this->admin)->getJson("/crm/casos/{$caso->id}")
            ->assertJsonPath('caso.descripcion', 'El cliente quiere saber qué incluye el plan premium.')
            ->assertJsonPath('caso.clasificacion.origen', 'ia')
            ->assertJsonPath('caso.clasificacion.desde', 'la cola');
        $this->assertSame(1, $this->llamadasIa());
        $this->assertTrue($caso->eventos()->where('tipo', 'clasificado')->exists());

        // Siguiente mensaje con el caso ya abierto: no crea otro ni vuelve a clasificar.
        $this->escribe('¿cuánto cuesta?');
        $this->assertSame(1, Caso::count());
        $this->assertSame(1, $this->llamadasIa());
    }

    public function test_sin_identificar_sigue_en_cola_y_tiene_limite_de_intentos(): void
    {
        foreach (['tengo una consulta', 'es sobre algo', 'otra cosa', 'y otra más'] as $m) {
            $this->escribe($m);
        }
        $caso = Caso::sole();
        $this->assertSame('cola', $caso->estado);
        $this->assertSame('sin_identificar', $caso->clasificacion['estado']);
        $this->assertSame(3, $this->llamadasIa()); // máximo 3 intentos por caso
        $this->assertStringContainsString('a mano', $caso->clasificacion['motivo']);

        // Poca seguridad: no se mueve.
        $this->respuestaIa = ['embudo_id' => $this->soporte->id, 'confianza' => 0.4, 'motivo' => 'Quizás soporte.'];
        $caso->update(['clasificacion' => ['mensajes' => ['algo'], 'intentos' => 0, 'token' => 'x']]);
        app(\App\Services\EntradaCrm::class)->clasificar($caso->id, 'x');
        $this->assertSame('cola', $caso->fresh()->estado);
        $this->assertStringContainsString('40 %', $caso->fresh()->clasificacion['motivo']);
    }

    public function test_ia_saturada_se_reintenta_sin_gastar_intentos(): void
    {
        $this->respuestaIa = null;
        $this->escribe('hola');
        $caso = Caso::sole();
        $caso->update(['clasificacion' => ['mensajes' => ['quiero comprar'], 'intentos' => 0, 'token' => 't']]);

        try {
            app(\App\Services\EntradaCrm::class)->clasificar($caso->id, 't', true);
            $this->fail('Debió pedir reintento.');
        } catch (\App\Exceptions\IaOcupada) {
        }
        $this->assertSame(0, $caso->fresh()->clasificacion['intentos']);
        $this->assertStringContainsString('reintentará', $caso->fresh()->clasificacion['motivo']);

        // En el último reintento ya no espera: queda sin identificar y cuenta el intento.
        app(\App\Services\EntradaCrm::class)->clasificar($caso->id, 't', false);
        $this->assertSame(1, $caso->fresh()->clasificacion['intentos']);
    }

    public function test_palabras_clave_antes_que_la_ia(): void
    {
        $this->soporte->update(['entrada' => ['palabras' => ['no funciona', 'Reclamo']]]);
        $this->escribe('Buenas, mi app NO FUNCIONA desde ayer');

        $caso = Caso::sole();
        $this->assertSame($this->soporte->id, $caso->id_embudo);
        $this->assertSame('palabra', $caso->clasificacion['origen']);
        $this->assertSame('mencionó «no funciona»', $caso->clasificacion['motivo']);
        $this->assertSame('Buenas, mi app NO FUNCIONA desde ayer', $caso->titulo);
        $this->assertStringContainsString('NO FUNCIONA', $caso->descripcion);
        $this->assertSame(0, $this->llamadasIa());
    }

    public function test_ia_desactivada_y_cola_desactivada(): void
    {
        CrmAjuste::query()->update(['ia_activa' => false]);
        $this->escribe('quiero comprar');
        $this->assertSame('cola', Caso::sole()->estado);
        $this->assertSame(0, $this->llamadasIa());

        CrmAjuste::query()->update(['cola_activa' => false]);
        $this->escribe('hola', '51988777666@s.whatsapp.net');
        $this->assertSame(1, Caso::count());
    }

    public function test_grupos_mensajes_propios_y_recien_cerrados_no_entran(): void
    {
        $this->escribe('hola grupo', '12345@g.us');
        $this->escribe('te escribo yo', '51955@s.whatsapp.net', true);
        $this->assertSame(0, Caso::count());

        // Caso cerrado hace un momento: un "gracias" no abre otro.
        $this->escribe('quiero un reembolso');
        $caso = Caso::sole();
        $this->actingAs($this->admin)->postJson("/crm/casos/{$caso->id}/ubicar", ['id_embudo' => $this->soporte->id])->assertOk();
        $resuelto = $this->soporte->etapas()->where('tipo', 'cerrada')->first();
        $this->postJson("/crm/casos/{$caso->id}/mover", ['id_etapa' => $resuelto->id])->assertOk();
        $this->escribe('gracias!');
        $this->assertSame(1, Caso::count());

        // Mucho después, sí entra un caso nuevo.
        $caso->update(['cerrado_en' => now()->subHours(2)]);
        $this->escribe('hola de nuevo');
        $this->assertSame(2, Caso::count());
    }

    public function test_tablero_de_la_cola_y_elegir_embudo_a_mano(): void
    {
        $this->escribe('consulta');
        $caso = Caso::sole();

        $this->actingAs($this->admin)->get('/crm?embudo=cola')->assertInertia(fn ($p) => $p
            ->component('Crm/Tablero')->where('vista', 'cola')->has('casos', 1)->where('colaTotal', 1)
            ->where('casos.0.codigo', 'COLA-0001')->missing('casos.0.clasificacion.token'));

        // Recuerda la última vista elegida.
        $this->get('/crm')->assertInertia(fn ($p) => $p->where('vista', 'cola'));

        $this->postJson("/crm/casos/{$caso->id}/ubicar", ['id_embudo' => $this->soporte->id])
            ->assertOk()->assertJsonPath('caso.codigo', 'SOP-0001')->assertJsonPath('caso.estado', 'abierto');
        $this->assertSame($this->admin->id, $caso->fresh()->id_asignado);
        $this->assertSame('manual', $caso->fresh()->clasificacion['origen']);
        $this->assertStringStartsWith('Lo envió ', $caso->fresh()->clasificacion['motivo']);

        // Si una persona cambia el título, la IA ya no lo reemplaza.
        $this->patchJson("/crm/casos/{$caso->id}", ['titulo' => 'Mi título', 'descripcion' => 'Escrita a mano'])->assertOk();
        $this->assertFalse($caso->fresh()->clasificacion['titulo_auto']);

        // Cambiar de embudo un caso abierto.
        $this->postJson("/crm/casos/{$caso->id}/ubicar", ['id_embudo' => $this->ventas->id])->assertJsonPath('caso.codigo', 'VEN-0001');

        // Ajustes solo con permiso de configurar.
        $this->patch('/crm/ajustes', ['cola_activa' => false, 'ia_activa' => false])->assertSessionHasNoErrors();
        $this->assertFalse(CrmAjuste::first()->cola_activa);
    }
}
