<?php

namespace Tests\Feature;

use App\Models\Dispositivos;
use App\Models\Integracion;
use App\Models\Reunion;
use App\Models\Rol;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as PeticionHttp;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Integraciones: conectar Google por OAuth, crear reuniones de Meet desde el chat y enviar el enlace. */
class IntegracionGoogleTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private const JID = '51911222333@s.whatsapp.net';

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'services.whatsapp.url' => 'http://api.test',
            'services.google.client_id' => 'cliente',
            'services.google.client_secret' => 'secreto',
        ]);

        Http::fake([
            'oauth2.googleapis.com/token' => Http::response([
                'access_token' => 'acc-1', 'refresh_token' => 'ref-1', 'expires_in' => 3600,
                'scope' => 'openid email https://www.googleapis.com/auth/calendar.events',
            ]),
            'oauth2.googleapis.com/revoke' => Http::response([]),
            'openidconnect.googleapis.com/*' => Http::response(['email' => 'ventas@empresa.com']),
            'www.googleapis.com/calendar/*' => Http::response([
                'id' => 'ev1', 'hangoutLink' => 'https://meet.google.com/abc-defg-hij', 'htmlLink' => 'https://calendar.google.com/ev1',
            ]),
            'api.test/*' => Http::response(['key' => ['id' => 'M1', 'remoteJid' => self::JID, 'fromMe' => true], 'message' => ['conversation' => 'x']]),
        ]);

        $this->admin = User::factory()->create();
        Dispositivos::create(['instancia' => 'inst1', 'id_usuario' => $this->admin->id, 'estado' => 'A']);
    }

    private function conectar(): void
    {
        $this->actingAs($this->admin)->get('/integraciones/google/conectar');
        $state = session('google_oauth_state');
        $this->get("/integraciones/google/callback?code=abc&state={$state}")->assertRedirect('/integraciones');
    }

    public function test_conectar_google_guarda_los_tokens_cifrados(): void
    {
        $this->actingAs($this->admin)->get('/integraciones/google/conectar')
            ->assertRedirectContains('accounts.google.com/o/oauth2/v2/auth');

        $state = session('google_oauth_state');
        $this->get('/integraciones/google/callback?code=abc&state=otro')->assertSessionHasErrors('error');
        $this->assertNull(Integracion::google($this->admin->id));

        $this->get('/integraciones/google/conectar');
        $state = session('google_oauth_state');
        $this->get("/integraciones/google/callback?code=abc&state={$state}")->assertSessionHas('message');

        $g = Integracion::google($this->admin->id);
        $this->assertSame('ventas@empresa.com', $g->email);
        $this->assertSame('ref-1', $g->refresh_token);
        $this->assertNotSame('ref-1', $g->getRawOriginal('refresh_token')); // cifrado en la base
    }

    public function test_crear_reunion_y_enviar_el_enlace(): void
    {
        $this->conectar();

        $res = $this->postJson('/chat/inst1/reuniones', [
            'jid' => self::JID, 'titulo' => 'Demo', 'fecha' => now('America/Lima')->addDay()->format('Y-m-d'),
            'hora' => '10:30', 'duracion' => 45, 'invitado' => 'cliente@correo.com',
        ])->assertOk();

        $this->assertSame('https://meet.google.com/abc-defg-hij', $res->json('reunion.enlace'));
        $this->assertSame('reunion', $res->json('nota.evento'));

        $evento = Http::recorded(fn (PeticionHttp $r) => str_contains($r->url(), 'calendar/v3/calendars/primary/events'))->first()[0];
        $this->assertStringContainsString('conferenceDataVersion=1', $evento->url());
        $this->assertSame('Bearer acc-1', $evento->header('Authorization')[0]);
        $this->assertSame('hangoutsMeet', $evento['conferenceData']['createRequest']['conferenceSolutionKey']['type']);
        $this->assertSame([['email' => 'cliente@correo.com']], $evento['attendees']);
        $this->assertStringEndsWith('T10:30:00-05:00', $evento['start']['dateTime']);
        $this->assertStringEndsWith('T11:15:00-05:00', $evento['end']['dateTime']);

        $reunion = Reunion::firstOrFail();
        $this->assertSame('10:30', $reunion->inicio->setTimezone('America/Lima')->format('H:i')); // guardada en UTC, sin correrse
        $this->postJson("/chat/inst1/reuniones/{$reunion->id}/enviar", ['texto' => 'Enlace: '.$reunion->enlace])->assertOk();

        $envio = Http::recorded(fn (PeticionHttp $r) => str_contains($r->url(), '/message/sendText/inst1'))->first()[0];
        $this->assertSame(self::JID, $envio['number']);
        $this->assertStringContainsString('meet.google.com', $envio['text']);
        $this->assertNotNull($reunion->fresh()->enviado_en);
    }

    public function test_sin_google_conectado_no_se_crea_la_reunion(): void
    {
        $this->actingAs($this->admin)->postJson('/chat/inst1/reuniones', [
            'jid' => self::JID, 'titulo' => 'Demo', 'fecha' => now()->addDay()->format('Y-m-d'), 'hora' => '10:00', 'duracion' => 30,
        ])->assertStatus(422);

        $this->assertSame(0, Reunion::count());
    }

    public function test_renueva_el_token_vencido(): void
    {
        $this->conectar();
        Integracion::google($this->admin->id)->update(['expira_en' => now()->subMinute()]);

        $this->postJson('/chat/inst1/reuniones', [
            'jid' => self::JID, 'titulo' => 'Demo', 'fecha' => now('America/Lima')->addDay()->format('Y-m-d'), 'hora' => '09:00', 'duracion' => 30,
        ])->assertOk();

        Http::assertSent(fn (PeticionHttp $r) => str_contains($r->url(), 'oauth2.googleapis.com/token') && $r['grant_type'] === 'refresh_token' && $r['refresh_token'] === 'ref-1');
    }

    public function test_colaborador_usa_el_google_de_su_cuenta_pero_no_ve_integraciones(): void
    {
        $this->conectar();

        $rol = Rol::create(['id_cuenta' => $this->admin->id, 'nombre' => 'Ventas', 'permisos' => ['chats.todos', 'chats.responder']]);
        $colaborador = User::factory()->create();
        $colaborador->forceFill(['id_cuenta' => $this->admin->id, 'id_rol' => $rol->id])->save();
        $colaborador->dispositivosAsignados()->attach(Dispositivos::first()->id);

        $this->actingAs($colaborador)->get('/integraciones')->assertRedirect();
        $this->postJson('/chat/inst1/reuniones', [
            'jid' => self::JID, 'titulo' => 'Demo', 'fecha' => now('America/Lima')->addDay()->format('Y-m-d'), 'hora' => '09:00', 'duracion' => 30,
        ])->assertOk();

        $this->assertSame($this->admin->id, Reunion::first()->id_cuenta);
    }

    public function test_cambiar_la_fecha_mueve_el_evento_y_avisa(): void
    {
        $this->conectar();
        $manana = now('America/Lima')->addDay()->format('Y-m-d');
        $this->postJson('/chat/inst1/reuniones', ['jid' => self::JID, 'titulo' => 'Demo', 'fecha' => $manana, 'hora' => '10:00', 'duracion' => 30])->assertOk();
        $reunion = Reunion::firstOrFail();

        $this->getJson('/chat/inst1/reuniones?jid='.urlencode(self::JID))->assertOk()->assertJsonPath('reuniones.0.id', $reunion->id);

        $nueva = now('America/Lima')->addDays(3)->format('Y-m-d');
        $res = $this->patchJson("/reuniones/{$reunion->id}", ['fecha' => $nueva, 'hora' => '16:30', 'duracion' => 60, 'avisar' => true])->assertOk();

        $this->assertNull($res->json('aviso'));
        $this->assertSame(60, $res->json('reunion.duracion'));
        $this->assertStringContainsString('cambiada', $res->json('nota.texto'));
        $this->assertSame("{$nueva} 16:30", $reunion->fresh()->inicio->setTimezone('America/Lima')->format('Y-m-d H:i'));

        $patch = Http::recorded(fn (PeticionHttp $r) => $r->method() === 'PATCH')->first()[0];
        $this->assertStringContainsString('/events/ev1?sendUpdates=all', $patch->url());
        $this->assertStringEndsWith('T17:30:00-05:00', $patch['end']['dateTime']);

        $aviso = Http::recorded(fn (PeticionHttp $r) => str_contains($r->url(), '/message/sendText/inst1'))->last()[0];
        $this->assertStringContainsString('cambiamos la fecha', $aviso['text']);
        $this->assertStringContainsString('https://meet.google.com/abc-defg-hij', $aviso['text']);

        // Una fecha pasada no se acepta; otra cuenta no puede tocarla.
        $this->patchJson("/reuniones/{$reunion->id}", ['fecha' => now()->subDay()->format('Y-m-d'), 'hora' => '10:00', 'duracion' => 30])->assertStatus(422);
        $this->actingAs(User::factory()->create())->patchJson("/reuniones/{$reunion->id}", ['fecha' => $nueva, 'hora' => '10:00', 'duracion' => 30])->assertForbidden();
    }

    public function test_colaborador_sin_acceso_al_chat_no_cambia_la_reunion(): void
    {
        $this->conectar();
        $this->postJson('/chat/inst1/reuniones', ['jid' => self::JID, 'titulo' => 'Demo', 'fecha' => now('America/Lima')->addDay()->format('Y-m-d'), 'hora' => '10:00', 'duracion' => 30])->assertOk();

        $rol = Rol::create(['id_cuenta' => $this->admin->id, 'nombre' => 'Soporte', 'permisos' => ['chats.responder']]);
        $colaborador = User::factory()->create();
        $colaborador->forceFill(['id_cuenta' => $this->admin->id, 'id_rol' => $rol->id])->save();
        $colaborador->dispositivosAsignados()->attach(Dispositivos::first()->id);

        // El chat no está derivado a esta persona ni puede ver todos.
        $this->actingAs($colaborador)->patchJson('/reuniones/'.Reunion::first()->id, ['fecha' => now()->addDays(2)->format('Y-m-d'), 'hora' => '10:00', 'duracion' => 30])->assertForbidden();
    }

    public function test_desconectar_revoca_y_borra(): void
    {
        $this->conectar();
        $this->delete('/integraciones/google')->assertSessionHas('message');

        $this->assertNull(Integracion::google($this->admin->id));
        Http::assertSent(fn (PeticionHttp $r) => str_contains($r->url(), 'oauth2.googleapis.com/revoke'));
    }
}
