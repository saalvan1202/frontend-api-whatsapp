<?php

namespace Tests\Feature;

use App\Models\Caso;
use App\Models\ChatAsignacion;
use App\Models\ChatLectura;
use App\Models\CrmAjuste;
use App\Models\Dispositivos;
use App\Models\Embudo;
use App\Models\Rol;
use App\Models\SuscripcionPush;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Coordinador de entrada (recibe los casos nuevos y los deriva) y notificaciones (campanita, push, pendientes). */
class CoordinadorNotificacionesTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $coordinador;

    private User $vendedor;

    private Embudo $ventas;

    private Embudo $soporte;

    private array $respuestaIa = ['embudo_id' => 0, 'confianza' => 0.2, 'motivo' => 'No queda claro.'];

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'services.whatsapp.webhook_secret' => 'secreto',
            'services.whatsapp.url' => 'http://api.test',
            'services.gemini.key' => 'clave-prueba',
            'services.webpush.public_key' => null,
            'services.webpush.private_key' => null,
        ]);
        Http::fake([
            'generativelanguage.googleapis.com/*' => fn () => Http::response(['candidates' => [['content' => ['parts' => [['text' => json_encode($this->respuestaIa)]]]]]]),
            '*' => Http::response([]),
        ]);

        $this->admin = User::factory()->create();
        Dispositivos::create(['instancia' => 'inst1', 'id_usuario' => $this->admin->id, 'estado' => 'A']);
        $this->actingAs($this->admin)->post('/crm/embudos', ['plantilla' => 'ventas']);
        $this->actingAs($this->admin)->post('/crm/embudos', ['plantilla' => 'soporte']);
        [$this->ventas, $this->soporte] = Embudo::orderBy('id')->get()->all();
        Embudo::query()->update(['entrada' => null]);

        // Colaboradores sin permisos de CRM en su área.
        $rol = Rol::create(['id_cuenta' => $this->admin->id, 'nombre' => 'Atención', 'permisos' => ['chats.responder']]);
        $this->coordinador = User::factory()->create(['name' => 'Coco']);
        $this->vendedor = User::factory()->create(['name' => 'Vero']);
        foreach ([$this->coordinador, $this->vendedor] as $u) {
            $u->forceFill(['id_cuenta' => $this->admin->id, 'id_rol' => $rol->id])->save();
        }

        CrmAjuste::create(['id_cuenta' => $this->admin->id, 'cola_activa' => true, 'ia_activa' => true]);
    }

    private function escribe(string $texto, bool $deMi = false, string $jid = '51999000111@s.whatsapp.net'): void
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

    private function configurar(array $datos): void
    {
        $this->actingAs($this->admin)->patch('/crm/ajustes', ['cola_activa' => true, 'ia_activa' => true] + $datos)->assertSessionHasNoErrors();
    }

    private function tipos(User $u): array
    {
        return $u->fresh()->notifications()->get()->pluck('data.tipo')->all();
    }

    public function test_el_caso_nuevo_va_al_coordinador_con_su_chat_y_le_avisa(): void
    {
        $this->configurar(['id_coordinador' => $this->coordinador->id]);

        $this->escribe('Hola, buenas');
        $caso = Caso::sole();
        $this->assertSame('cola', $caso->estado);
        $this->assertSame($this->coordinador->id, $caso->id_asignado);
        // El chat también es suyo (puede responder aunque no vea todos los chats).
        $this->assertSame($this->coordinador->id, ChatAsignacion::where('instancia', 'inst1')->value('id_asignado'));
        $this->assertSame(['caso_nuevo'], $this->tipos($this->coordinador));
        $this->assertStringContainsString('Hola, buenas', $this->coordinador->notifications()->first()->data['texto']);
        $this->assertSame([], $this->tipos($this->admin));

        // Por ser coordinador ve la cola y gestiona casos aunque su área no lo tenga.
        $this->assertTrue($this->coordinador->fresh()->tienePermiso('crm.todos'));
        $this->assertTrue($this->coordinador->fresh()->tienePermiso('crm.gestionar'));
        $this->assertFalse($this->vendedor->fresh()->tienePermiso('crm.todos'));
        $this->actingAs($this->coordinador->fresh())->get('/crm?embudo=cola')->assertOk()
            ->assertInertia(fn ($p) => $p->where('vista', 'cola')->has('casos', 1));

        // Campanita.
        $this->actingAs($this->coordinador->fresh())->getJson('/notificaciones')
            ->assertJsonPath('noLeidas', 1)
            ->assertJsonPath('lista.0.tipo', 'caso_nuevo');
    }

    public function test_sin_coordinador_avisa_al_admin(): void
    {
        $this->escribe('Hola');
        $this->assertNull(Caso::sole()->id_asignado);
        $this->assertSame(['caso_nuevo'], $this->tipos($this->admin));
    }

    public function test_modo_sugerir_propone_al_responsable_y_el_coordinador_decide(): void
    {
        $this->configurar(['id_coordinador' => $this->coordinador->id, 'derivacion' => 'sugerir']);
        $this->ventas->update(['id_responsable' => $this->vendedor->id]);

        $this->respuestaIa = ['embudo_id' => $this->ventas->id, 'confianza' => 0.9, 'motivo' => 'Quiere comprar.', 'asunto' => 'Compra', 'resumen' => 'Quiere comprar.'];
        $this->escribe('quiero comprar el plan');
        $caso = Caso::sole();
        $this->assertSame('abierto', $caso->estado);
        $this->assertSame($this->coordinador->id, $caso->id_asignado); // sigue con el coordinador
        $this->assertSame($this->vendedor->id, $caso->clasificacion['derivar']['id']);
        $this->assertContains('derivar', $this->tipos($this->coordinador));

        $coordinador = $this->coordinador->fresh();
        $this->actingAs($coordinador)->getJson("/crm/casos/{$caso->id}")->assertJsonPath('caso.ia.derivar.nombre', $this->vendedor->nombreCompleto());

        // Acepta: se cambia el responsable y la sugerencia desaparece.
        $this->actingAs($coordinador)->patchJson("/crm/casos/{$caso->id}", ['id_asignado' => $this->vendedor->id])
            ->assertOk()->assertJsonPath('caso.ia.derivar', null);
        $this->assertSame($this->vendedor->id, $caso->fresh()->id_asignado);
        $this->assertContains('asignacion', $this->tipos($this->vendedor));
    }

    public function test_descartar_la_sugerencia_lo_deja_con_el_coordinador(): void
    {
        $this->configurar(['id_coordinador' => $this->coordinador->id, 'derivacion' => 'sugerir']);
        $this->ventas->update(['id_responsable' => $this->vendedor->id]);
        $this->respuestaIa = ['embudo_id' => $this->ventas->id, 'confianza' => 0.9, 'motivo' => 'Quiere comprar.'];
        $this->escribe('quiero comprar');
        $caso = Caso::sole();

        $this->actingAs($this->vendedor->fresh())->deleteJson("/crm/casos/{$caso->id}/derivacion")->assertStatus(404); // no lo ve
        $this->actingAs($this->coordinador->fresh())->deleteJson("/crm/casos/{$caso->id}/derivacion")->assertOk()->assertJsonPath('caso.ia.derivar', null);
        $this->assertSame($this->coordinador->id, $caso->fresh()->id_asignado);
    }

    public function test_modo_automatico_deriva_solo_al_responsable(): void
    {
        $this->configurar(['id_coordinador' => $this->coordinador->id, 'derivacion' => 'automatico']);
        $this->ventas->update(['id_responsable' => $this->vendedor->id]);

        $this->respuestaIa = ['embudo_id' => $this->ventas->id, 'confianza' => 0.9, 'motivo' => 'Quiere comprar.'];
        $this->escribe('quiero comprar');
        $caso = Caso::sole();
        $this->assertSame($this->vendedor->id, $caso->id_asignado);
        $this->assertSame($this->vendedor->id, ChatAsignacion::where('instancia', 'inst1')->value('id_asignado'));
        $this->assertContains('asignacion', $this->tipos($this->vendedor));
        $this->assertContains('derivado', $this->tipos($this->coordinador));
    }

    public function test_embudo_sin_responsable_es_para_el_coordinador(): void
    {
        $this->configurar(['id_coordinador' => $this->coordinador->id, 'derivacion' => 'automatico']);
        $this->respuestaIa = ['embudo_id' => $this->soporte->id, 'confianza' => 0.9, 'motivo' => 'Tiene una falla.'];
        $this->escribe('no me funciona el equipo');

        $this->assertSame($this->coordinador->id, Caso::sole()->id_asignado);
        $this->assertContains('para_ti', $this->tipos($this->coordinador));
    }

    public function test_solo_personas_del_equipo_como_coordinador_o_responsable(): void
    {
        $ajeno = User::factory()->create();
        $this->actingAs($this->admin)->patch('/crm/ajustes', ['cola_activa' => true, 'ia_activa' => true, 'id_coordinador' => $ajeno->id])
            ->assertSessionHasErrors('id_coordinador');
        $this->actingAs($this->admin)->patch('/crm/ajustes', ['cola_activa' => true, 'ia_activa' => true, 'derivacion' => 'otra'])
            ->assertSessionHasErrors('derivacion');
        $this->actingAs($this->vendedor->fresh())->patch('/crm/ajustes', ['cola_activa' => true, 'ia_activa' => true])->assertForbidden();
    }

    public function test_avisa_los_pendientes_sin_respuesta_y_en_cola(): void
    {
        $this->configurar(['id_coordinador' => $this->coordinador->id, 'minutos_pendiente' => 30]);
        $this->escribe('Hola, necesito ayuda');
        $caso = Caso::sole();
        $this->assertNotNull(ChatLectura::sole()->esperando_desde);

        // Antes de los 30 minutos no avisa.
        $this->artisan('crm:avisar-pendientes')->assertOk();
        $this->assertNotContains('pendiente', $this->tipos($this->coordinador));

        $this->travel(31)->minutes();
        $this->artisan('crm:avisar-pendientes')->assertOk();
        $this->assertSame(1, collect($this->tipos($this->coordinador))->filter(fn ($t) => $t === 'pendiente')->count());
        $this->assertStringContainsString('Sin responder', $this->coordinador->notifications()->first()->data['titulo']);

        // En la siguiente vuelta (5 min después) no repite; a los 30 min sí; máximo 3.
        $this->travel(5)->minutes();
        $this->artisan('crm:avisar-pendientes');
        foreach (range(1, 4) as $_) {
            $this->travel(31)->minutes();
            $this->artisan('crm:avisar-pendientes');
        }
        $this->assertSame(3, collect($this->tipos($this->coordinador))->filter(fn ($t) => $t === 'pendiente')->count());

        // Respondimos: ya no espera respuesta; abrir el chat no basta.
        $this->escribe('Hola Carla, te ayudo', deMi: true);
        $this->assertNull(ChatLectura::sole()->esperando_desde);
        $this->assertSame('cola', $caso->fresh()->estado);
    }

    public function test_abrir_el_chat_no_borra_la_espera_y_cero_minutos_no_avisa(): void
    {
        $this->configurar(['minutos_pendiente' => 0]);
        $this->escribe('Hola');
        ChatLectura::leido('inst1', ChatLectura::sole()->jid);
        $this->assertNotNull(ChatLectura::sole()->esperando_desde);

        $this->travel(2)->hours();
        $this->artisan('crm:avisar-pendientes');
        $this->assertNotContains('pendiente', $this->tipos($this->admin));
    }

    public function test_suscripcion_push_y_marcar_leidas(): void
    {
        $sub = ['endpoint' => 'https://fcm.googleapis.com/fcm/send/abc', 'keys' => ['p256dh' => 'BPclave', 'auth' => 'secreto']];
        $this->actingAs($this->vendedor)->postJson('/notificaciones/push', $sub)->assertOk();
        // El mismo navegador con otra persona conectada: pasa a ser de ella.
        $this->actingAs($this->coordinador)->postJson('/notificaciones/push', $sub)->assertOk();
        $this->assertSame($this->coordinador->id, SuscripcionPush::sole()->id_usuario);
        $this->actingAs($this->coordinador)->postJson('/notificaciones/push', ['endpoint' => 'http://inseguro.test', 'keys' => $sub['keys']])->assertUnprocessable();

        // Sin claves VAPID no se intenta enviar (y la campanita igual recibe).
        $this->escribe('Hola');
        $this->assertSame(1, $this->admin->fresh()->unreadNotifications()->count());
        $id = $this->admin->notifications()->first()->id;
        $this->actingAs($this->coordinador)->postJson("/notificaciones/{$id}/leer")->assertNotFound(); // no es suya
        $this->actingAs($this->admin)->postJson("/notificaciones/{$id}/leer")->assertNoContent();
        $this->assertSame(0, $this->admin->fresh()->unreadNotifications()->count());

        $this->actingAs($this->coordinador)->deleteJson('/notificaciones/push', ['endpoint' => $sub['endpoint']])->assertNoContent();
        $this->assertSame(0, SuscripcionPush::count());
    }
}
