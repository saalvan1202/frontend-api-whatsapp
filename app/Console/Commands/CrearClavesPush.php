<?php

namespace App\Console\Commands;

use App\Services\PushNotificaciones;
use Illuminate\Console\Command;

/** Crea el par de claves VAPID de las notificaciones push. Se crean una sola vez: si cambian, todos deben volver a activar las notificaciones. */
class CrearClavesPush extends Command
{
    protected $signature = 'push:claves {--guardar : Escribirlas en el .env (si aún no tiene)}';

    protected $description = 'Crea las claves VAPID para las notificaciones push';

    public function handle(): int
    {
        $claves = PushNotificaciones::crearClaves();
        $lineas = "VAPID_PUBLIC_KEY={$claves['publicKey']}\nVAPID_PRIVATE_KEY={$claves['privateKey']}";

        if ($this->option('guardar')) {
            $env = base_path('.env');
            $actual = is_file($env) ? file_get_contents($env) : '';
            if (preg_match('/^VAPID_PUBLIC_KEY=.+$/m', $actual)) {
                $this->error('El .env ya tiene claves VAPID: no se cambian (todos tendrían que volver a activar las notificaciones).');

                return self::FAILURE;
            }
            $actual = preg_replace('/^VAPID_(PUBLIC|PRIVATE)_KEY=\s*$/m', '', $actual);
            file_put_contents($env, rtrim($actual)."\n\n{$lineas}\n");
            $this->info('Claves guardadas en .env. Corre php artisan config:clear.');

            return self::SUCCESS;
        }

        $this->line($lineas);
        $this->comment('Cópialas en las variables del servidor (Railway: servicio web y worker).');

        return self::SUCCESS;
    }
}
