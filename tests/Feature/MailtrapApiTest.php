<?php

namespace Tests\Feature;

use App\Mail\MailtrapApiTransport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class MailtrapApiTest extends TestCase
{
    use RefreshDatabase;

    private function usarMailtrap(): void
    {
        config([
            'mail.default' => 'mailtrap',
            'mail.mailers.mailtrap' => ['transport' => 'mailtrap-api', 'token' => 'token-prueba'],
            'mail.from' => ['address' => 'gerencia@prime-code.net', 'name' => 'Hilead'],
        ]);
    }

    public function test_envia_por_la_api_https_con_html_texto_y_copias(): void
    {
        $this->usarMailtrap();
        Http::fake([MailtrapApiTransport::URL => Http::response(['success' => true, 'message_ids' => ['abc-123']])]);

        Mail::html('<p>Hola <b>mundo</b></p>', function ($m) {
            $m->to('cliente@example.com', 'Cliente')->cc('copia@example.com')->subject('Asunto de prueba');
            $m->getSymfonyMessage()->text('Hola mundo');
        });

        Http::assertSent(function (Request $r) {
            $d = $r->data();

            return $r->url() === MailtrapApiTransport::URL
                && $r->hasHeader('Authorization', 'Bearer token-prueba')
                && $d['from'] === ['email' => 'gerencia@prime-code.net', 'name' => 'Hilead']
                && $d['to'] === [['email' => 'cliente@example.com', 'name' => 'Cliente']]
                && $d['cc'] === [['email' => 'copia@example.com']]
                && $d['subject'] === 'Asunto de prueba'
                && str_contains($d['html'], '<b>mundo</b>')
                && $d['text'] === 'Hola mundo'
                && isset($d['headers']['X-Registro-Correo']);
        });

        $this->assertDatabaseHas('correos_enviados', ['destinatario' => 'cliente@example.com', 'estado' => 'enviado']);
    }

    public function test_un_error_de_la_api_queda_como_fallido(): void
    {
        $this->usarMailtrap();
        Http::fake([MailtrapApiTransport::URL => Http::response(['success' => false, 'errors' => ['Unauthorized']], 401)]);

        try {
            Mail::raw('Hola', fn ($m) => $m->to('cliente@example.com')->subject('X'));
            $this->fail('Debió lanzar una excepción');
        } catch (\Symfony\Component\Mailer\Exception\TransportException $e) {
            $this->assertStringContainsString('401', $e->getMessage());
        }

        $this->assertDatabaseHas('correos_enviados', ['destinatario' => 'cliente@example.com', 'estado' => 'fallido']);
    }
}
