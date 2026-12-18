<?php

namespace Tests\Feature;

use App\Models\Caso;
use App\Models\ChatAsignacion;
use App\Models\Contacto;
use App\Models\Dispositivos;
use App\Models\Rol;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Módulo Contactos: lista con búsqueda/filtros, quién ve qué, ficha y edición. */
class ContactosModuloTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create();
        Dispositivos::create(['instancia' => 'inst1', 'id_usuario' => $this->admin->id, 'estado' => 'A']);
    }

    private function contacto(string $telefono, ?string $nombre, array $extra = []): Contacto
    {
        return Contacto::create(['id_cuenta' => $this->admin->id, 'jid' => "{$telefono}@s.whatsapp.net", 'telefono' => $telefono, 'nombre' => $nombre] + $extra);
    }

    private function colaborador(array $permisos): User
    {
        $rol = Rol::create(['id_cuenta' => $this->admin->id, 'nombre' => 'Ventas', 'permisos' => $permisos]);
        $u = User::factory()->create();
        $u->forceFill(['id_cuenta' => $this->admin->id, 'id_rol' => $rol->id])->save();
        $u->dispositivosAsignados()->attach(Dispositivos::where('instancia', 'inst1')->value('id'));

        return $u->fresh();
    }

    public function test_lista_busca_y_filtra(): void
    {
        $ana = $this->contacto('51911111111', 'Ana Torres', ['correo' => 'ana@x.com', 'ultimo_mensaje_en' => now()]);
        $this->contacto('51922222222', null, ['ultimo_mensaje_en' => now()->subDay()]);
        Caso::create(['id_cuenta' => $this->admin->id, 'numero' => 1, 'id_contacto' => $ana->id, 'titulo' => 'Web', 'estado' => 'abierto']);
        Contacto::create(['id_cuenta' => User::factory()->create()->id, 'jid' => 'x@s.whatsapp.net', 'nombre' => 'De otra cuenta']);

        $this->actingAs($this->admin)->get('/contactos')->assertOk()->assertInertia(fn (Assert $p) => $p
            ->component('Contactos')
            ->where('totalCuenta', 2)
            ->where('contactos.datos.0.nombre', 'Ana Torres')
            ->where('contactos.datos.0.totalCasos', 1)
            ->where('contactos.datos.0.casoAbierto.id', fn ($id) => $id !== null));

        $this->get('/contactos?q=2222')->assertInertia(fn (Assert $p) => $p->has('contactos.datos', 1)->where('contactos.datos.0.telefono', '51922222222'));
        $this->get('/contactos?q=ana@')->assertInertia(fn (Assert $p) => $p->has('contactos.datos', 1));
        $this->get('/contactos?filtro=sin_nombre')->assertInertia(fn (Assert $p) => $p->has('contactos.datos', 1)->where('contactos.datos.0.nombre', null));
        $this->get('/contactos?filtro=abierto')->assertInertia(fn (Assert $p) => $p->has('contactos.datos', 1)->where('contactos.datos.0.nombre', 'Ana Torres'));
        $this->get('/contactos?filtro=sin_casos')->assertInertia(fn (Assert $p) => $p->has('contactos.datos', 1));
    }

    public function test_colaborador_ve_solo_los_suyos(): void
    {
        $suyo = $this->contacto('51911111111', 'De su caso');
        $chat = $this->contacto('51933333333', 'De su chat');
        $this->contacto('51922222222', 'Ajeno');

        $colab = $this->colaborador(['contactos.ver']);
        Caso::create(['id_cuenta' => $this->admin->id, 'numero' => 1, 'id_contacto' => $suyo->id, 'titulo' => 'Web', 'estado' => 'abierto', 'id_asignado' => $colab->id]);
        ChatAsignacion::create(['id_cuenta' => $this->admin->id, 'instancia' => 'inst1', 'jid' => $chat->jid, 'id_asignado' => $colab->id, 'estado' => 'abierto']);

        $this->actingAs($colab)->get('/contactos')->assertOk()->assertInertia(fn (Assert $p) => $p->where('totalCuenta', 2));
        $ajeno = Contacto::where('nombre', 'Ajeno')->first();
        $this->getJson("/contactos/{$ajeno->id}")->assertNotFound();
        $this->getJson("/contactos/{$suyo->id}")->assertOk()->assertJsonCount(1, 'casos');

        // Sin "Ver contactos" no entra.
        $this->actingAs($this->colaborador([]))->get('/contactos')->assertForbidden();
    }

    public function test_ficha_y_edicion(): void
    {
        $c = $this->contacto('51911111111', 'Ana');

        $res = $this->actingAs($this->admin)->patchJson("/contactos/{$c->id}", ['nombre' => 'Ana Torres', 'telefono' => '+51 944 444 444', 'correo' => 'ana@x.com'])->assertOk();
        $this->assertSame('Ana Torres', $res->json('contacto.nombre'));
        $this->assertSame('51944444444', $res->json('contacto.telefono'));
        $this->assertTrue($res->json('contacto.nombreEditado'));

        $this->contacto('51955555555', 'Otro');
        $this->patchJson("/contactos/{$c->id}", ['nombre' => 'Ana', 'telefono' => '51955555555'])->assertUnprocessable()->assertJsonValidationErrors('telefono');
        $this->patchJson("/contactos/{$c->id}", ['correo' => 'no-es-correo'])->assertUnprocessable();

        // Otra cuenta no lo ve.
        $this->actingAs(User::factory()->create())->getJson("/contactos/{$c->id}")->assertNotFound();
    }
}
