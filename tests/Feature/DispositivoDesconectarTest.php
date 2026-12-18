<?php

namespace Tests\Feature;

use App\Models\Dispositivos;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as PeticionHttp;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Desconectar un número: espera a que la API confirme el cambio antes de volver a la lista. */
class DispositivoDesconectarTest extends TestCase
{
    use RefreshDatabase;

    public function test_espera_a_que_la_api_confirme_la_desconexion(): void
    {
        config(['services.whatsapp.url' => 'http://api.test']);
        $estados = ['open', 'close'];
        Http::fake([
            'api.test/instance/logout/*' => Http::response(['status' => 'SUCCESS']),
            'api.test/instance/connectionState/*' => function () use (&$estados) {
                return Http::response(['instance' => ['state' => array_shift($estados) ?? 'close']]);
            },
            '*' => Http::response([]),
        ]);

        $admin = User::factory()->create();
        Dispositivos::create(['instancia' => 'inst1', 'id_usuario' => $admin->id, 'estado' => 'A', 'estado_conexion' => 'open']);

        $this->actingAs($admin)->post(route('dispositivos.desconectar', 'inst1'))->assertSessionHasNoErrors();

        $this->assertSame('close', Dispositivos::where('instancia', 'inst1')->value('estado_conexion'));
        // Preguntó hasta que la API dejó de decir "open".
        $this->assertCount(2, Http::recorded(fn (PeticionHttp $r) => str_contains($r->url(), 'connectionState')));
    }
}
