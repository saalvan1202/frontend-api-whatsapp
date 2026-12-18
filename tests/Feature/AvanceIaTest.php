<?php

namespace Tests\Feature;

use App\Jobs\EnviarMensajeEtapa;
use App\Models\Caso;
use App\Models\CrmAjuste;
use App\Models\Dispositivos;
use App\Models\Embudo;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as PeticionHttp;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Charlas personales (Descartadas), avance de etapas con IA y mensajes automáticos por etapa. */
class AvanceIaTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Embudo $ventas;

    private array $clasificacion = ['embudo_id' => 0, 'personal' => false, 'confianza' => 0.2, 'motivo' => 'No queda claro.', 'asunto' => '', 'resumen' => ''];

    private array $avance = ['etapa_id' => 0, 'confianza' => 0.1, 'motivo' => 'Sin cambios.'];

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'services.whatsapp.webhook_secret' => 'secreto',
            'services.whatsapp.url' => 'http://api.test',
            'services.gemini.key' => 'clave-prueba',
        ]);
        Http::fake([
            // Clasificación de la cola o avance de etapa, según el pedido.
            'generativelanguage.googleapis.com/*' => fn (PeticionHttp $r) => Http::response(['candidates' => [['content' => ['parts' => [[
                'text' => json_encode(match (true) {
                    str_contains($r->body(), 'clasificador de entrada') => $this->clasificacion,
                    str_contains($r->body(), 'Redactas los mensajes') => ['texto' => '"Hola {nombre}, ya tenemos tu propuesta lista."'],
                    default => $this->avance,
                }),
            ]]]]]]),
            '*' => Http::response(['key' => ['id' => 'ENVIADO1']]),
        ]);

        $this->admin = User::factory()->create(['name' => 'Ana']);
        Dispositivos::create(['instancia' => 'inst1', 'id_usuario' => $this->admin->id, 'estado' => 'A']);
        $this->actingAs($this->admin)->post('/crm/embudos', ['plantilla' => 'ventas']);
        $this->ventas = Embudo::with('etapas')->sole();
        $this->ventas->update(['entrada' => null]);
        CrmAjuste::create(['id_cuenta' => $this->admin->id, 'cola_activa' => true, 'ia_activa' => true]);
    }

    private function escribe(string $texto, bool $deMi = false): void
    {
        $this->postJson('/api/webhooks/whatsapp', [
            'event' => 'messages.upsert',
            'instance' => 'inst1',
            'data' => [
                'key' => ['id' => 'M'.random_int(1, 999999), 'remoteJid' => '51999000111@s.whatsapp.net', 'fromMe' => $deMi],
                'pushName' => 'Carla Ruiz',
                'message' => ['conversation' => $texto],
                'messageType' => 'conversation',
                'messageTimestamp' => time(),
            ],
        ], ['X-Webhook-Secret' => 'secreto'])->assertOk();
    }

    private function llamadasIa(string $tipo = ''): int
    {
        return count(Http::recorded(fn (PeticionHttp $r) => str_contains($r->url(), 'generativelanguage')
            && ($tipo === '' || str_contains($r->body(), $tipo === 'avance' ? 'Sigues un caso' : 'clasificador de entrada'))));
    }

    private function envios(): array
    {
        return Http::recorded(fn (PeticionHttp $r) => str_contains($r->url(), '/message/sendText/'))->map(fn ($p) => $p[0]['text'])->values()->all();
    }

    private function etapa(string $nombre)
    {
        return $this->ventas->etapas->firstWhere('nombre', $nombre);
    }

    /** Un caso abierto en Ventas (lo clasifica la IA) con el avance en el modo indicado. */
    private function casoEnVentas(string $modo, bool $cerrar = false, bool $respuestas = true): Caso
    {
        $this->ventas->update(['avance' => ['modo' => $modo, 'cerrar' => $cerrar, 'respuestas' => $respuestas]]);
        $this->clasificacion = ['embudo_id' => $this->ventas->id, 'personal' => false, 'confianza' => 0.9, 'motivo' => 'Quiere comprar.', 'asunto' => 'Compra', 'resumen' => 'Quiere comprar.'];
        $this->escribe('quiero cotizar una página web');
        $caso = Caso::sole();
        $this->assertSame('abierto', $caso->estado);

        return $caso;
    }

    public function test_charla_personal_va_a_descartadas_y_queda_ahi(): void
    {
        $this->clasificacion = ['embudo_id' => 0, 'personal' => true, 'confianza' => 0.9, 'motivo' => 'Es un amigo conversando.', 'asunto' => '', 'resumen' => ''];
        $this->escribe('oe causa qué haces hoy?');

        $caso = Caso::sole();
        $this->assertSame('descartado', $caso->estado);
        $this->assertSame('ia', $caso->clasificacion['origen']);
        $this->actingAs($this->admin)->get('/crm?embudo=cola&bandeja=descartadas')->assertInertia(fn ($p) => $p
            ->where('bandeja', 'descartadas')->has('casos', 1)->where('descartadasTotal', 1)->where('colaTotal', 0));

        // Vuelve a escribir: sigue descartado (se guarda el mensaje) y no gasta IA.
        $this->escribe('jaja y el partido?');
        $this->assertSame('descartado', $caso->fresh()->estado);
        $this->assertContains('jaja y el partido?', $caso->fresh()->clasificacion['mensajes']);
        $this->assertSame(1, $this->llamadasIa());

        // Una persona lo devuelve a la cola y luego lo vuelve a descartar.
        $this->postJson("/crm/casos/{$caso->id}/restaurar")->assertOk()->assertJsonPath('caso.estado', 'cola');
        $this->postJson("/crm/casos/{$caso->id}/descartar")->assertOk()->assertJsonPath('caso.estado', 'descartado');
        $this->postJson("/crm/casos/{$caso->id}/descartar")->assertStatus(422);

        // Desde Descartadas también se puede enviar a un embudo.
        $this->postJson("/crm/casos/{$caso->id}/ubicar", ['id_embudo' => $this->ventas->id])->assertJsonPath('caso.estado', 'abierto');
    }

    public function test_descartadas_se_reevaluan_si_la_cuenta_lo_activa_y_se_puede_apagar(): void
    {
        CrmAjuste::query()->update(['reevaluar_descartadas' => true]);
        $this->clasificacion = ['embudo_id' => 0, 'personal' => true, 'confianza' => 0.9, 'motivo' => 'Charla.', 'asunto' => '', 'resumen' => ''];
        $this->escribe('qué tal tu fin de semana');
        $this->assertSame('descartado', Caso::sole()->estado);

        $this->clasificacion = ['embudo_id' => $this->ventas->id, 'personal' => false, 'confianza' => 0.9, 'motivo' => 'Pide precios.', 'asunto' => 'Precios', 'resumen' => 'Pide precios.'];
        $this->escribe('oye y cuánto cobras por una web?');
        $this->assertSame('abierto', Caso::sole()->estado);

        // Sin "descartar personales", la charla se queda en la cola.
        CrmAjuste::query()->update(['descartar_personales' => false]);
        Caso::query()->delete();
        $this->clasificacion = ['embudo_id' => 0, 'personal' => true, 'confianza' => 0.9, 'motivo' => 'Charla.', 'asunto' => '', 'resumen' => ''];
        $this->escribe('qué haces');
        $this->assertSame('cola', Caso::sole()->estado);
    }

    public function test_modo_sugerir_no_mueve_y_se_acepta_o_descarta(): void
    {
        $caso = $this->casoEnVentas('sugerir');
        $reunion = $this->etapa('Reunión');
        $this->avance = ['etapa_id' => $reunion->id, 'confianza' => 0.9, 'motivo' => 'El cliente pidió una reunión.'];
        $this->escribe('quiero una reunión para verlo');

        $caso->refresh();
        $this->assertSame('Nuevo contacto', $caso->etapa->nombre);
        $this->assertSame($reunion->id, $caso->avance['sugerencia']['id_etapa']);
        $this->actingAs($this->admin)->getJson("/crm/casos/{$caso->id}")->assertJsonPath('caso.ia.sugerencia.etapa', 'Reunión');

        // La conversación llega a la IA con quién dijo qué (y con lo que escribió en la cola).
        $pedido = collect(Http::recorded(fn (PeticionHttp $r) => str_contains($r->body(), 'Sigues un caso')))->last()[0]->body();
        $this->assertStringContainsString('CLIENTE: quiero cotizar', $pedido);
        $this->assertStringContainsString('ETAPA ACTUAL', $pedido);

        // Descartar la sugerencia.
        $this->deleteJson("/crm/casos/{$caso->id}/sugerencia")->assertOk()->assertJsonPath('caso.ia.sugerencia', null);

        // Aceptar = moverlo a esa etapa: se borra la sugerencia.
        $this->escribe('entonces el jueves nos reunimos');
        $this->assertNotNull($caso->fresh()->avance['sugerencia']);
        $this->postJson("/crm/casos/{$caso->id}/mover", ['id_etapa' => $reunion->id])->assertOk()->assertJsonPath('caso.ia.sugerencia', null);
    }

    public function test_modo_automatico_mueve_respeta_cierres_y_lo_manual(): void
    {
        $caso = $this->casoEnVentas('automatico');
        $reunion = $this->etapa('Reunión');
        $this->avance = ['etapa_id' => $reunion->id, 'confianza' => 0.9, 'motivo' => 'Pidió una reunión.'];
        $this->escribe('quiero una reunión');

        $caso->refresh();
        $this->assertSame($reunion->id, $caso->id_etapa);
        $this->assertSame('Pidió una reunión.', $caso->avance['movido']['motivo']);
        $this->assertTrue($caso->eventos()->where('tipo', 'etapa')->where('texto', 'like', 'Movido por IA%')->exists());
        $this->actingAs($this->admin)->getJson("/crm/casos/{$caso->id}")
            ->assertJsonPath('caso.ia.movido.deNombre', 'Nuevo contacto')
            ->assertJsonPath('eventos.0.autor', 'IA');

        // Cerrar (Perdido) solo se sugiere si el embudo no permite que la IA cierre casos.
        $perdido = $this->etapa('Perdido');
        $this->avance = ['etapa_id' => $perdido->id, 'confianza' => 0.95, 'motivo' => 'Ya no lo necesita.'];
        $this->escribe('ya no, se arregló todo');
        $this->assertSame($reunion->id, $caso->fresh()->id_etapa);
        $this->assertSame($perdido->id, $caso->fresh()->avance['sugerencia']['id_etapa']);

        // Poca seguridad: nada.
        $this->avance = ['etapa_id' => $this->etapa('Negociación')->id, 'confianza' => 0.5, 'motivo' => 'Quizás.'];
        $this->escribe('mmm lo voy a pensar');
        $this->assertSame($reunion->id, $caso->fresh()->id_etapa);

        // "gracias", "ok", emojis: no consultan a la IA.
        $antes = $this->llamadasIa('avance');
        $this->escribe('ok gracias!! 👍');
        $this->assertSame($antes, $this->llamadasIa('avance'));

        // Una persona lo movió hace un momento: con la conversación de antes, la IA no lo toca…
        $this->postJson("/crm/casos/{$caso->id}/mover", ['id_etapa' => $this->etapa('En atención')->id])->assertOk();
        $this->avance = ['etapa_id' => $reunion->id, 'confianza' => 0.95, 'motivo' => 'Reunión.'];
        $this->travel(5)->seconds();
        app(\App\Services\AvanceIa::class)->evaluar($caso->id, $caso->fresh()->avance['token']);
        $this->assertSame('En atención', $caso->fresh()->etapa->nombre);
        $this->assertSame($antes, $this->llamadasIa('avance'));

        // …pero si la conversación sigue después (se pacta la reunión), sí la evalúa.
        $this->escribe('agendemos la reunión mañana a las 10');
        $this->assertSame('Reunión', $caso->fresh()->etapa->nombre);
    }

    public function test_tras_mover_a_mano_la_ia_sugiere_con_lo_que_se_hablo_despues(): void
    {
        $caso = $this->casoEnVentas('sugerir');
        $this->actingAs($this->admin)->postJson("/crm/casos/{$caso->id}/mover", ['id_etapa' => $this->etapa('En atención')->id])->assertOk();
        $this->travel(1)->minutes();

        $reunion = $this->etapa('Reunión');
        $this->avance = ['etapa_id' => $reunion->id, 'confianza' => 0.95, 'motivo' => 'Aceptó la reunión.'];
        $this->escribe('Hay que pactar una reunión, ¿qué día puedes?', deMi: true);
        $this->escribe('Acepto que la reunión sea mañana a las 10am');

        $this->assertSame($reunion->id, $caso->fresh()->avance['sugerencia']['id_etapa']);
        $this->assertSame('En atención', $caso->fresh()->etapa->nombre);
    }

    public function test_automatico_puede_cerrar_si_se_permite_y_lee_nuestras_respuestas(): void
    {
        $caso = $this->casoEnVentas('automatico', cerrar: true);
        $ganado = $this->etapa('Ganado');
        $this->avance = ['etapa_id' => $ganado->id, 'confianza' => 0.9, 'motivo' => 'Confirmamos el pago.'];
        $this->escribe('Recibimos tu pago, ¡bienvenido!', deMi: true);

        $this->assertSame('ganado', $caso->fresh()->estado);
        $this->assertStringContainsString('NEGOCIO: Recibimos tu pago', collect(Http::recorded(fn (PeticionHttp $r) => str_contains($r->body(), 'Sigues un caso')))->last()[0]->body());
    }

    public function test_sin_respuestas_ni_modo_no_se_consulta(): void
    {
        $caso = $this->casoEnVentas('automatico', respuestas: false);
        $this->escribe('Te agendo el jueves a las 3', deMi: true);
        $this->assertSame(0, $this->llamadasIa('avance'));
        $this->assertNull($caso->fresh()->avance);

        $this->ventas->update(['avance' => ['modo' => 'apagado']]);
        $this->escribe('quiero una reunión');
        $this->assertSame(0, $this->llamadasIa('avance'));
    }

    public function test_mensajes_automaticos_al_entrar_a_una_etapa(): void
    {
        $nuevo = $this->etapa('Nuevo contacto');
        $nuevo->update(['acciones' => [
            ['tipo' => 'mensaje', 'texto' => 'Hola {nombre}, recibimos tu consulta. Tu caso es {caso}.', 'minutos' => 0, 'activo' => true],
            ['tipo' => 'mensaje', 'texto' => 'Apagado', 'minutos' => 0, 'activo' => false],
        ]]);
        $caso = $this->casoEnVentas('automatico');

        $this->assertSame(['Hola Carla, recibimos tu consulta. Tu caso es VEN-0001.'], $this->envios());
        $this->assertTrue($caso->eventos()->where('tipo', 'automatizacion')->exists());

        // Nuestro mensaje automático vuelve por el webhook: la IA no lo evalúa.
        $this->escribe('Hola Carla, recibimos tu consulta. Tu caso es VEN-0001.', deMi: true);
        $this->assertSame(0, $this->llamadasIa('avance'));

        // Si el caso ya salió de la etapa (o salió y volvió), un mensaje programado no se envía.
        $this->actingAs($this->admin)->postJson("/crm/casos/{$caso->id}/mover", ['id_etapa' => $this->etapa('En atención')->id])->assertOk();
        (new EnviarMensajeEtapa($caso->id, $nuevo->id, 0, now()->subHour()->toIso8601String()))->handle(app(\App\Services\EvolutionApi::class), app(\App\Services\Crm::class), app(\App\Services\AvanceAutomatico::class));
        $this->assertCount(1, $this->envios());
    }

    public function test_el_editor_guarda_criterios_mensajes_y_avance(): void
    {
        $etapas = $this->ventas->etapas->map(fn ($e) => ['id' => $e->id, 'nombre' => $e->nombre, 'color' => $e->color, 'tipo' => $e->tipo])->all();
        $etapas[3]['criterio'] = 'El cliente pide o acepta una reunión';
        $etapas[3]['mensajes'] = [['texto' => 'Te esperamos, {nombre}', 'minutos' => 30, 'activo' => true]];

        $this->actingAs($this->admin)->put("/crm/embudos/{$this->ventas->id}", [
            'nombre' => 'Ventas', 'prefijo' => 'VEN', 'color' => 'verde', 'etapas' => $etapas,
            'avance' => ['modo' => 'sugerir', 'cerrar' => false, 'respuestas' => false],
        ])->assertSessionHasNoErrors();

        $reunion = $this->ventas->etapas()->where('nombre', 'Reunión')->first();
        $this->assertSame('El cliente pide o acepta una reunión', $reunion->criterio);
        $this->assertSame([['texto' => 'Te esperamos, {nombre}', 'minutos' => 30, 'activo' => true]], $reunion->mensajes());
        $this->assertSame(['modo' => 'sugerir', 'cerrar' => false, 'respuestas' => false], $this->ventas->fresh()->avanceIa());

        $this->get("/crm?embudo={$this->ventas->id}")->assertInertia(fn ($p) => $p
            ->where('config.embudo.avance.modo', 'sugerir')
            ->where('config.embudo.etapas.3.criterio', 'El cliente pide o acepta una reunión')
            ->where('config.embudo.etapas.3.mensajes.0.minutos', 30));

        // Un mensaje sin texto no se guarda.
        $etapas[3]['mensajes'] = [['texto' => '', 'minutos' => 0]];
        $this->put("/crm/embudos/{$this->ventas->id}", ['nombre' => 'Ventas', 'prefijo' => 'VEN', 'color' => 'verde', 'etapas' => $etapas])
            ->assertSessionHasErrors('etapas.3.mensajes.0.texto');
    }

    public function test_la_ia_escribe_o_mejora_el_mensaje_de_una_etapa(): void
    {
        $url = "/crm/embudos/{$this->ventas->id}/mensaje-ia";
        $datos = ['etapa' => 'Propuesta enviada', 'tipo' => 'abierta', 'criterio' => 'Se envió la cotización', 'minutos' => 60];

        // Sin texto la escribe; con texto propone otra versión (se quitan las comillas que envuelven).
        $this->postJson($url, $datos)->assertOk()->assertJson(['texto' => 'Hola {nombre}, ya tenemos tu propuesta lista.']);
        $this->postJson($url, $datos + ['texto' => 'te mande la propuesta'])->assertOk()->assertJsonStructure(['texto']);
        $this->assertTrue(Http::recorded(fn (PeticionHttp $r) => str_contains($r->body(), 'te mande la propuesta') && str_contains($r->body(), '60 minutos'))->isNotEmpty());

        // No guarda nada en la etapa.
        $this->assertSame([], $this->ventas->etapas()->where('nombre', 'Propuesta enviada')->first()->mensajes());

        $this->postJson($url, ['etapa' => 'X', 'tipo' => 'rara'])->assertUnprocessable();

        // Otra cuenta no puede usar este embudo; sin clave de Gemini, avisa.
        $this->actingAs(User::factory()->create())->postJson($url, $datos)->assertNotFound();
        config(['services.gemini.key' => '']);
        $this->actingAs($this->admin)->postJson($url, $datos)->assertUnprocessable()->assertJsonStructure(['error']);
    }

    private function regla(string $etapa, array $mover, array $mensajes = []): void
    {
        $this->etapa($etapa)->update(['acciones' => [
            ...array_map(fn ($t) => ['tipo' => 'mensaje', 'texto' => $t, 'minutos' => 0, 'activo' => true], $mensajes),
            $mover + ['tipo' => 'mover', 'activo' => true, 'minutos' => 0, 'destino' => 'siguiente'],
        ]]);
    }

    public function test_pasa_a_la_siguiente_etapa_al_entrar(): void
    {
        $this->regla('Nuevo contacto', ['cuando' => 'entrar']);
        $caso = $this->casoEnVentas('apagado');

        $this->assertSame('En atención', $caso->fresh()->etapa->nombre);
        $this->assertTrue($caso->eventos()->where('tipo', 'automatizacion')->where('texto', 'like', 'Avance automático: «Nuevo contacto» → «En atención»%')->exists());
    }

    public function test_pasa_a_la_etapa_elegida_despues_de_los_mensajes(): void
    {
        $this->regla('Nuevo contacto', ['cuando' => 'mensajes', 'destino' => (string) $this->etapa('Reunión')->id], ['Hola {nombre}', 'Te escribe un asesor']);
        $caso = $this->casoEnVentas('apagado');

        $this->assertSame(['Hola Carla', 'Te escribe un asesor'], $this->envios());
        $this->assertSame('Reunión', $caso->fresh()->etapa->nombre);
    }

    public function test_pasa_de_etapa_cuando_el_cliente_responde(): void
    {
        $this->regla('En atención', ['cuando' => 'respuesta']);
        $caso = $this->casoEnVentas('apagado');
        $this->actingAs($this->admin)->postJson("/crm/casos/{$caso->id}/mover", ['id_etapa' => $this->etapa('En atención')->id])->assertOk();

        // Nuestros mensajes no cuentan; el del cliente sí.
        $this->escribe('Te paso la info', deMi: true);
        $this->assertSame('En atención', $caso->fresh()->etapa->nombre);
        $this->escribe('ok, la reviso');
        $this->assertSame('Propuesta enviada', $caso->fresh()->etapa->nombre);
    }

    public function test_un_bucle_entre_etapas_se_detiene(): void
    {
        $this->regla('Nuevo contacto', ['cuando' => 'entrar']);
        $this->regla('En atención', ['cuando' => 'entrar', 'destino' => (string) $this->etapa('Nuevo contacto')->id]);
        $caso = $this->casoEnVentas('apagado');

        $this->assertSame(5, $caso->eventos()->where('tipo', 'automatizacion')->where('texto', 'like', 'Avance automático%')->count());
        $this->assertTrue($caso->eventos()->where('texto', 'like', 'Se detuvo el avance automático%')->exists());
    }

    public function test_el_editor_guarda_la_regla_de_pasar_de_etapa(): void
    {
        $etapas = $this->ventas->etapas->map(fn ($e) => ['id' => $e->id, 'nombre' => $e->nombre, 'color' => $e->color, 'tipo' => $e->tipo])->all();
        $etapas[2]['mover'] = ['activo' => true, 'cuando' => 'respuesta', 'minutos' => 30, 'destino' => (string) $etapas[4]['id']];
        $datos = ['nombre' => 'Ventas', 'prefijo' => 'VEN', 'color' => 'verde'];

        $this->actingAs($this->admin)->put("/crm/embudos/{$this->ventas->id}", $datos + ['etapas' => $etapas])->assertSessionHasNoErrors();
        // "Cuando responda" no lleva espera.
        $this->assertSame(['activo' => true, 'cuando' => 'respuesta', 'minutos' => 0, 'destino' => (string) $etapas[4]['id']], $this->etapa('Propuesta enviada')->fresh()->mover());
        $this->get("/crm?embudo={$this->ventas->id}")->assertInertia(fn ($p) => $p->where('config.embudo.etapas.2.mover.cuando', 'respuesta'));

        // A sí misma o a una etapa de otro lado: no.
        $etapas[2]['mover']['destino'] = (string) $etapas[2]['id'];
        $this->put("/crm/embudos/{$this->ventas->id}", $datos + ['etapas' => $etapas])->assertSessionHasErrors('etapas');
        $etapas[2]['mover']['destino'] = '999999';
        $this->put("/crm/embudos/{$this->ventas->id}", $datos + ['etapas' => $etapas])->assertSessionHasErrors('etapas');
        $etapas[2]['mover'] = ['activo' => true, 'cuando' => 'nunca', 'destino' => 'siguiente'];
        $this->put("/crm/embudos/{$this->ventas->id}", $datos + ['etapas' => $etapas])->assertSessionHasErrors('etapas.2.mover.cuando');
    }
}
