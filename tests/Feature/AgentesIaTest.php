<?php

namespace Tests\Feature;

use App\Jobs\ResponderAgente;
use App\Models\Agente;
use App\Models\AgenteCuenta;
use App\Models\Dispositivos;
use App\Models\User;
use App\Notifications\AvisoCrm;
use App\Services\AgenteIa;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as PeticionHttp;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Agentes de IA: el super admin los crea y asigna; cada empresa personaliza su copia; responden por WhatsApp. */
class AgentesIaTest extends TestCase
{
    use RefreshDatabase;

    private User $super;

    private User $empresa;

    private array $respuestaIa = ['mensajes' => ['El plan mensual cuesta S/ 120.'], 'derivar' => false];

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'services.whatsapp.webhook_secret' => 'secreto',
            'services.whatsapp.url' => 'http://api.test',
            'services.gemini.key' => 'clave-prueba',
        ]);
        Http::fake([
            'generativelanguage.googleapis.com/*' => fn (PeticionHttp $r) => Http::response(['candidates' => [['content' => ['parts' => [[
                'text' => str_contains($r->body(), 'Transcribe') ? 'Plan mensual: S/ 120' : json_encode($this->respuestaIa),
            ]]]]]]),
            'api.test/chat/findMessages/*' => Http::response(['messages' => ['total' => 1, 'pages' => 1, 'records' => [[
                'key' => ['id' => 'C1', 'remoteJid' => '51999000111@s.whatsapp.net', 'fromMe' => false],
                'message' => ['conversation' => '¿Cuánto cuesta el plan mensual?'],
                'messageType' => 'conversation',
                'messageTimestamp' => time(),
            ]]]]),
            '*' => Http::response(['key' => ['id' => 'ENVIADO1']]),
        ]);

        $this->super = User::factory()->create();
        $this->super->forceFill(['es_super_admin' => true])->save();
        $this->empresa = User::factory()->create(['name' => 'TT Gym']);
        Dispositivos::create(['instancia' => 'inst1', 'id_usuario' => $this->empresa->id, 'estado' => 'A', 'numero' => '51900000001']);
    }

    private function crearYAsignar(): AgenteCuenta
    {
        $this->actingAs($this->super)->post('/super/agentes', [
            'nombre' => 'Bot atención gym',
            'instrucciones' => 'Atiendes a interesados en el gimnasio.',
            'campos' => [['etiqueta' => 'Precios y planes', 'tipo' => 'largo', 'requerido' => true]],
        ])->assertSessionHasNoErrors();

        $this->actingAs($this->super)->post('/super/agentes-asignados', [
            'id_agente' => Agente::sole()->id, 'id_cuenta' => $this->empresa->id,
        ])->assertSessionHasNoErrors();

        return AgenteCuenta::sole();
    }

    private function configurarYActivar(AgenteCuenta $agente): void
    {
        $this->actingAs($this->empresa)->patch("/agentes/{$agente->id}", [
            'nombre' => 'Sofía', 'tono' => 'divertido', 'tono_detalle' => 'Motivadora',
            'datos' => ['_negocio' => 'TT Gym', 'precios_y_planes' => 'Mensual S/ 120', 'inventado' => 'x'],
            'instrucciones' => 'Ofrece la clase de prueba.', 'instancias' => ['inst1'], 'pausa_minutos' => 60,
            'espera_segundos' => 10, 'dividir_mensajes' => true,
        ])->assertSessionHasNoErrors();
        $this->actingAs($this->empresa)->patch("/agentes/{$agente->id}/activo", ['activo' => true])->assertSessionHasNoErrors();
    }

    private function escribe(string $texto, bool $deMi = false): void
    {
        $this->postJson('/api/webhooks/whatsapp', [
            'event' => 'messages.upsert',
            'instance' => 'inst1',
            'data' => [
                'key' => ['id' => 'M'.random_int(1, 999999), 'remoteJid' => '51999000111@s.whatsapp.net', 'fromMe' => $deMi],
                'pushName' => 'Carla',
                'message' => ['conversation' => $texto],
                'messageType' => 'conversation',
                'messageTimestamp' => now()->timestamp,
            ],
        ], ['X-Webhook-Secret' => 'secreto'])->assertOk();
    }

    private function envios(): array
    {
        return Http::recorded(fn (PeticionHttp $r) => str_contains($r->url(), '/message/sendText/'))->map(fn ($p) => $p[0]['text'])->values()->all();
    }

    public function test_solo_el_super_admin_gestiona_las_plantillas(): void
    {
        $this->actingAs($this->empresa)->get('/super/agentes')->assertForbidden();
        $this->actingAs($this->empresa)->post('/super/agentes', ['nombre' => 'X', 'instrucciones' => 'Y']);
        $this->assertSame(0, Agente::count());
    }

    public function test_asignar_crea_una_copia_apagada_que_solo_ve_su_empresa(): void
    {
        $agente = $this->crearYAsignar();
        $this->assertFalse($agente->activo);
        $this->assertSame($this->empresa->id, $agente->id_cuenta);

        $this->actingAs($this->empresa)->get('/agentes')->assertInertia(fn ($p) => $p->has('agentes', 1)->where('agentes.0.plantilla', 'Bot atención gym'));
        // La empresa no recibe las instrucciones base.
        $this->actingAs($this->empresa)->get("/agentes/{$agente->id}")->assertInertia(fn ($p) => $p->missing('agente.instrucciones_base')
            ->where('agente.instrucciones', null));

        $otra = User::factory()->create();
        $this->actingAs($otra)->get("/agentes/{$agente->id}")->assertNotFound();
        $this->actingAs($otra)->patch("/agentes/{$agente->id}", ['nombre' => 'Robado'])->assertNotFound();

        // No se asigna dos veces.
        $this->actingAs($this->super)->post('/super/agentes-asignados', ['id_agente' => $agente->id_agente, 'id_cuenta' => $this->empresa->id])
            ->assertSessionHasErrors('error');
    }

    public function test_no_se_activa_incompleto_y_guarda_solo_campos_de_la_plantilla(): void
    {
        $agente = $this->crearYAsignar();

        $this->actingAs($this->empresa)->patch("/agentes/{$agente->id}/activo", ['activo' => true])->assertSessionHasErrors('error');
        $this->assertFalse($agente->fresh()->activo);

        $this->configurarYActivar($agente);
        $agente->refresh();
        $this->assertTrue($agente->activo);
        $this->assertSame(['_negocio' => 'TT Gym', 'precios_y_planes' => 'Mensual S/ 120'], $agente->datos);

        // Un número de otra cuenta no se puede elegir.
        Dispositivos::create(['instancia' => 'ajena', 'id_usuario' => $this->super->id, 'estado' => 'A']);
        $this->actingAs($this->empresa)->patch("/agentes/{$agente->id}", [
            'nombre' => 'Sofía', 'tono' => 'cercano', 'datos' => ['precios_y_planes' => 'x'], 'instancias' => ['inst1', 'ajena'], 'pausa_minutos' => 60,
            'espera_segundos' => 10, 'dividir_mensajes' => true,
        ]);
        $this->assertSame(['inst1'], $agente->fresh()->instancias);
    }

    public function test_responde_al_cliente_con_las_instrucciones_de_la_plantilla_y_la_empresa(): void
    {
        $this->configurarYActivar($this->crearYAsignar());

        $this->escribe('¿Cuánto cuesta el plan mensual?');

        $this->assertSame(['El plan mensual cuesta S/ 120.'], $this->envios());
        $prompt = Http::recorded(fn (PeticionHttp $r) => str_contains($r->url(), 'generativelanguage'))->first()[0]['systemInstruction']['parts'][0]['text'];
        $this->assertStringContainsString('Atiendes a interesados en el gimnasio.', $prompt);
        $this->assertStringContainsString('Mensual S/ 120', $prompt);
        $this->assertStringContainsString('Ofrece la clase de prueba.', $prompt);
        $this->assertStringContainsString('Eres Sofía', $prompt);
        $this->assertStringContainsString('Motivadora', $prompt);
        $this->assertSame(1, AgenteCuenta::sole()->respuestas);

        // El webhook de nuestro propio envío no pausa al agente.
        $this->escribe('El plan mensual cuesta S/ 120.', deMi: true);
        $this->assertFalse(AgenteIa::pausado('inst1', '51999000111@s.whatsapp.net'));
    }

    public function test_se_aparta_cuando_responde_una_persona_y_cuando_deriva(): void
    {
        $this->configurarYActivar($this->crearYAsignar());

        $this->escribe('Hola, te escribe Luis del equipo', deMi: true);
        $this->assertTrue(AgenteIa::pausado('inst1', '51999000111@s.whatsapp.net'));
        $this->escribe('¿Cuánto cuesta?');
        $this->assertSame([], $this->envios());

        AgenteIa::reanudar('inst1', '51999000111@s.whatsapp.net');
        $this->respuestaIa = ['mensajes' => [], 'derivar' => true];
        $this->escribe('Quiero hablar con una persona');
        $this->assertCount(1, $this->envios());
        $this->assertTrue(AgenteIa::pausado('inst1', '51999000111@s.whatsapp.net'));
        $this->assertDatabaseHas('chat_notas', ['instancia' => 'inst1', 'tipo' => 'agente']);
    }

    public function test_no_responde_si_esta_apagado_o_pausado_por_la_plataforma(): void
    {
        $agente = $this->crearYAsignar();
        $this->configurarYActivar($agente);

        $this->actingAs($this->super)->patch("/super/agentes-asignados/{$agente->id}", ['habilitado' => false]);
        $this->escribe('Hola');
        $this->assertSame([], $this->envios());

        // Con la plataforma en pausa la empresa no puede encenderlo.
        $agente->update(['activo' => false]);
        $this->actingAs($this->empresa)->patch("/agentes/{$agente->id}/activo", ['activo' => true])->assertSessionHasErrors('error');
    }

    public function test_documentos_se_leen_y_entran_al_prompt(): void
    {
        Storage::fake();
        $agente = $this->crearYAsignar();

        $this->actingAs($this->empresa)->post("/agentes/{$agente->id}/documentos", [
            'archivo' => UploadedFile::fake()->createWithContent('horarios.txt', "Lunes a sábado 6:00 a 22:00\n"),
        ])->assertSessionHasNoErrors();
        $this->actingAs($this->empresa)->post("/agentes/{$agente->id}/documentos", [
            'archivo' => UploadedFile::fake()->create('carta.pdf', 20, 'application/pdf'),
        ])->assertSessionHasNoErrors();
        $this->actingAs($this->empresa)->post("/agentes/{$agente->id}/documentos", [
            'archivo' => UploadedFile::fake()->create('virus.exe', 5),
        ])->assertSessionHasErrors('archivo');

        $docs = $agente->documentos()->orderBy('id')->get();
        $this->assertSame(['listo', 'listo'], $docs->pluck('estado')->all());
        $this->assertSame('Plan mensual: S/ 120', $docs[1]->texto);

        $prompt = app(AgenteIa::class)->instrucciones($agente->fresh(['agente', 'cuenta', 'documentos']));
        $this->assertStringContainsString('Lunes a sábado 6:00 a 22:00', $prompt);
        $this->assertStringContainsString('### carta.pdf', $prompt);

        // Quitar el agente borra sus archivos.
        $this->actingAs($this->super)->delete("/super/agentes-asignados/{$agente->id}");
        $this->assertSame(0, AgenteCuenta::count());
        $this->assertSame([], Storage::allFiles("agentes/{$this->empresa->id}"));
    }

    public function test_chat_de_prueba(): void
    {
        $agente = $this->crearYAsignar();

        $this->actingAs($this->empresa)->postJson("/agentes/{$agente->id}/probar", ['turnos' => [['rol' => 'cliente', 'texto' => 'Hola']]])
            ->assertOk()->assertJson(['mensajes' => ['El plan mensual cuesta S/ 120.'], 'derivar' => false]);
        $this->assertSame([], $this->envios());
    }

    public function test_espera_a_que_el_cliente_termine_y_responde_una_sola_vez(): void
    {
        $this->configurarYActivar($this->crearYAsignar());
        Queue::fake();
        $this->freezeTime();

        $this->escribe('Hola');
        $this->escribe('una consulta');
        $this->escribe('¿cuánto cuesta el mensual?');

        // Cada mensaje reprograma la respuesta; solo la última sigue vigente.
        $jobs = Queue::pushed(ResponderAgente::class)->values();
        $this->assertCount(3, $jobs);
        $this->assertSame(10, (int) round(now()->diffInSeconds($jobs[2]->delay)));
        foreach ($jobs as $job) {
            $job->handle(app(AgenteIa::class));
        }
        $this->assertSame(['El plan mensual cuesta S/ 120.'], $this->envios());
    }

    public function test_si_el_cliente_sigue_escribiendo_espera_un_poco_mas(): void
    {
        $this->configurarYActivar($this->crearYAsignar());
        Queue::fake();

        $this->escribe('Hola, quería saber');
        $this->postJson('/api/webhooks/whatsapp', [
            'event' => 'presence.update', 'instance' => 'inst1',
            'data' => ['id' => '51999000111@s.whatsapp.net', 'presences' => ['51999000111@s.whatsapp.net' => ['lastKnownPresence' => 'composing']]],
        ], ['X-Webhook-Secret' => 'secreto'])->assertOk();

        Queue::pushed(ResponderAgente::class)->first()->handle(app(AgenteIa::class));
        $this->assertSame([], $this->envios());
        Queue::assertPushed(ResponderAgente::class, fn ($j) => $j->revisiones === 1);

        // Pasado el tope desde el primer mensaje responde aunque siga escribiendo.
        $this->travel(AgenteIa::MAX_ESPERA + 1)->seconds();
        $this->postJson('/api/webhooks/whatsapp', [
            'event' => 'presence.update', 'instance' => 'inst1',
            'data' => ['id' => '51999000111@s.whatsapp.net', 'presences' => ['51999000111@s.whatsapp.net' => ['lastKnownPresence' => 'composing']]],
        ], ['X-Webhook-Secret' => 'secreto'])->assertOk();
        Queue::pushed(ResponderAgente::class, fn ($j) => $j->revisiones === 1)->first()->handle(app(AgenteIa::class));
        $this->assertCount(1, $this->envios());
    }

    public function test_respuesta_larga_en_varios_mensajes_con_escribiendo(): void
    {
        $this->configurarYActivar($this->crearYAsignar());
        $this->respuestaIa = ['mensajes' => ['¡Hola! Tenemos tres planes.', 'Mensual S/ 120, trimestral S/ 320 y anual S/ 1,100.', '¿Cuál te interesa?'], 'derivar' => false];

        $this->escribe('¿Qué planes tienen?');

        $envios = Http::recorded(fn (PeticionHttp $r) => str_contains($r->url(), '/message/sendText/'))->map(fn ($p) => $p[0]->data())->values();
        $this->assertSame(['¡Hola! Tenemos tres planes.', 'Mensual S/ 120, trimestral S/ 320 y anual S/ 1,100.', '¿Cuál te interesa?'], $envios->pluck('text')->all());
        $this->assertTrue($envios->every(fn ($e) => $e['delay'] >= 1000));
        $this->assertSame(1, AgenteCuenta::sole()->respuestas);

        // Sin dividir, va todo en un mensaje.
        AgenteCuenta::sole()->update(['dividir_mensajes' => false]);
        $this->assertSame(["A\n\nB"], AgenteIa::partir(['A', 'B'], false));
    }

    public function test_partir_un_mensaje_muy_largo_por_parrafos(): void
    {
        $largo = str_repeat('Planes y precios del gimnasio. ', 8)."\n\n".str_repeat('Horarios de lunes a sábado. ', 8)."\n\n".str_repeat('Ofertas de diciembre. ', 8);
        $partes = AgenteIa::partir([$largo]);

        $this->assertGreaterThanOrEqual(2, count($partes));
        $this->assertLessThanOrEqual(3, count($partes));
        // No se pierde ni se cambia texto, solo se reparte (los espacios al final de cada párrafo se recortan).
        $normalizar = fn ($t) => trim(preg_replace('/\s+/', ' ', $t));
        $this->assertSame($normalizar($largo), $normalizar(implode("\n\n", $partes)));
        $this->assertSame(['corto'], AgenteIa::partir(['corto']));
        $this->assertCount(3, AgenteIa::partir(['a', 'b', 'c', 'd', 'e']));
    }

    private function registros(AgenteCuenta $agente, string $filtro = ''): array
    {
        return $this->actingAs($this->empresa)->getJson("/agentes/{$agente->id}/registros?filtro={$filtro}")->assertOk()->json();
    }

    public function test_registro_muestra_respuesta_derivacion_y_pausa(): void
    {
        $agente = $this->crearYAsignar();
        $this->configurarYActivar($agente);

        $this->escribe('¿Cuánto cuesta?');
        $this->respuestaIa = ['mensajes' => ['Te paso con el equipo.'], 'derivar' => true];
        $this->escribe('Quiero una persona');
        $this->escribe('¿Siguen ahí?');
        $this->escribe('¿Hola?');

        $r = $this->registros($agente);
        $this->assertSame(['omitido', 'derivo', 'respondio'], array_column($r['registros'], 'estado'));
        $this->assertSame('El plan mensual cuesta S/ 120.', $r['registros'][2]['respuesta']);
        $this->assertSame('pausa', $r['registros'][0]['motivo']);
        $this->assertSame(2, $r['registros'][0]['mensajes']);
        $this->assertStringContainsString('el bot pasó la conversación', $r['registros'][0]['detalle']);
        $this->assertSame(2, $r['resumen']['respondidos']);

        // Otra empresa no lo ve.
        $this->actingAs(User::factory()->create())->getJson("/agentes/{$agente->id}/registros")->assertNotFound();
    }

    public function test_registro_muestra_fallas_de_la_ia_del_envio_y_de_la_prueba(): void
    {
        $agente = $this->crearYAsignar();
        $this->configurarYActivar($agente);

        config(['services.gemini.key' => '']);
        $this->escribe('Hola');
        $this->actingAs($this->empresa)->postJson("/agentes/{$agente->id}/probar", ['turnos' => [['rol' => 'cliente', 'texto' => 'Hola']]])->assertStatus(422);
        $r = $this->registros($agente, 'errores');
        $this->assertSame([['prueba', 'ia_sin_clave'], ['chat', 'ia_sin_clave']], array_map(fn ($x) => [$x['origen'], $x['motivo']], $r['registros']));
        $this->assertStringContainsString('GEMINI_API_KEY', $r['problemas'][0]);

        config(['services.gemini.key' => 'clave-prueba']);
        $this->mock(\App\Services\EvolutionApi::class, function ($m) {
            $m->shouldReceive('messages')->andReturn(['records' => [[
                'key' => ['id' => 'C1', 'remoteJid' => '51999000111@s.whatsapp.net', 'fromMe' => false],
                'message' => ['conversation' => 'Hola'], 'messageType' => 'conversation', 'messageTimestamp' => time(),
            ]]]);
            $m->shouldReceive('send')->andThrow(new \RuntimeException('Connection Closed'));
            $m->shouldIgnoreMissing();
        });
        $this->escribe('Hola otra vez');
        $r = $this->registros($agente, 'errores')['registros'][0];
        $this->assertSame(['envio', 'Connection Closed'], [$r['motivo'], $r['detalle']]);
    }

    public function test_registro_reintenta_si_la_ia_esta_saturada(): void
    {
        $agente = $this->crearYAsignar();
        $this->configurarYActivar($agente);
        Queue::fake();
        $this->escribe('Hola');
        $job = Queue::pushed(ResponderAgente::class)->first();

        $this->mock(\App\Services\Gemini::class, function ($m) {
            $m->shouldReceive('responderAgente')->andReturn(['error' => 'The model is experiencing high demand.', 'temporal' => true]);
            $m->shouldIgnoreMissing();
        });
        $job->handle(app(AgenteIa::class));
        $r = $this->registros($agente)['registros'][0];
        $this->assertSame(['reintentando', 'ia_saturada'], [$r['estado'], $r['motivo']]);

        // Mientras reintenta no se molesta al equipo; al agotar los intentos se avisa una sola vez y al cliente no se le envía nada.
        $this->assertSame(5, $job->tries);
        $this->assertSame(0, $this->empresa->notifications()->where('data', 'like', '%no pudo responder%')->count());
        Notification::fake();
        $job->tries = 1;
        $job->handle(app(AgenteIa::class));
        $job->handle(app(AgenteIa::class));
        $this->assertSame('error', $this->registros($agente)['registros'][0]['estado']);
        Notification::assertSentToTimes($this->empresa, AvisoCrm::class, 1);
        $this->assertSame([], $this->envios());
    }

    public function test_no_avisa_falla_si_el_cliente_ya_volvio_a_escribir(): void
    {
        $agente = $this->crearYAsignar();
        $this->configurarYActivar($agente);
        Queue::fake();
        $this->escribe('Hola');
        $this->escribe('¿Hay alguien?');
        Notification::fake();

        // El primer job muere, pero el turno ya lo lleva el segundo.
        Queue::pushed(ResponderAgente::class)->first()->failed(new \RuntimeException('timeout'));
        Notification::assertNothingSent();

        Queue::pushed(ResponderAgente::class)->last()->failed(new \RuntimeException('timeout'));
        Notification::assertSentToTimes($this->empresa, AvisoCrm::class, 1);
    }

    public function test_registro_junta_mensajes_detecta_la_cola_detenida_y_se_limpia(): void
    {
        $agente = $this->crearYAsignar();
        $this->configurarYActivar($agente);
        Queue::fake();

        $this->escribe('Hola');
        $this->escribe('una consulta');
        $r = $this->registros($agente)['registros'];
        $this->assertCount(1, $r);
        $this->assertSame(['esperando', 2], [$r[0]['estado'], $r[0]['mensajes']]);

        $this->travel(5)->minutes();
        $r = $this->registros($agente, 'errores');
        $this->assertSame('atascado', $r['registros'][0]['estado']);
        $this->assertStringContainsString('worker', implode(' ', $r['problemas']));

        // Una persona contesta: ya no queda pendiente.
        $this->escribe('Hola, soy Luis', deMi: true);
        $this->assertSame('persona', $this->registros($agente)['registros'][0]['motivo']);

        $this->travel(15)->days();
        $this->artisan('agentes:limpiar-registros')->assertSuccessful();
        $this->assertDatabaseCount('agente_registros', 0);
    }

    public function test_registro_explica_que_no_responde_a_si_mismo(): void
    {
        $agente = $this->crearYAsignar();
        $this->configurarYActivar($agente);
        Dispositivos::where('instancia', 'inst1')->update(['numero' => '51999000111']);

        $this->escribe('probando', deMi: true);
        $this->assertSame('propio', $this->registros($agente)['registros'][0]['motivo']);
        $this->assertSame([], $this->envios());
    }

    public function test_estadisticas_cuentan_lo_respondido_y_se_conservan_al_limpiar(): void
    {
        $agente = $this->crearYAsignar();
        $this->configurarYActivar($agente);
        // 23:30 en Lima (ya es el día siguiente en UTC): debe contar en el día de Lima.
        $this->travelTo(\Carbon\CarbonImmutable::parse('2026-12-21 23:30', 'America/Lima'));
        $fila = fn (string $estado, int $mensajes, string $jid, array $extra = []) => \App\Models\AgenteRegistro::create($extra + [
            'id_agente_cuenta' => $agente->id, 'instancia' => 'inst1', 'jid' => $jid, 'estado' => $estado, 'mensajes' => $mensajes,
        ]);
        $fila('respondio', 2, 'a', ['ms' => 1000]);
        $fila('respondio', 1, 'a', ['ms' => 3000]);
        $fila('derivo', 1, 'b', ['ms' => 2000]);
        $fila('error', 1, 'c', ['motivo' => 'ia_saturada']);
        $fila('omitido', 3, 'd', ['motivo' => 'pausa']);
        $fila('omitido', 9, 'e', ['motivo' => 'propio']);
        $fila('respondio', 9, 'f', ['origen' => 'prueba']);

        $pedir = fn (int $dias) => $this->actingAs($this->empresa)->getJson("/agentes/{$agente->id}/estadisticas?dias={$dias}")->assertOk()->json();
        $esperado = ['recibidos' => 8, 'respondidos' => 4, 'respuestas' => 3, 'derivados' => 1, 'fallas' => 1, 'sin_responder' => 3, 'conversaciones' => 2, 'ms' => 6000, 'msPromedio' => 2000];
        $r = $pedir(7);
        $this->assertSame($esperado, $r['totales']);
        $this->assertCount(7, $r['serie']);
        $this->assertSame(['2026-12-21', 4], [$r['serie'][6]['fecha'], $r['serie'][6]['respondidos']]);

        // Al borrar el detalle, el resumen del día queda igual (y repetir la limpieza no lo cambia).
        $this->travel(20)->days();
        $this->artisan('agentes:limpiar-registros')->assertSuccessful();
        $this->artisan('agentes:limpiar-registros')->assertSuccessful();
        $this->assertDatabaseCount('agente_registros', 0);
        $this->assertSame($esperado, $pedir(30)['totales']);
        $this->assertSame(0, $pedir(7)['totales']['recibidos']);

        $this->actingAs(User::factory()->create())->getJson("/agentes/{$agente->id}/estadisticas")->assertNotFound();
    }

    public function test_el_chat_etiqueta_los_mensajes_de_la_ia(): void
    {
        $this->configurarYActivar($this->crearYAsignar());
        $this->escribe('¿Cuánto cuesta?');
        $this->assertDatabaseHas('agente_mensajes', ['instancia' => 'inst1', 'id_mensaje' => 'ENVIADO1', 'agente' => 'Sofía']);

        // En vivo: el webhook del envío lleva la etiqueta; lo que escribe una persona, no.
        $this->escribe('El plan mensual cuesta S/ 120.', deMi: true);
        $this->escribe('Hola, soy Luis', deMi: true);
        $eventos = collect(\App\Support\ChatEventos::desde('inst1', 0)['eventos'])->where('tipo', 'mensaje')->pluck('mensaje')->where('deMi', true)->values();
        $this->assertSame(['Sofía', null], [$eventos[0]['ia'] ?? null, $eventos[1]['ia'] ?? null]);

        // Al cargar el chat: por el id del mensaje.
        $m = \App\Support\MensajesIa::marcar('inst1', [['id' => 'ENVIADO1', 'deMi' => true], ['id' => 'OTRO', 'deMi' => true], ['id' => 'ENVIADO1', 'deMi' => false]]);
        $this->assertSame('Sofía', $m[0]['ia']);
        $this->assertArrayNotHasKey('ia', $m[1]);
        $this->actingAs($this->empresa)->getJson('/chat/inst1/mensajes?jid=51999000111@s.whatsapp.net')->assertOk();
    }
}
