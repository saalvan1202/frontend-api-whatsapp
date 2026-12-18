<?php

namespace Tests\Feature;

use App\Models\Caso;
use App\Models\Dispositivos;
use App\Models\Embudo;
use App\Models\Integracion;
use App\Models\Reunion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as PeticionHttp;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Etapa con "Agendar reunión": al entrar el caso queda pendiente; se agenda (Google Meet) y se envía el enlace, o se omite. */
class ReunionEmbudoTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Embudo $embudo;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.whatsapp.url' => 'http://api.test', 'services.google.client_id' => 'c', 'services.google.client_secret' => 's']);
        Http::fake([
            'www.googleapis.com/calendar/*' => Http::response(['id' => 'ev1', 'hangoutLink' => 'https://meet.google.com/aaa-bbbb-ccc', 'htmlLink' => 'https://calendar.google.com/ev1']),
            '*' => Http::response(['key' => ['id' => 'M1']]),
        ]);

        $this->admin = User::factory()->create();
        Dispositivos::create(['instancia' => 'inst1', 'id_usuario' => $this->admin->id, 'estado' => 'A']);
        Integracion::create(['id_cuenta' => $this->admin->id, 'proveedor' => 'google', 'email' => 'g@x.com', 'access_token' => 'acc', 'refresh_token' => 'ref', 'expira_en' => now()->addHour()]);

        $this->actingAs($this->admin)->post('/crm/embudos', ['plantilla' => 'ventas'])->assertSessionHasNoErrors();
        $this->embudo = Embudo::with('etapas')->latest('id')->firstOrFail();

        // La etapa «Reunión» pide agendar una reunión de 45 min.
        $etapas = $this->embudo->etapas->map(fn ($x) => ['id' => $x->id, 'nombre' => $x->nombre, 'color' => $x->color, 'tipo' => $x->tipo]
            + ($x->nombre === 'Reunión' ? ['reunion' => ['activo' => true, 'duracion' => 45, 'mensaje' => 'Hola {nombre}, nos vemos el {fecha} a las {hora}: {enlace}']] : []))->all();
        $this->put("/crm/embudos/{$this->embudo->id}", [
            'nombre' => $this->embudo->nombre, 'prefijo' => $this->embudo->prefijo, 'color' => $this->embudo->color, 'etapas' => $etapas, 'campos' => $this->embudo->campos,
        ])->assertSessionHasNoErrors();
    }

    private function etapa(string $nombre): int
    {
        return $this->embudo->etapas()->where('nombre', $nombre)->value('id');
    }

    private function caso(): Caso
    {
        $id = $this->postJson('/crm/casos', ['id_embudo' => $this->embudo->id, 'titulo' => 'Web', 'telefono' => '999888777', 'nombre' => 'Luis Pérez', 'instancia' => 'inst1'])
            ->assertCreated()->json('caso.id');

        return Caso::findOrFail($id);
    }

    public function test_al_entrar_a_la_etapa_queda_pendiente_y_se_agenda_con_envio(): void
    {
        $this->assertSame(45, $this->embudo->etapas()->where('nombre', 'Reunión')->first()->reunion()['duracion']);
        $caso = $this->caso();
        $this->assertFalse($this->getJson("/crm/casos/{$caso->id}")->json('caso.reunion.pendiente'));

        $movido = $this->postJson("/crm/casos/{$caso->id}/mover", ['id_etapa' => $this->etapa('Reunión')])->assertOk();
        $this->assertTrue($movido->json('caso.reunion.pendiente'));

        $fecha = now('America/Lima')->addDays(2)->format('Y-m-d');
        $res = $this->postJson("/crm/casos/{$caso->id}/reunion", ['fecha' => $fecha, 'hora' => '15:00', 'duracion' => 45, 'enviar' => true])->assertOk();

        $this->assertNull($res->json('aviso'));
        $this->assertFalse($res->json('caso.reunion.pendiente'));
        $this->assertSame('https://meet.google.com/aaa-bbbb-ccc', $res->json('caso.reunion.ultima.enlace'));
        $this->assertTrue($res->json('caso.reunion.ultima.enviado'));

        $evento = Http::recorded(fn (PeticionHttp $r) => str_contains($r->url(), 'calendar/v3'))->first()[0];
        $this->assertStringStartsWith('Reunión con Luis Pérez · ', $evento['summary']);
        $this->assertStringEndsWith('T15:45:00-05:00', $evento['end']['dateTime']);

        $envio = Http::recorded(fn (PeticionHttp $r) => str_contains($r->url(), '/message/sendText/inst1'))->first()[0];
        $this->assertStringStartsWith('Hola Luis, nos vemos el ', $envio['text']);
        $this->assertStringContainsString('3:00 p. m.: https://meet.google.com/aaa-bbbb-ccc', $envio['text']);

        $reunion = Reunion::firstOrFail();
        $this->assertSame($caso->id, $reunion->id_caso);
        $this->assertTrue($caso->eventos()->where('tipo', 'reunion')->exists());

        // Me equivoqué de fecha: se cambia desde el caso y se avisa al cliente por su nombre.
        $this->patchJson("/reuniones/{$res->json('caso.reunion.ultima.id')}", ['fecha' => $fecha, 'hora' => '17:00', 'duracion' => 45, 'avisar' => true])->assertOk();
        $aviso = Http::recorded(fn (PeticionHttp $r) => str_contains($r->url(), '/message/sendText/inst1'))->last()[0];
        $this->assertStringStartsWith('Hola Luis, cambiamos la fecha de nuestra reunión', $aviso['text']);
        $this->assertStringContainsString('5:00 p. m.', $aviso['text']);
        $this->assertSame(1, $caso->eventos()->where('tipo', 'reunion')->where('texto', 'like', '%cambiada%')->count());

        // Con mensaje propio: se respeta el texto y se llenan las variables.
        $this->patchJson("/reuniones/{$res->json('caso.reunion.ultima.id')}", [
            'fecha' => $fecha, 'hora' => '18:00', 'duracion' => 45, 'avisar' => true,
            'mensaje' => '{nombre}, la pasamos a las {hora}. Enlace: {enlace}',
        ])->assertOk();
        $aviso = Http::recorded(fn (PeticionHttp $r) => str_contains($r->url(), '/message/sendText/inst1'))->last()[0];
        $this->assertSame('Luis, la pasamos a las 6:00 p. m.. Enlace: https://meet.google.com/aaa-bbbb-ccc', $aviso['text']);
    }

    public function test_omitir_y_volver_a_entrar_la_pide_de_nuevo(): void
    {
        $caso = $this->caso();
        $this->postJson("/crm/casos/{$caso->id}/mover", ['id_etapa' => $this->etapa('Reunión')]);
        $this->assertFalse($this->postJson("/crm/casos/{$caso->id}/reunion/omitir")->assertOk()->json('caso.reunion.pendiente'));

        // Sale y vuelve a entrar: se pide otra vez.
        $this->postJson("/crm/casos/{$caso->id}/mover", ['id_etapa' => $this->etapa('Negociación')]);
        $this->travel(5)->seconds();
        $this->assertTrue($this->postJson("/crm/casos/{$caso->id}/mover", ['id_etapa' => $this->etapa('Reunión')])->json('caso.reunion.pendiente'));

        // En otras etapas no se pide.
        $this->assertFalse($this->postJson("/crm/casos/{$caso->id}/mover", ['id_etapa' => $this->etapa('Negociación')])->json('caso.reunion.pendiente'));
    }

    public function test_sin_google_no_se_agenda(): void
    {
        Integracion::query()->delete();
        $caso = $this->caso();

        $this->postJson("/crm/casos/{$caso->id}/reunion", ['fecha' => now()->addDay()->format('Y-m-d'), 'hora' => '10:00', 'duracion' => 30])->assertStatus(422);
        $this->assertSame(0, Reunion::count());
    }

    public function test_el_tablero_marca_las_etapas_con_reunion(): void
    {
        $this->get("/crm?embudo={$this->embudo->id}")->assertInertia(fn ($p) => $p->where('google', true)
            ->where('etapas', fn ($etapas) => collect($etapas)->firstWhere('nombre', 'Reunión')['reunion'] === true
                && collect($etapas)->firstWhere('nombre', 'Negociación')['reunion'] === false));
    }
}
