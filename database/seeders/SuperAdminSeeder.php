<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Crea (o completa) el super admin: usuario "admin", contraseña "admin".
 *   php artisan db:seed --class=SuperAdminSeeder
 * Entra sin código OTP (cuenta de Prime Code). SUPER_ADMIN_EMAIL (opcional) le pone su correo real.
 * Si ya existe, no cambia su contraseña: solo le pone el correo de SUPER_ADMIN_EMAIL si aún tiene el provisional.
 */
class SuperAdminSeeder extends Seeder
{
    public function run(): void
    {
        $correo = config('auth.super_admin.email');
        $admin = User::where('usuario', 'admin')->first();

        if (! $admin) {
            $admin = new User();
            $admin->forceFill([
                'name' => 'Super Admin',
                'usuario' => 'admin',
                'email' => $correo ?: 'admin'.User::DOMINIO_PROVISIONAL,
                'password' => 'admin',
                'es_super_admin' => true,
                'email_verified_at' => now(), // entra sin OTP: no pasa por la validación del correo
            ])->save();
            $this->command?->info('Super admin creado: usuario "admin", contraseña "admin".');

            return;
        }

        $admin->forceFill(['es_super_admin' => true, 'email_verified_at' => $admin->email_verified_at ?? now()]);
        if ($correo && $admin->necesitaCorreo()) {
            $admin->email = $correo;
        }
        $admin->save();
        $this->command?->info('El super admin ya existía: se actualizó.');
    }
}
