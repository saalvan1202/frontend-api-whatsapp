<?php

namespace Tests\Feature;

use App\Models\Dispositivos;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as PeticionHttp;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Lista de chats por páginas (scroll infinito), búsqueda en el servidor y nombres que no se pierden si la API falla. */
class ChatListaTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private bool $apiCaida = false;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.whatsapp.url' => 'http://api.test']);
        Cache::flush();

        // 100 chats @lid sin nombre en findChats (como la API real); el nombre sale de los mensajes recibidos.
        $todos = collect(range(1, 100))->map(fn ($i) => [
            'remoteJid' => "{$i}@lid",
            'lastMessage' => ['key' => ['fromMe' => true], 'messageTimestamp' => 2000 - $i, 'message' => ['conversation' => "hola {$i}"]],
        ])->all();
        $nombres = collect(range(1, 100))->map(fn ($i) => ['key' => ['remoteJid' => "{$i}@lid", 'fromMe' => false], 'pushName' => $i === 7 ? 'Ana Pérez' : "Cliente {$i}"])->all();

        Http::fake(function (PeticionHttp $r) use ($todos, $nombres) {
            if ($this->apiCaida && ! str_contains($r->url(), 'findChats')) {
                return Http::response('caída', 500);
            }
            if (str_contains($r->url(), 'findChats')) {
                if ($jid = data_get($r->data(), 'where.remoteJid')) {
                    return Http::response(array_values(array_filter($todos, fn ($c) => $c['remoteJid'] === $jid)));
                }
                $take = $r->data()['take'] ?? null;

                return Http::response($take ? array_slice($todos, $r->data()['skip'] ?? 0, $take) : $todos);
            }
            if (str_contains($r->url(), 'findMessages')) {
                return Http::response(['messages' => ['total' => 100, 'pages' => 1, 'records' => $nombres]]);
            }

            return Http::response([]);
        });

        $this->admin = User::factory()->create();
        Dispositivos::create(['instancia' => 'inst1', 'id_usuario' => $this->admin->id, 'estado' => 'A']);
    }

    public function test_pagina_de_40_y_luego_la_siguiente(): void
    {
        $uno = $this->actingAs($this->admin)->getJson('/chat/inst1/chats')->assertOk();
        $this->assertCount(40, $uno->json('chats'));
        $this->assertTrue($uno->json('hayMas'));
        $this->assertSame('Cliente 1', $uno->json('chats.0.nombre'));

        $tres = $this->getJson('/chat/inst1/chats?pagina=3')->assertOk();
        $this->assertCount(20, $tres->json('chats'));
        $this->assertFalse($tres->json('hayMas'));
        $this->assertSame('81@lid', $tres->json('chats.0.jid'));

        // La API recibió take/skip: no se pidió la lista completa.
        Http::assertSent(fn (PeticionHttp $r) => str_contains($r->url(), 'findChats') && ($r->data()['skip'] ?? null) === 80 && $r->data()['take'] === 40);
    }

    public function test_busca_en_todos_los_chats_e_incluye_el_del_enlace(): void
    {
        $res = $this->actingAs($this->admin)->getJson('/chat/inst1/chats?q=perez')->assertOk();
        $this->assertSame(['7@lid'], collect($res->json('chats'))->pluck('jid')->all());

        $res = $this->getJson('/chat/inst1/chats?incluir=95@lid')->assertOk();
        $this->assertSame('95@lid', $res->json('incluido.jid'));
        $this->assertSame('Cliente 95', $res->json('incluido.nombre'));
    }

    public function test_con_la_cola_activa_solo_salen_los_chats_con_caso(): void
    {
        \App\Models\CrmAjuste::create(['id_cuenta' => $this->admin->id, 'cola_activa' => true]);
        $caso = function (int $i, string $estado, ?\Carbon\Carbon $cerrado = null) {
            $c = \App\Models\Contacto::create(['id_cuenta' => $this->admin->id, 'jid' => "{$i}@lid"]);
            \App\Models\Caso::create(['id_cuenta' => $this->admin->id, 'numero' => $i, 'id_contacto' => $c->id, 'instancia' => 'inst1',
                'titulo' => "Caso {$i}", 'estado' => $estado, 'cerrado_en' => $cerrado]);
        };
        $caso(5, 'abierto');
        $caso(6, 'cola');
        $caso(9, 'ganado', now()->subDays(3));
        $caso(11, 'cerrado', now()->subDays(10)); // cerrado hace más de 7 días: no
        $caso(13, 'descartado');                  // chat personal: también es un contacto

        $res = $this->actingAs($this->admin)->getJson('/chat/inst1/chats')->assertOk();
        $this->assertSame(['5@lid', '6@lid', '9@lid', '13@lid'], collect($res->json('chats'))->pluck('jid')->all());
        $this->assertTrue($res->json('soloCasos'));
        $this->assertFalse($res->json('hayMas'));

        // Un chat que acaba de escribir entra solo si tiene caso; por enlace se abre igual.
        $this->assertSame('6@lid', $this->getJson('/chat/inst1/chats?nuevo=6@lid')->json('chat.jid'));
        $this->assertNull($this->getJson('/chat/inst1/chats?nuevo=20@lid')->json('chat'));
        $this->assertSame('20@lid', $this->getJson('/chat/inst1/chats?incluir=20@lid')->json('incluido.jid'));
    }

    public function test_vista_previa_de_no_leidos_pide_solo_los_recibidos(): void
    {
        $this->actingAs($this->admin)->getJson('/chat/inst1/vista-previa?jid=7@lid&cantidad=3')->assertOk()->assertJsonStructure(['mensajes']);

        Http::assertSent(fn (PeticionHttp $r) => str_contains($r->url(), 'findMessages')
            && data_get($r->data(), 'where.key') === ['remoteJid' => '7@lid', 'fromMe' => false]
            && $r->data()['offset'] === 3);
        $this->getJson('/chat/inst1/vista-previa?jid=7@lid&cantidad=50')->assertUnprocessable();
    }

    public function test_si_la_api_falla_usa_los_ultimos_nombres_buenos(): void
    {
        $this->actingAs($this->admin)->getJson('/chat/inst1/chats')->assertOk();

        // Pasan los 5 minutos de caché y la API de nombres falla: los nombres siguen.
        Cache::forget('chat:nombres:inst1');
        Cache::forget('chat:contactos:inst1');
        $this->apiCaida = true;
        $res = $this->getJson('/chat/inst1/chats')->assertOk();
        $this->assertSame('Cliente 1', $res->json('chats.0.nombre'));

        // El fallo no quedó guardado como lista vacía; solo se anota por 2 minutos para no esperar a la API en cada carga.
        $this->assertFalse(Cache::has('chat:nombres:inst1'));
        $antes = count(Http::recorded());
        $this->getJson('/chat/inst1/chats')->assertOk();
        $this->assertCount(0, collect(Http::recorded())->slice($antes)->filter(fn ($p) => str_contains($p[0]->url(), 'findMessages')));

        // Pasado ese rato, cuando la API vuelve, se consulta de nuevo.
        Cache::forget('chat:nombres:inst1:fallo');
        Cache::forget('chat:contactos:inst1:fallo');
        $this->apiCaida = false;
        $this->getJson('/chat/inst1/chats')->assertOk();
        $this->assertTrue(Cache::has('chat:nombres:inst1'));
    }
}
