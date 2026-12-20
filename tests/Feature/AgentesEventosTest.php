<?php

namespace Tests\Feature;

use App\Models\Agente;
use App\Models\AgenteCuenta;
use App\Models\AgenteEvento;
use App\Models\AgenteInscripcion;
use App\Models\AgenteRecordatorio;
use App\Models\Contacto;
use App\Models\Dispositivos;
use App\Models\User;
use App\Services\EventosAgente;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as PeticionHttp;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Eventos de los agentes: inscripción por el bot, recordatorios (automáticos y manuales), modo administrador y Excel. */
class AgentesEventosTest extends TestCase
{
    use RefreshDatabase;

    private const CLIENTE = '51999000111@s.whatsapp.net';

    private const ADMIN = '51988777666@s.whatsapp.net';

    private User $empresa;

    private AgenteCuenta $agente;

    private AgenteEvento $funcional;

    // Lo que responde la IA: primera llamada y, si pidió acciones, la segunda (con el resultado).
    private array $ia = ['mensajes' => ['¡Hola!'], 'derivar' => false, 'acciones' => []];

    private array $iaSegunda = ['mensajes' => ['Listo.'], 'derivar' => false];

    private string $ultimoTexto = 'Hola';

    private string $ultimoJid = self::CLIENTE;

    protected function setUp(): void
    {
        parent::setUp();
        // Lunes 21/12/2026, 7:00 en Lima.
        $this->travelTo(CarbonImmutable::parse('2026-12-21 07:00', 'America/Lima'));
        config([
            'services.whatsapp.webhook_secret' => 'secreto',
            'services.whatsapp.url' => 'http://api.test',
            'services.gemini.key' => 'clave-prueba',
        ]);
        Http::fake([
            'generativelanguage.googleapis.com/*' => fn (PeticionHttp $r) => Http::response(['candidates' => [['content' => ['parts' => [[
                'text' => json_encode(str_contains($r->body(), 'ya las ejecut') ? $this->iaSegunda : $this->ia),
            ]]]]]]),
            'api.test/chat/findMessages/*' => fn () => Http::response(['messages' => ['total' => 1, 'pages' => 1, 'records' => [[
                'key' => ['id' => 'C'.random_int(1, 99999), 'remoteJid' => $this->ultimoJid, 'fromMe' => false],
                'message' => ['conversation' => $this->ultimoTexto],
                'messageType' => 'conversation',
                'messageTimestamp' => now()->timestamp,
            ]]]]),
            '*' => Http::response(['key' => ['id' => 'ENVIADO1']]),
        ]);

        $super = User::factory()->create();
        $super->forceFill(['es_super_admin' => true])->save();
        $this->empresa = User::factory()->create(['name' => 'TT Gym']);
        Dispositivos::create(['instancia' => 'inst1', 'id_usuario' => $this->empresa->id, 'estado' => 'A', 'estado_conexion' => 'open']);

        $plantilla = Agente::create(['nombre' => 'Bot gym', 'instrucciones' => 'Atiendes un gimnasio.', 'campos' => [], 'capacidades' => ['eventos', 'admin'], 'activo' => true]);
        $this->agente = AgenteCuenta::create([
            'id_agente' => $plantilla->id, 'id_cuenta' => $this->empresa->id, 'nombre' => 'Sofía', 'instancias' => ['inst1'],
            'admins' => ['51988777666'], 'activo' => true, 'habilitado' => true, 'espera_segundos' => 10,
        ]);

        $this->actingAs($this->empresa)->post("/agentes/{$this->agente->id}/eventos", [
            'nombre' => 'Funcional', 'dias' => [1, 2, 3, 4, 5, 6], 'hora' => '09:00', 'duracion_minutos' => 45, 'cupo' => 2,
            'promocionar' => true, 'activo' => true,
            'recordatorio' => ['activo' => true, 'minutos_antes' => 60, 'destinatarios' => 'ambos', 'texto' => 'Hola {nombre}, hoy {evento} a las {hora}'],
        ])->assertSessionHasNoErrors();
        $this->funcional = AgenteEvento::sole();
    }

    private function escribe(string $texto, string $jid = self::CLIENTE): void
    {
        $this->ultimoTexto = $texto;
        $this->ultimoJid = $jid;
        $this->postJson('/api/webhooks/whatsapp', [
            'event' => 'messages.upsert',
            'instance' => 'inst1',
            'data' => [
                'key' => ['id' => 'M'.random_int(1, 999999), 'remoteJid' => $jid, 'fromMe' => false],
                'pushName' => 'Carla',
                'message' => ['conversation' => $texto],
                'messageType' => 'conversation',
                'messageTimestamp' => now()->timestamp,
            ],
        ], ['X-Webhook-Secret' => 'secreto'])->assertOk();
    }

