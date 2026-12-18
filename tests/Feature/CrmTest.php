<?php

namespace Tests\Feature;

use App\Models\Caso;
use App\Models\ChatAsignacion;
use App\Models\Contacto;
use App\Models\Dispositivos;
use App\Models\Embudo;
use App\Models\Rol;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CrmTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
        $this->admin = User::factory()->create(['name' => 'Admin']);
    }

    private function colaborador(array $permisos): User
    {
        $rol = Rol::create(['id_cuenta' => $this->admin->id, 'nombre' => 'Ventas', 'permisos' => $permisos]);
        $u = User::factory()->create(['name' => 'Colab']);
        $u->forceFill(['id_cuenta' => $this->admin->id, 'id_rol' => $rol->id])->save();

        return $u->fresh();
    }

    private function embudoVentas(): Embudo
    {
        $this->actingAs($this->admin)->post('/crm/embudos', ['plantilla' => 'ventas'])->assertSessionHasNoErrors();
        // La dirección antigua de la configuración lleva a la nueva.
        $this->get('/crm/embudos')->assertRedirect('/crm/configuracion');
        $this->get('/crm/configuracion')->assertOk();

        return Embudo::with('etapas')->latest('id')->firstOrFail();
    }

    private function crearCaso(User $u, Embudo $e, array $extra = [])
    {
        return $this->actingAs($u)->postJson('/crm/casos', array_merge(['id_embudo' => $e->id, 'titulo' => 'Cotización web', 'telefono' => '999 888 777', 'nombre' => 'Luis'], $extra));
    }

    public function test_embudo_desde_plantilla_y_edicion(): void
    {
        $e = $this->embudoVentas();
        $this->assertSame(['Nuevo contacto', 'En atención', 'Propuesta enviada', 'Reunión', 'Negociación', 'Ganado', 'Perdido'], $e->etapas->pluck('nombre')->all());
        $this->assertCount(2, $e->campos);

        // Reordena, renombra, quita "Negociación" y agrega un campo numérico.
        $etapas = $e->etapas->reject(fn ($x) => $x->nombre === 'Negociación')->map(fn ($x) => ['id' => $x->id, 'nombre' => $x->nombre, 'color' => $x->color, 'tipo' => $x->tipo])->values()->all();
        $etapas[0]['nombre'] = 'Saludo';
        $campos = array_merge($e->campos, [['nombre' => 'Presupuesto (S/)', 'tipo' => 'numero', 'opciones' => []]]);

        $this->put("/crm/embudos/{$e->id}", ['nombre' => 'Ventas web', 'prefijo' => 'vw', 'color' => 'verde', 'etapas' => $etapas, 'campos' => $campos])->assertSessionHasNoErrors();
        $e->refresh()->load('etapas');
        $this->assertSame('Saludo', $e->etapas->first()->nombre);
        $this->assertCount(6, $e->etapas);
        $this->assertSame('presupuesto_s', $e->campos[2]['clave']);
        $this->assertSame('VW', $e->prefijo);

        // Sin etapa abierta: error.
        $soloFinales = array_map(fn ($x) => ['tipo' => 'ganada'] + $x, $etapas);
        $this->put("/crm/embudos/{$e->id}", ['nombre' => 'X', 'prefijo' => 'X', 'color' => 'verde', 'etapas' => $soloFinales])->assertSessionHasErrors('etapas');
    }

    public function test_no_se_quita_una_etapa_con_casos(): void
    {
        $e = $this->embudoVentas();
        $this->crearCaso($this->admin, $e)->assertCreated();

        $sinPrimera = $e->etapas->slice(1)->map(fn ($x) => ['id' => $x->id, 'nombre' => $x->nombre, 'color' => $x->color, 'tipo' => $x->tipo])->values()->all();
        $this->put("/crm/embudos/{$e->id}", ['nombre' => 'Ventas', 'prefijo' => 'VEN', 'color' => 'verde', 'etapas' => $sinPrimera])->assertSessionHasErrors('etapas');
        $this->assertCount(7, $e->etapas()->get());

        $this->delete("/crm/embudos/{$e->id}")->assertSessionHasErrors('error');
    }

    public function test_ciclo_de_un_caso(): void
    {
        $e = $this->embudoVentas();
        $res = $this->crearCaso($this->admin, $e, ['valor' => 1500, 'campos' => ['origen' => 'Google', 'producto' => 'Web', 'inventado' => 'x']])->assertCreated();
        $caso = Caso::findOrFail($res->json('caso.id'));

        $this->assertSame('Nuevo contacto', $caso->etapa->nombre);
        $this->assertSame(['producto' => 'Web', 'origen' => 'Google'], $caso->campos); // el campo inventado no se guarda
        $this->assertSame('51999888777', $caso->contacto->telefono);

        $ganado = $e->etapas->firstWhere('nombre', 'Ganado');
        $this->postJson("/crm/casos/{$caso->id}/mover", ['id_etapa' => $ganado->id])->assertOk()->assertJsonPath('caso.estado', 'ganado');
        $this->assertNotNull($caso->fresh()->cerrado_en);

        $this->postJson("/crm/casos/{$caso->id}/mover", ['id_etapa' => $e->etapas->first()->id])->assertJsonPath('caso.estado', 'abierto');
        $this->assertNull($caso->fresh()->cerrado_en);

        $this->patchJson("/crm/casos/{$caso->id}", ['valor' => 2000, 'campos' => ['origen' => 'Opción falsa', 'producto' => 'Web']])->assertOk();
        $this->assertSame(['producto' => 'Web'], $caso->fresh()->campos);

        $this->postJson("/crm/casos/{$caso->id}/notas", ['texto' => 'Llamar el lunes'])->assertOk();

        $tipos = $this->getJson("/crm/casos/{$caso->id}")->assertOk()->json('eventos.*.tipo');
        $this->assertSame(['nota', 'campo', 'etapa', 'etapa', 'creado'], $tipos);

        // Etapa de otro embudo: no.
        $otro = $this->embudoVentas();
        $this->postJson("/crm/casos/{$caso->id}/mover", ['id_etapa' => $otro->etapas->first()->id])->assertNotFound();

        // El mismo celular reutiliza el contacto.
        $this->crearCaso($this->admin, $e, ['telefono' => '51999888777'])->assertCreated();
        $this->assertSame(1, Contacto::count());
    }

    public function test_permisos_de_colaboradores(): void
    {
        $e = $this->embudoVentas();
        $this->crearCaso($this->admin, $e)->assertCreated();

        // Sin permisos del CRM: entra al pipeline (el menú lo muestra), pero no ve casos ajenos ni puede crear.
        $lector = $this->colaborador(['chats.responder']);
        $this->actingAs($lector)->get('/crm')->assertOk()->assertInertia(fn ($p) => $p->component('Crm/Tablero')->has('casos', 0)
            ->where('menuCrm.totalEmbudos', 1)->where('auth.permisos', fn ($ps) => collect($ps)->contains('crm.ver')));
        $this->crearCaso($lector, $e)->assertForbidden();
        $this->actingAs($lector)->get('/crm/configuracion')->assertForbidden();

        // Pero el caso que le asignan lo trabaja: lo ve, lo mueve, edita sus datos y deja notas.
        $suyo = $this->crearCaso($this->admin, $e, ['id_asignado' => $lector->id])->assertCreated()->json('caso.id');
        $this->actingAs($lector)->get('/crm')->assertInertia(fn ($p) => $p->has('casos', 1));
        $this->postJson("/crm/casos/{$suyo}/mover", ['id_etapa' => $e->etapas[1]->id])->assertOk();
        $this->patchJson("/crm/casos/{$suyo}", ['titulo' => 'Cotización web + logo', 'valor' => 1500])->assertOk();
        $this->postJson("/crm/casos/{$suyo}/notas", ['texto' => 'Le envié la propuesta'])->assertOk();
        $this->assertSame([$e->etapas[1]->id, 'Cotización web + logo'], [Caso::find($suyo)->id_etapa, Caso::find($suyo)->titulo]);
        // Reasignarlo, cambiarlo de embudo o tocar casos ajenos sigue siendo de quien gestiona.
        $this->patchJson("/crm/casos/{$suyo}", ['id_asignado' => $this->admin->id])->assertForbidden();
        $this->postJson("/crm/casos/{$suyo}/ubicar", ['id_embudo' => $e->id])->assertForbidden();
        $this->actingAs($this->admin)->patchJson("/crm/casos/{$suyo}", ['id_asignado' => null])->assertOk();
        $this->actingAs($lector)->postJson("/crm/casos/{$suyo}/mover", ['id_etapa' => $e->etapas[2]->id])->assertNotFound();

        // Gestiona sin "ver todos": su caso queda a su cargo aunque pida otro responsable.
        $vendedor = $this->colaborador(['crm.ver', 'crm.gestionar']);
        $id = $this->crearCaso($vendedor, $e, ['id_asignado' => $this->admin->id])->assertCreated()->json('caso.id');
        $this->assertSame($vendedor->id, Caso::find($id)->id_asignado);
        $this->actingAs($vendedor)->get('/crm')->assertInertia(fn ($p) => $p->has('casos', 1));
        $this->actingAs($vendedor)->patchJson("/crm/casos/{$id}", ['id_asignado' => $this->admin->id])->assertForbidden();

        // El caso del admin no lo ve.
        $delAdmin = Caso::where('id_asignado', null)->first();
        $this->actingAs($vendedor)->getJson("/crm/casos/{$delAdmin->id}")->assertNotFound();

        // Otra cuenta no ve nada.
        $ajeno = User::factory()->create();
        $this->actingAs($ajeno)->getJson("/crm/casos/{$id}")->assertNotFound();
        $this->actingAs($ajeno)->postJson('/crm/casos', ['id_embudo' => $e->id, 'titulo' => 'x'])->assertNotFound();
    }

    public function test_caso_desde_el_chat_y_responsable_del_chat(): void
    {
        $e = $this->embudoVentas();
        Dispositivos::create(['instancia' => 'inst1', 'id_usuario' => $this->admin->id, 'estado' => 'A']);
        $vendedor = $this->colaborador(['crm.ver']);

        $id = $this->crearCaso($this->admin, $e, ['instancia' => 'inst1', 'jid' => '777@lid', 'telefono' => null, 'nombre' => 'Rosa', 'id_asignado' => $vendedor->id])
            ->assertCreated()->json('caso.id');

        // El chat se derivó al responsable del caso.
        $this->assertSame($vendedor->id, ChatAsignacion::where('instancia', 'inst1')->where('jid', '777@lid')->value('id_asignado'));

        $panel = $this->actingAs($this->admin)->getJson('/crm/chat/inst1?jid=777@lid')->assertOk();
        $this->assertSame($id, $panel->json('casos.0.id'));
        $this->assertSame('Rosa', $panel->json('contacto.nombre'));

        // Número ajeno: no.
        $this->actingAs($this->admin)->postJson('/crm/casos', ['id_embudo' => $e->id, 'titulo' => 'x', 'instancia' => 'otra', 'jid' => '1@lid'])->assertForbidden();
    }
}
