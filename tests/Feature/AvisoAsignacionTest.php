<?php

namespace Tests\Feature;

use App\Models\Dispositivos;
use App\Models\Embudo;
use App\Models\Rol;
use App\Models\User;
use App\Notifications\AsignacionRecibida;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as PeticionHttp;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** Aviso por correo y WhatsApp a quien le derivan un chat o le asignan un caso. */
class AvisoAsignacionTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $vendedor;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.whatsapp.url' => 'http://api.test']);
        Http::fake(['*' => Http::response(['key' => ['id' => 'X1']])]);
        Notification::fake();

        // Número de la plataforma (super admin): desde aquí salen los avisos por WhatsApp.
        $super = User::factory()->create();
        $super->forceFill(['es_super_admin' => true])->save();
        Dispositivos::create(['instancia' => 'plataforma', 'id_usuario' => $super->id, 'estado' => 'A']);

        $this->admin = User::factory()->create(['name' => 'Ana']);
        $numero = Dispositivos::create(['instancia' => 'inst1', 'id_usuario' => $this->admin->id, 'estado' => 'A']);

        $rol = Rol::create(['id_cuenta' => $this->admin->id, 'nombre' => 'Ventas', 'permisos' => ['crm.ver', 'chats.todos']]);
        $this->vendedor = User::factory()->create(['name' => 'Luis', 'telefono' => '51987654321']);
        $this->vendedor->forceFill(['id_cuenta' => $this->admin->id, 'id_rol' => $rol->id])->save();
        $this->vendedor->dispositivosAsignados()->attach($numero->id);
    }

    private function whatsapps(): array
    {
        return Http::recorded(fn (PeticionHttp $r) => str_contains($r->url(), '/message/sendText/plataforma'))
            ->map(fn ($p) => $p[0]->data())->values()->all();
    }

    public function test_derivar_un_chat_avisa_por_correo_y_whatsapp(): void
    {
        $this->actingAs($this->admin)->postJson('/chat/inst1/derivar', ['jid' => '51911222333@s.whatsapp.net', 'id_usuario' => $this->vendedor->id, 'nota' => 'Quiere precios'])->assertOk();

        Notification::assertSentTo($this->vendedor, AsignacionRecibida::class, function ($n) {
            $correo = $n->toMail($this->vendedor);

            return $n->aviso['tipo'] === 'chat' && $correo->subject === 'Te derivaron un chat: +51911222333'
                && str_contains($correo->actionUrl, 'instancia=inst1');
        });
        $envios = $this->whatsapps();
        $this->assertCount(1, $envios);
        $this->assertSame('51987654321', $envios[0]['number']);
        $this->assertStringContainsString('Ana te derivó el chat con *+51911222333*', $envios[0]['text']);
        $this->assertStringContainsString('Nota: Quiere precios', $envios[0]['text']);
        $this->assertSame('asignacion', DB::table('notificaciones_whatsapp')->value('tipo'));

        // Volver a derivarle el mismo chat no repite el aviso; derivárselo a uno mismo, tampoco avisa.
        $this->postJson('/chat/inst1/derivar', ['jid' => '51911222333@s.whatsapp.net', 'id_usuario' => $this->vendedor->id])->assertOk();
        $this->postJson('/chat/inst1/derivar', ['jid' => '51911222333@s.whatsapp.net', 'id_usuario' => $this->admin->id])->assertOk();
        Notification::assertSentTimes(AsignacionRecibida::class, 1);
    }

    public function test_asignar_un_caso_con_chat_manda_un_solo_aviso(): void
    {
        $this->actingAs($this->admin)->post('/crm/embudos', ['plantilla' => 'ventas']);
        $embudo = Embudo::sole();
        $id = $this->postJson('/crm/casos', ['id_embudo' => $embudo->id, 'titulo' => 'Cotización web', 'instancia' => 'inst1', 'jid' => '777@lid', 'nombre' => 'Rosa'])->json('caso.id');

        $this->patchJson("/crm/casos/{$id}", ['id_asignado' => $this->vendedor->id])->assertOk();

        // El chat también se derivó, pero llega un solo aviso: el del caso, con enlace al caso.
        Notification::assertSentTimes(AsignacionRecibida::class, 1);
        Notification::assertSentTo($this->vendedor, AsignacionRecibida::class, fn ($n) => $n->aviso['tipo'] === 'caso'
            && $n->aviso['codigo'] === 'VEN-0001' && $n->aviso['contacto'] === 'Rosa' && str_contains($n->aviso['url'], "caso={$id}"));
        $this->assertCount(1, $this->whatsapps());
        $this->assertStringContainsString('Ana te asignó el caso *VEN-0001 · Cotización web* (Rosa)', $this->whatsapps()[0]['text']);

        // El enlace abre el detalle del caso.
        $this->actingAs($this->vendedor)->get("/crm?embudo={$embudo->id}&caso={$id}")->assertInertia(fn ($p) => $p->where('abrirCaso', $id));
    }

    public function test_sin_celular_solo_correo_y_no_a_desactivados(): void
    {
        $this->vendedor->update(['telefono' => null]);
        $this->actingAs($this->admin)->postJson('/chat/inst1/derivar', ['jid' => '1@lid', 'id_usuario' => $this->vendedor->id])->assertOk();
        Notification::assertSentTo($this->vendedor, AsignacionRecibida::class);
        $this->assertSame([], $this->whatsapps());

        $this->vendedor->forceFill(['estado' => 'I'])->save();
        $this->postJson('/chat/inst1/derivar', ['jid' => '2@lid', 'id_usuario' => $this->vendedor->id]);
        Notification::assertSentTimes(AsignacionRecibida::class, 1);
    }

    public function test_el_celular_se_pide_al_aceptar_la_invitacion_y_se_cambia_en_el_perfil(): void
    {
        $token = str_repeat('a', 64);
        $nuevo = User::factory()->create(['telefono' => null]);
        $nuevo->forceFill(['id_cuenta' => $this->admin->id, 'token_invitacion' => hash('sha256', $token), 'invitacion_expira' => now()->addDay()])->save();

        $this->post("/invitacion/{$token}", ['password' => 'Clave-segura-123', 'password_confirmation' => 'Clave-segura-123', 'telefono' => 'abc'])
            ->assertSessionHasErrors('telefono');
        $this->post("/invitacion/{$token}", ['password' => 'Clave-segura-123', 'password_confirmation' => 'Clave-segura-123', 'telefono' => '987 654 000'])
            ->assertSessionHasNoErrors();
        $this->assertSame('51987654000', $nuevo->fresh()->telefono);

        $this->actingAs($nuevo->fresh())->patch('/profile', ['name' => 'Nuevo', 'email' => $nuevo->email, 'telefono' => '+51 999 111 222'])->assertSessionHasNoErrors();
        $this->assertSame('51999111222', $nuevo->fresh()->telefono);
        $this->patch('/profile', ['name' => 'Nuevo', 'email' => $nuevo->email, 'telefono' => ''])->assertSessionHasNoErrors();
        $this->assertNull($nuevo->fresh()->telefono);
    }
}