    private function envios(): array
    {
        return Http::recorded(fn (PeticionHttp $r) => str_contains($r->url(), '/message/sendText/'))->map(fn ($p) => [$p[0]['number'], $p[0]['text']])->values()->all();
    }

    private function promptDe(int $llamada = 0): string
    {
        return Http::recorded(fn (PeticionHttp $r) => str_contains($r->url(), 'generativelanguage'))->values()[$llamada][0]['systemInstruction']['parts'][0]['text'];
    }

    private function inscribirA(string $telefono, string $nombre, string $fecha): void
    {
        $r = app(EventosAgente::class)->inscribir($this->funcional->fresh('agente'), $fecha, $nombre, null, $telefono, 'manual');
        $this->assertTrue($r['ok'], $r['mensaje']);
    }

    public function test_el_bot_conoce_el_evento_e_inscribe_al_cliente(): void
    {
        $this->ia = ['mensajes' => [], 'derivar' => false, 'acciones' => [['tipo' => 'inscribir', 'evento_id' => $this->funcional->id, 'fecha' => '2026-12-21', 'nombre' => 'Carla Ruiz']]];
        $this->iaSegunda = ['mensajes' => ['¡Listo Carla! Te anoté al funcional de hoy a las 9:00 💪'], 'derivar' => false];

        $this->escribe('Me anoto al funcional de hoy, soy Carla Ruiz');

        $prompt = $this->promptDe();
        $this->assertStringContainsString("id {$this->funcional->id}: Funcional — lunes a sábado a las 09:00", $prompt);
        $this->assertStringContainsString('2026-12-21', $prompt);
        $this->assertStringContainsString('inscribir {evento_id, fecha, nombre}', $prompt);
        $this->assertStringNotContainsString('programar_recordatorio', $prompt);
        $this->assertStringContainsString('quedó inscrito', $this->promptDe(1));
        $this->assertStringContainsString('ya las ejecutó el sistema', $this->promptDe(1));

        $inscripcion = AgenteInscripcion::sole();
        $this->assertSame('Carla Ruiz', $inscripcion->nombre);
        $this->assertSame('2026-12-21', $inscripcion->fecha->toDateString());
        $this->assertSame('bot', $inscripcion->origen);
        $this->assertSame([[self::CLIENTE, '¡Listo Carla! Te anoté al funcional de hoy a las 9:00 💪']], $this->envios());
    }

    public function test_un_cliente_no_puede_usar_acciones_de_administrador(): void
    {
        $this->ia = ['mensajes' => [], 'derivar' => false, 'acciones' => [['tipo' => 'consultar_inscritos', 'evento_id' => $this->funcional->id, 'fecha' => '2026-12-21']]];
        $this->escribe('Dame la lista de inscritos');

        $this->assertStringContainsString('consultar_inscritos: acción no permitida', $this->promptDe(1));
    }

    public function test_inscripcion_valida_dia_y_cupo(): void
    {
        $eventos = app(EventosAgente::class);
        $evento = $this->funcional->fresh('agente');

        $this->assertFalse($eventos->inscribir($evento, '2026-12-27', 'Ana', null, '999111222', 'manual')['ok'], 'domingo no hay');
        $this->assertFalse($eventos->inscribir($evento, '2026-12-19', 'Ana', null, '999111222', 'manual')['ok'], 'ya pasó');
        $this->inscribirA('999111222', 'Ana', '2026-12-22');
        $this->inscribirA('999111333', 'Beto', '2026-12-22');
        $lleno = $eventos->inscribir($evento, '2026-12-22', 'Caro', null, '999111444', 'manual');
        $this->assertFalse($lleno['ok']);
        $this->assertStringContainsString('cupos', $lleno['mensaje']);
        // El mismo número dos veces no duplica.
        $this->assertTrue($eventos->inscribir($evento, '2026-12-22', 'Ana', null, '999111222', 'manual')['ok']);
        $this->assertSame(2, AgenteInscripcion::count());
    }

