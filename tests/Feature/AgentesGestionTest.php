<?php

namespace Tests\Feature;

use App\Models\Agente;
use App\Models\AgenteCambio;
use App\Models\AgenteCuenta;
use App\Models\AgenteEvento;
use App\Models\AgenteRecordatorio;
use App\Models\Dispositivos;
use App\Models\User;
use App\Services\EventosAgente;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as PeticionHttp;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** El administrador del bot cambia datos, ofertas y eventos por WhatsApp, siempre con confirmación. */
class AgentesGestionTest extends TestCase
{
    use RefreshDatabase;

    private const CLIENTE = '51999000111@s.whatsapp.net';

    private const ADMIN = '51988777666@s.whatsapp.net';

    private User $empresa;

    private AgenteCuenta $agente;

    private array $acciones = [];

    private string $texto = '';

    private string $jid = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-21 07:00', 'America/Lima'));
        config(['services.whatsapp.webhook_secret' => 'secreto', 'services.whatsapp.url' => 'http://api.test', 'services.gemini.key' => 'clave']);
        Http::fake([
            'generativelanguage.googleapis.com/*' => fn (PeticionHttp $r) => Http::response(['candidates' => [['content' => ['parts' => [[
                'text' => json_encode(['mensajes' => ['Texto de la IA'], 'derivar' => false, 'acciones' => str_contains($r->body(), 'ya las ejecut') ? [] : $this->acciones]),
            ]]]]]]),
            'api.test/chat/findMessages/*' => fn () => Http::response(['messages' => ['total' => 1, 'pages' => 1, 'records' => [[
                'key' => ['id' => 'C'.random_int(1, 99999), 'remoteJid' => $this->jid, 'fromMe' => false],
                'message' => ['conversation' => $this->texto], 'messageType' => 'conversation', 'messageTimestamp' => now()->timestamp,
            ]]]]),
            '*' => Http::response(['key' => ['id' => 'ENVIADO1']]),
        ]);

