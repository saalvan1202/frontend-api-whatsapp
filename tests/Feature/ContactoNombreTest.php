<?php

namespace Tests\Feature;

use App\Models\Caso;
use App\Models\Contacto;
use App\Models\Dispositivos;
use App\Models\Embudo;
use App\Models\User;
use App\Support\Contactos;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Cambiar el nombre de un contacto (solo en nuestra base): desde el caso o desde el chat, y que WhatsApp no lo pise. */
class ContactoNombreTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.whatsapp.url' => 'http://api.test']);
        Http::fake([
            'api.test/chat/findChats/*' => Http::response([['remoteJid' => '51999888777@s.whatsapp.net', 'pushName' => 'Nombre de WhatsApp']]),
            'api.test/chat/findContacts/*' => Http::response([['remoteJid' => '51999888777@s.whatsapp.net', 'pushName' => 'Nombre de WhatsApp']]),
            '*' => Http::response(['messages' => ['records' => [], 'total' => 0]]),
        ]);

        $this->admin = User::factory()->create();
        Dispositivos::create(['instancia' => 'inst1', 'id_usuario' => $this->admin->id, 'estado' => 'A']);
        $this->actingAs($this->admin)->post('/crm/embudos', ['plantilla' => 'ventas'])->assertSessionHasNoErrors();
    }

    public function test_se_renombra_desde_el_caso_y_el_webhook_no_lo_pisa(): void
    {
        $embudo = Embudo::latest('id')->firstOrFail();
        $id = $this->postJson('/crm/casos', ['id_embudo' => $embudo->id, 'titulo' => 'Web', 'telefono' => '51999888777', 'nombre' => 'Lu', 'instancia' => 'inst1'])
            ->assertCreated()->json('caso.id');
        $caso = Caso::findOrFail($id);
        $caso->update(['titulo' => 'Conversación con Lu']);

        $res = $this->patchJson("/crm/casos/{$id}/contacto", ['nombre' => 'Luis Pérez'])->assertOk();
        $this->assertSame('Luis Pérez', $res->json('caso.contacto.nombre'));
        $this->assertSame('Conversación con Luis Pérez', $res->json('caso.titulo'));
        $this->assertNotNull($caso->contacto->fresh()->nombre_editado_en);

        // Un mensaje nuevo trae otro pushName: el nombre puesto a mano se queda.
        Contactos::registrar($this->admin->id, $caso->contacto->jid, null, 'Otro nombre', true);
        $this->assertSame('Luis Pérez', $caso->contacto->fresh()->nombre);

        $this->patchJson("/crm/casos/{$id}/contacto", ['nombre' => ''])->assertUnprocessable();
    }

    public function test_se_renombra_desde_el_chat_y_manda_en_la_lista(): void
    {
        $jid = '51999888777@s.whatsapp.net';
        $this->patchJson('/chat/inst1/contacto', ['jid' => $jid, 'nombre' => 'Cliente VIP'])->assertOk()->assertJson(['nombre' => 'Cliente VIP']);

        $this->assertSame('Cliente VIP', Contacto::where('jid', $jid)->value('nombre'));
        $chat = collect($this->getJson('/chat/inst1/chats')->assertOk()->json('chats'))->firstWhere('jid', $jid);
        $this->assertSame('Cliente VIP', $chat['nombre']);

        // Otra cuenta no puede tocar el chat.
        $otro = User::factory()->create();
        $this->actingAs($otro)->patchJson('/chat/inst1/contacto', ['jid' => $jid, 'nombre' => 'X'])->assertNotFound();
    }
}