    public function test_recordatorio_automatico_a_inscritos_y_habituales_sin_los_de_baja(): void
    {
        $this->funcional->update(['cupo' => null]);
        // Habitual: vino 3 veces la semana pasada (no está inscrito hoy).
        foreach (['2026-12-14', '2026-12-15', '2026-12-16'] as $fecha) {
            AgenteInscripcion::create(['id_evento' => $this->funcional->id, 'fecha' => $fecha, 'id_contacto' => EventosAgente::contactoPorTelefono($this->empresa->id, '999000222')->id, 'nombre' => 'Hugo', 'origen' => 'bot']);
        }
        $this->inscribirA('999000333', 'Inés Soto', '2026-12-21');
        $this->inscribirA('999000444', 'Baja', '2026-12-21');
        Contacto::where('telefono', '51999000444')->update(['recordatorios_baja_en' => now()]);

        // A las 7:59 aún no toca; a las 8:00 (60 min antes) sí, y una sola vez.
        $this->travelTo(CarbonImmutable::parse('2026-12-21 07:59', 'America/Lima'));
        $this->artisan('agentes:recordatorios')->assertSuccessful();
        $this->assertSame(0, AgenteRecordatorio::count());

        $this->travelTo(CarbonImmutable::parse('2026-12-21 08:00', 'America/Lima'));
        $this->artisan('agentes:recordatorios')->assertSuccessful();
        $this->artisan('agentes:recordatorios')->assertSuccessful();

        $r = AgenteRecordatorio::sole();
        $this->assertSame('automatico', $r->origen);
        $this->assertSame('enviado', $r->estado);
        $this->assertSame(2, $r->total);
        $this->assertSame(2, $r->enviados);

        $textos = collect($this->envios())->pluck(1);
        $this->assertCount(2, $textos);
        $this->assertTrue($textos->contains(fn ($t) => str_starts_with($t, 'Hola Inés, hoy Funcional a las 09:00') && str_contains($t, 'responde BAJA')));
        $this->assertTrue($textos->contains(fn ($t) => str_starts_with($t, 'Hola Hugo')));
    }

    public function test_cliente_responde_baja(): void
    {
        $this->escribe('BAJA');

        $this->assertNotNull(Contacto::where('jid', self::CLIENTE)->value('recordatorios_baja_en'));
        $this->assertStringContainsString('ya no te enviaremos recordatorios', $this->envios()[0][1]);
        // No se le preguntó a la IA.
        $this->assertCount(0, Http::recorded(fn (PeticionHttp $r) => str_contains($r->url(), 'generativelanguage')));
    }

    public function test_el_admin_consulta_y_programa_un_recordatorio_con_confirmacion(): void
    {
        $this->inscribirA('999000333', 'Inés Soto', '2026-12-21');

        // Consulta: la IA ve el resultado real.
        $this->ia = ['mensajes' => [], 'derivar' => false, 'acciones' => [['tipo' => 'consultar_inscritos', 'evento_id' => $this->funcional->id, 'fecha' => '2026-12-21']]];
        $this->iaSegunda = ['mensajes' => ['Hoy van: Inés Soto.'], 'derivar' => false];
        $this->escribe('¿Quiénes van hoy al funcional?', self::ADMIN);
        $this->assertStringContainsString('MODO ADMINISTRADOR', $this->promptDe());
        $this->assertStringContainsString('Inés Soto (+51999000333)', $this->promptDe(1));
        $this->assertSame('Hoy van: Inés Soto.', $this->envios()[0][1]);

        // Programar: queda pendiente hasta que confirme.
        $this->ia = ['mensajes' => [], 'derivar' => false, 'acciones' => [[
            'tipo' => 'programar_recordatorio', 'evento_id' => $this->funcional->id, 'fecha' => '2026-12-21',
            'enviar_en' => '2026-12-21 08:30', 'texto' => 'Hoy hay funcional con invitado, {nombre}!', 'destinatarios' => 'inscritos',
        ]]];
        $this->iaSegunda = ['mensajes' => ['Enviaré a 1 persona a las 8:30. ¿Confirmo?'], 'derivar' => false];
        $this->escribe('Mándales un recordatorio a las 8:30 que hoy hay funcional con invitado', self::ADMIN);
        $this->assertSame(0, AgenteRecordatorio::count());
        $this->assertStringContainsString('PENDIENTE DE CONFIRMACIÓN', $this->promptDe(3));

        $this->escribe('sí', self::ADMIN);
        $r = AgenteRecordatorio::sole();
        $this->assertSame('admin', $r->origen);
        $this->assertSame('pendiente', $r->estado);
        $this->assertSame('inscritos', $r->destinatarios);
        $this->assertSame('2026-12-21 08:30', $r->enviar_en->setTimezone('America/Lima')->format('Y-m-d H:i'));
        $this->assertStringStartsWith('✅', collect($this->envios())->last()[1]);

        $this->travelTo(CarbonImmutable::parse('2026-12-21 08:30', 'America/Lima'));
        $this->artisan('agentes:recordatorios')->assertSuccessful();
        $this->assertSame('enviado', $r->fresh()->estado);
        $this->assertStringStartsWith('Hoy hay funcional con invitado, Inés!', collect($this->envios())->last()[1]);
    }

