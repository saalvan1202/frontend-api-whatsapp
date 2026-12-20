<?php

namespace Tests\Feature;

use App\Models\Agente;
use App\Models\AgenteCuenta;
use App\Models\AgenteEvento;
use App\Models\Dispositivos;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** agentes:exportar / agentes:importar: llevar un agente configurado a otra base (local → producción). */
class AgentesImportarTest extends TestCase
{
    use RefreshDatabase;

    public function test_exporta_e_importa_en_otra_empresa_con_su_numero_conectado(): void
    {
        $origen = User::factory()->create();
        $plantilla = Agente::create(['nombre' => 'Bot gym', 'instrucciones' => 'Base', 'campos' => [], 'capacidades' => ['eventos'], 'activo' => true]);
        $copia = AgenteCuenta::create(['id_agente' => $plantilla->id, 'id_cuenta' => $origen->id, 'nombre' => 'Sofía', 'tono' => 'cercano',
            'datos' => ['_negocio' => 'KAROS GYM'], 'instancias' => ['viejo'], 'activo' => true, 'habilitado' => true, 'admins' => ['51900000001']]);
        AgenteEvento::create(['id_agente_cuenta' => $copia->id, 'nombre' => 'Funcional', 'dias' => [1, 2], 'hora' => '09:00', 'duracion_minutos' => 60]);
        $archivo = tempnam(sys_get_temp_dir(), 'agente');
        $this->artisan('agentes:exportar', ['agente' => $copia->id, 'archivo' => $archivo])->assertSuccessful();

        $karos = User::factory()->create(['name' => 'Karos Gym']);
        Dispositivos::create(['instancia' => 'apagado', 'id_usuario' => $karos->id, 'estado' => 'A', 'estado_conexion' => 'close']);
        Dispositivos::create(['instancia' => 'conectado', 'id_usuario' => $karos->id, 'estado' => 'A', 'estado_conexion' => 'open', 'numero' => '51911222333']);

        // Sin --confirmar no escribe.
        $this->artisan('agentes:importar', ['archivo' => $archivo, '--cuenta' => 'karos'])->assertSuccessful();
        $this->assertSame(1, AgenteCuenta::count());

        $this->artisan('agentes:importar', ['archivo' => $archivo, '--cuenta' => 'karos', '--confirmar' => true])->assertSuccessful();
        $nueva = AgenteCuenta::where('id_cuenta', $karos->id)->sole();
        $this->assertSame(1, Agente::count());
        $this->assertSame(['conectado'], $nueva->instancias);
        $this->assertFalse($nueva->activo);
        $this->assertSame('KAROS GYM', $nueva->datos['_negocio']);
        $this->assertSame(['51900000001'], $nueva->admins);
        $this->assertSame(['Funcional'], $nueva->eventos()->pluck('nombre')->all());

        // Repetirlo actualiza, no duplica.
        $this->artisan('agentes:importar', ['archivo' => $archivo, '--cuenta' => (string) $karos->id, '--confirmar' => true])->assertSuccessful();
        $this->assertSame(1, AgenteCuenta::where('id_cuenta', $karos->id)->count());
        $this->assertSame(1, AgenteEvento::where('id_agente_cuenta', $nueva->id)->count());
        unlink($archivo);
    }
}
