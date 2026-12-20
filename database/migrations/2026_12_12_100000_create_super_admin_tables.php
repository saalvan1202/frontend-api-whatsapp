<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Panel del super admin:
 *  - users.es_super_admin / users.usuario (entrar con "admin" en vez de un correo).
 *  - canales_correo: cuentas SMTP (Mailtrap, Gmail…) gestionadas desde el panel; una activa.
 *  - correos_enviados: registro de cada correo (tipo, canal, enviado/fallido) para las estadísticas.
 *  - uso_whatsapp: mensajes enviados/recibidos por dispositivo y día (lo suma el webhook).
 *  - cuentas_waba: credenciales de WhatsApp Business (Meta) para plantillas y números.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('es_super_admin')->default(false);
            $table->string('usuario', 50)->nullable()->unique();
        });

        Schema::create('canales_correo', function (Blueprint $table) {
            $table->id();
            $table->string('nombre', 80);
            $table->string('proveedor', 20)->default('smtp'); // mailtrap | gmail | smtp (solo para mostrar)
            $table->string('host');
            $table->unsignedInteger('puerto')->default(587);
            $table->string('usuario')->nullable();
            $table->text('password')->nullable(); // cifrada
            $table->string('cifrado', 5)->nullable(); // tls | ssl | null
            $table->string('remitente_correo');
            $table->string('remitente_nombre')->nullable();
            $table->boolean('activo')->default(false);
            $table->timestamp('probado_en')->nullable();
            $table->boolean('prueba_ok')->nullable();
            $table->text('prueba_error')->nullable();
            $table->timestamps();
        });

        Schema::create('correos_enviados', function (Blueprint $table) {
            $table->id();
            $table->foreignId('id_canal')->nullable()->constrained('canales_correo')->nullOnDelete();
            $table->string('tipo', 30); // otp | invitacion | restablecer | prueba | otro
            $table->string('destinatario');
            $table->string('asunto')->nullable();
            $table->string('estado', 10)->default('fallido'); // enviado | fallido
            $table->timestamp('created_at')->nullable()->index();
        });

        Schema::create('uso_whatsapp', function (Blueprint $table) {
            $table->id();
            $table->string('instancia', 100);
            $table->date('fecha');
            $table->unsignedInteger('enviados')->default(0);
            $table->unsignedInteger('recibidos')->default(0);
            $table->unique(['instancia', 'fecha']);
            $table->index('fecha');
        });

        Schema::create('cuentas_waba', function (Blueprint $table) {
            $table->id();
            $table->string('nombre', 80);
            $table->string('waba_id', 40);
            $table->text('token'); // cifrado (token de usuario del sistema de Meta)
            $table->string('version', 10)->default('v23.0');
            $table->timestamps();
        });

        // Por si se guardó en caché "sin canal activo" antes de existir la tabla.
        \Illuminate\Support\Facades\Cache::forget('canal_correo_activo');
    }

    public function down(): void
    {
        Schema::dropIfExists('cuentas_waba');
        Schema::dropIfExists('uso_whatsapp');
        Schema::dropIfExists('correos_enviados');
        Schema::dropIfExists('canales_correo');

        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['usuario']);
            $table->dropColumn(['es_super_admin', 'usuario']);
        });
    }
};