        $this->empresa = User::factory()->create(['name' => 'TT Gym']);
        Dispositivos::create(['instancia' => 'inst1', 'id_usuario' => $this->empresa->id, 'estado' => 'A', 'estado_conexion' => 'open']);
        $plantilla = Agente::create(['nombre' => 'Bot', 'instrucciones' => 'Base', 'capacidades' => ['admin'], 'activo' => true, 'campos' => [
            ['clave' => 'direccion', 'etiqueta' => 'Dirección', 'tipo' => 'texto', 'ayuda' => '', 'requerido' => true],
            ['clave' => 'precios', 'etiqueta' => 'Precios', 'tipo' => 'largo', 'ayuda' => '', 'requerido' => false],
        ]]);
        $this->agente = AgenteCuenta::create([
            'id_agente' => $plantilla->id, 'id_cuenta' => $this->empresa->id, 'nombre' => 'Sofía', 'instancias' => ['inst1'],
            'datos' => ['direccion' => 'Jr. Unión 456', 'precios' => "Mensual: S/ 100\nAnual: S/ 900"],
            'admins' => ['51988777666'], 'activo' => true, 'habilitado' => true, 'espera_segundos' => 10, 'dividir_mensajes' => false,
        ]);
    }

    private function conEventos(): void
    {
        $this->agente->agente->update(['capacidades' => ['admin', 'eventos']]);
    }

    /** Escribe y devuelve lo último que contestó el bot. $acciones: lo que pide la IA en ese turno. */
    private function escribe(string $texto, array $acciones = [], string $jid = self::ADMIN): string
    {
        [$this->texto, $this->jid, $this->acciones] = [$texto, $jid, $acciones];
        $this->postJson('/api/webhooks/whatsapp', ['event' => 'messages.upsert', 'instance' => 'inst1', 'data' => [
            'key' => ['id' => 'M'.random_int(1, 999999), 'remoteJid' => $jid, 'fromMe' => false], 'pushName' => 'Rosa',
            'message' => ['conversation' => $texto], 'messageType' => 'conversation', 'messageTimestamp' => now()->timestamp,
        ]], ['X-Webhook-Secret' => 'secreto'])->assertOk();

        return (string) Http::recorded(fn (PeticionHttp $r) => str_contains($r->url(), '/message/sendText/'))->last()[0]['text'];
    }

    private function prompt(): string
    {
        return Http::recorded(fn (PeticionHttp $r) => str_contains($r->url(), 'generativelanguage'))->last()[0]['systemInstruction']['parts'][0]['text'];
    }

    private function datos(): array
    {
        return $this->agente->fresh()->datos;
    }

    public function test_cambia_la_direccion_solo_despues_del_si_y_queda_en_el_historial(): void
    {
        $r = $this->escribe('Cambia la dirección a Av. Larco 123', [['tipo' => 'actualizar_dato', 'clave' => 'direccion', 'valor' => 'Av. Larco 123']]);
        $this->assertStringContainsString("*Dirección*\nAntes: Jr. Unión 456\nAhora: Av. Larco 123", $r);
        $this->assertStringContainsString('actualizar_dato', $this->prompt());
        $this->assertSame('Jr. Unión 456', $this->datos()['direccion']);

        $this->assertStringContainsString('*Dirección* quedó actualizado', $this->escribe('Sí'));
        $this->assertSame('Av. Larco 123', $this->datos()['direccion']);
        $this->assertStringContainsString('Mensual', $this->datos()['precios']);
        $c = AgenteCambio::sole();
        $this->assertSame(['Dirección', 'Jr. Unión 456', 'Av. Larco 123'], [$c->que, $c->antes, $c->despues]);
        $this->assertStringContainsString('51988777666', $c->autor);

        // El cliente ya recibe el dato nuevo.
        $this->escribe('¿Dónde están?', [], self::CLIENTE);
        $this->assertStringContainsString('Av. Larco 123', $this->prompt());

        $this->actingAs($this->empresa)->get("/agentes/{$this->agente->id}")->assertOk()
            ->assertInertia(fn ($p) => $p->where('cambios.0.que', 'Dirección')->where('cambios.0.antes', 'Jr. Unión 456'));
    }

    public function test_ofertas_y_varios_cambios_juntos_muestran_solo_lo_que_cambia(): void
    {
        $r = $this->escribe('Agrega 2x1 y sube el mensual a 120', [
            ['tipo' => 'actualizar_dato', 'clave' => '_ofertas', 'valor' => '2x1 en matrícula'],
            ['tipo' => 'actualizar_dato', 'clave' => 'precios', 'valor' => "Mensual: S/ 120\nAnual: S/ 900"],
        ]);
        $this->assertStringContainsString("Antes: (vacío)\nAhora: 2x1 en matrícula", $r);
        $this->assertStringContainsString("Antes:\nMensual: S/ 100\nAhora:\nMensual: S/ 120\n(lo demás queda igual)", $r);
        $this->escribe('si');
        $this->assertSame('2x1 en matrícula', $this->datos()['_ofertas']);
        $this->assertSame("Mensual: S/ 120\nAnual: S/ 900", $this->datos()['precios']);

        $this->escribe('¿Hay ofertas?', [], self::CLIENTE);
        $this->assertStringContainsString("## Ofertas y promociones\n2x1 en matrícula", $this->prompt());

        // Una plantilla que ya trae su campo de ofertas no lo duplica.
        $this->agente->agente->update(['campos' => [['clave' => 'ofertas_vigentes', 'etiqueta' => 'Ofertas Vigentes', 'tipo' => 'largo', 'ayuda' => '', 'requerido' => false]]]);
        $nuevo = new AgenteCuenta(['datos' => []]);
        $nuevo->setRelation('agente', $this->agente->agente);
        $this->assertSame(['ofertas_vigentes'], array_column($nuevo->campos(), 'clave'));
    }

    public function test_un_cliente_no_puede_cambiar_nada(): void
    {
        $this->escribe('Cambia la dirección', [['tipo' => 'actualizar_dato', 'clave' => 'direccion', 'valor' => 'Falsa 123']], self::CLIENTE);
        $this->escribe('sí', [], self::CLIENTE);
        $this->assertSame('Jr. Unión 456', $this->datos()['direccion']);
        $this->assertStringNotContainsString('actualizar_dato', $this->prompt());
    }

    public function test_no_aplica_si_dice_no_cambia_de_tema_corrige_o_el_dato_cambio(): void
    {
        $cambio = [['tipo' => 'actualizar_dato', 'clave' => 'direccion', 'valor' => 'Av. Larco 123']];
        $this->escribe('Cambia', $cambio);
        $this->assertSame('Listo, no hice nada.', $this->escribe('no'));
        $this->escribe('sí');

        $this->escribe('Cambia', $cambio);
        $this->escribe('¿Qué hora es?');
        $this->escribe('ok');

        $this->escribe('Cambia', $cambio);
        $this->escribe('sí, pero en el segundo piso');
        $this->assertSame('Jr. Unión 456', $this->datos()['direccion']);

        $this->escribe('Cambia', $cambio);
        $this->agente->fresh()->update(['datos' => ['direccion' => 'Desde el panel']]);
        $this->assertStringContainsString('alguien lo modificó', $this->escribe('sí'));
        $this->assertSame('Desde el panel', $this->datos()['direccion']);
        $this->assertSame(0, AgenteCambio::count());

        // Un dato obligatorio no se puede vaciar.
        $this->escribe('Borra la dirección', [['tipo' => 'actualizar_dato', 'clave' => 'direccion', 'valor' => '']]);
        $this->escribe('sí');
        $this->assertSame('Desde el panel', $this->datos()['direccion']);
    }

    public function test_crea_edita_y_desactiva_eventos(): void
    {
        $this->conEventos();
        $r = $this->escribe('Crea Yoga', [['tipo' => 'crear_evento', 'nombre' => 'Yoga', 'dias' => [4, 2], 'hora' => '19:00', 'cupo' => 20]]);
        $this->assertStringContainsString('Cuándo: martes y jueves', $r);
        $this->assertSame(0, AgenteEvento::count());
        $this->escribe('sí');
        $yoga = AgenteEvento::sole();
        $this->assertSame([[2, 4], '19:00', 20, 60, true], [$yoga->dias, $yoga->hora, $yoga->cupo, $yoga->duracion_minutos, $yoga->activo]);

        app(EventosAgente::class)->inscribir($yoga->load('agente'), '2026-12-22', 'Ana', null, '999111222', 'manual');
        $r = $this->escribe('Pasa Yoga a las 8 pm', [['tipo' => 'editar_evento', 'evento_id' => $yoga->id, 'hora' => '20:00']]);
        $this->assertStringContainsString("Antes:\nHora: 19:00\nAhora:\nHora: 20:00", $r);
        $this->assertStringContainsString('1 inscripción', $r);
        $this->escribe('sí');
        $this->assertSame(['20:00', 20, [2, 4]], [$yoga->fresh()->hora, $yoga->fresh()->cupo, $yoga->fresh()->dias]);

        $this->escribe('Desactívalo', [['tipo' => 'editar_evento', 'evento_id' => $yoga->id, 'activo' => false]]);
        $this->escribe('sí');
        $this->assertFalse($yoga->fresh()->activo);
        // El admin lo sigue viendo para reactivarlo; el cliente no.
        $this->escribe('¿Qué eventos hay?');
        $this->assertStringContainsString('Yoga (DESACTIVADO', $this->prompt());
        $this->escribe('¿Qué eventos hay?', [], self::CLIENTE);
        $this->assertStringNotContainsString('Yoga', $this->prompt());

        // Sin hora no se crea.
        $this->escribe('Crea Box', [['tipo' => 'crear_evento', 'nombre' => 'Box', 'dias' => [1]]]);
        $this->escribe('sí');
        $this->assertSame(1, AgenteEvento::count());
    }

    public function test_evento_de_una_sola_fecha_por_whatsapp_y_en_el_panel(): void
    {
        $this->conEventos();
        $r = $this->escribe('Taller', [['tipo' => 'crear_evento', 'nombre' => 'Taller', 'fecha' => '2027-03-15', 'hora' => '10:00']]);
        $this->assertStringContainsString('solo el lunes 15 de marzo de 2027', $r);
        $this->escribe('sí');
        $taller = AgenteEvento::sole();
        $this->assertSame(['2027-03-15'], $taller->proximasFechas());
        $this->assertFalse($taller->ocurreEl('2027-03-22'));
        // Aunque falten más de 60 días, ya se pueden inscribir.
        $this->assertTrue(app(EventosAgente::class)->inscribir($taller->load('agente'), '2027-03-15', 'Ana', null, '999111222', 'manual')['ok']);

        $url = "/agentes/{$this->agente->id}/eventos";
        $base = ['nombre' => 'Charla', 'dias' => null, 'hora' => '10:00', 'duracion_minutos' => 60];
        $this->actingAs($this->empresa)->post($url, $base + ['fecha' => '2026-12-20'])->assertSessionHasErrors('fecha');
        $this->actingAs($this->empresa)->post($url, $base)->assertSessionHasErrors('dias');
        $this->actingAs($this->empresa)->post($url, $base + ['fecha' => '2026-12-23'])->assertSessionHasNoErrors();
        $charla = AgenteEvento::where('nombre', 'Charla')->sole();
        $this->assertSame([3], $charla->dias);

        // Un recordatorio programado no sale si el evento se movió a otro día.
        AgenteRecordatorio::create(['id_agente_cuenta' => $this->agente->id, 'id_evento' => $charla->id, 'fecha_evento' => '2026-12-23',
            'enviar_en' => now()->subMinute(), 'texto' => 'Hola', 'destinatarios' => 'inscritos', 'estado' => 'pendiente', 'origen' => 'panel']);
        $charla->update(['fecha' => '2026-12-24']);
        $this->artisan('agentes:recordatorios')->assertSuccessful();
        $this->assertSame('vencido', AgenteRecordatorio::sole()->estado);
    }

    public function test_el_chat_de_prueba_como_admin_no_guarda(): void
    {
        $this->acciones = [['tipo' => 'actualizar_dato', 'clave' => 'direccion', 'valor' => 'Av. Larco 123']];
        $probar = fn (string $t) => $this->actingAs($this->empresa)->postJson("/agentes/{$this->agente->id}/probar", ['turnos' => [['rol' => 'cliente', 'texto' => $t]], 'como' => 'admin'])->assertOk()->json('mensajes.0');
        $this->assertStringContainsString('¿Confirmas?', $probar('Cambia la dirección'));
        $this->assertStringContainsString('no se guardó', $probar('sí'));
        $this->assertSame('Jr. Unión 456', $this->datos()['direccion']);
        $this->assertSame(0, AgenteCambio::count());
    }
}