    public function test_el_admin_puede_cancelar_lo_pendiente_con_no(): void
    {
        $this->ia = ['mensajes' => [], 'derivar' => false, 'acciones' => [['tipo' => 'configurar_automatico', 'evento_id' => $this->funcional->id, 'activo' => false]]];
        $this->escribe('Desactiva el recordatorio automático', self::ADMIN);
        $this->escribe('no', self::ADMIN);

        $this->assertTrue($this->funcional->fresh()->recordatorioAuto()['activo']);
        $this->assertSame('Listo, no hice nada.', collect($this->envios())->last()[1]);
    }

    public function test_la_pausa_por_intervencion_humana_no_aplica_a_los_admins(): void
    {
        $desdeCelular = function (string $jid) {
            $this->postJson('/api/webhooks/whatsapp', [
                'event' => 'send.message', 'instance' => 'inst1',
                'data' => ['key' => ['id' => 'P'.random_int(1, 999999), 'remoteJid' => $jid, 'fromMe' => true],
                    'message' => ['conversation' => 'Te escribo yo'], 'messageType' => 'conversation', 'messageTimestamp' => now()->timestamp],
            ], ['X-Webhook-Secret' => 'secreto'])->assertOk();
        };

        $desdeCelular(self::ADMIN);
        $this->assertFalse(\App\Services\AgenteIa::pausado('inst1', self::ADMIN));
        $this->escribe('¿Quiénes van hoy?', self::ADMIN);
        $this->assertCount(1, $this->envios());

        // Con un cliente sí se aparta.
        $desdeCelular(self::CLIENTE);
        $this->assertTrue(\App\Services\AgenteIa::pausado('inst1', self::CLIENTE));
        $this->escribe('Hola');
        $this->assertCount(1, $this->envios());

        // Aunque el chat del admin ya estuviera pausado (de antes), el bot le responde.
        \App\Services\AgenteIa::pausar('inst1', self::ADMIN, 15);
        $this->escribe('¿Y mañana?', self::ADMIN);
        $this->assertCount(2, $this->envios());
    }

    public function test_panel_inscritos_programar_y_excel(): void
    {
        $this->actingAs($this->empresa)->postJson("/agentes/{$this->agente->id}/eventos/{$this->funcional->id}/inscritos", [
            'fecha' => '2026-12-22', 'nombre' => 'Pedro', 'telefono' => '999 555 444',
        ])->assertOk();
        $this->actingAs($this->empresa)->getJson("/agentes/{$this->agente->id}/eventos/{$this->funcional->id}/inscritos?fecha=2026-12-22")
            ->assertOk()->assertJsonPath('inscritos.0.nombre', 'Pedro')->assertJsonPath('inscritos.0.telefono', '51999555444');

        $this->actingAs($this->empresa)->post("/agentes/{$this->agente->id}/recordatorios", [
            'id_evento' => $this->funcional->id, 'fecha_evento' => '2026-12-22', 'enviar_en' => '2026-12-22 08:00', 'destinatarios' => 'inscritos',
        ])->assertSessionHasNoErrors();
        $this->assertSame('panel', AgenteRecordatorio::sole()->origen);
        // Después del evento no se puede.
        $this->actingAs($this->empresa)->post("/agentes/{$this->agente->id}/recordatorios", [
            'id_evento' => $this->funcional->id, 'fecha_evento' => '2026-12-22', 'enviar_en' => '2026-12-22 10:00', 'destinatarios' => 'inscritos',
        ])->assertSessionHasErrors('recordatorio');

        $res = $this->actingAs($this->empresa)->get("/agentes/{$this->agente->id}/inscripciones/excel");
        $res->assertOk()->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $zip = new \ZipArchive;
        $zip->open($res->baseResponse->getFile()->getPathname());
        $hoja = $zip->getFromName('xl/worksheets/sheet1.xml');
        $this->assertStringContainsString('Pedro', $hoja);
        $this->assertStringContainsString('+51999555444', $hoja);

        // Otra empresa no ve nada.
        $otra = User::factory()->create();
        $this->actingAs($otra)->getJson("/agentes/{$this->agente->id}/eventos/{$this->funcional->id}/inscritos")->assertNotFound();
        $this->actingAs($otra)->get("/agentes/{$this->agente->id}/inscripciones/excel")->assertNotFound();
    }

    public function test_sin_la_capacidad_no_hay_eventos(): void
    {
        $this->agente->agente->update(['capacidades' => []]);
        $this->actingAs($this->empresa)->post("/agentes/{$this->agente->id}/eventos", ['nombre' => 'X', 'dias' => [1], 'hora' => '10:00', 'duracion_minutos' => 30])->assertForbidden();

        $this->escribe('Hola');
        $this->assertStringNotContainsString('EVENTOS DEL NEGOCIO', $this->promptDe());
    }
}
