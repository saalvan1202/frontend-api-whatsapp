<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // En producción todos los enlaces y assets van por https.
        if ($this->app->environment('production')) {
            \Illuminate\Support\Facades\URL::forceScheme('https');
        }

        // Correo por la API HTTPS de Mailtrap (MAIL_MAILER=mailtrap): Railway bloquea SMTP en el plan Hobby.
        \Illuminate\Support\Facades\Mail::extend('mailtrap-api', fn (array $config) => new \App\Mail\MailtrapApiTransport(
            (string) ($config['token'] ?? ''), (int) ($config['timeout'] ?? 15)
        ));

        // Correo: el canal activo del panel del super admin reemplaza MAIL_* y cada envío queda registrado.
        \App\Support\CorreoSistema::aplicarCanalActivo();
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Mail\Events\MessageSending::class, [\App\Support\CorreoSistema::class, 'alEnviar']);
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Mail\Events\MessageSent::class, [\App\Support\CorreoSistema::class, 'alConfirmar']);
    }
}
