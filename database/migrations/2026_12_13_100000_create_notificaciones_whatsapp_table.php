<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Número del negocio (el único del super admin): mensajes que envía el sistema
 * (confirmación de cuenta, recordatorios, códigos) y el teléfono del cliente al registrarse.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('telefono', 20)->nullable(); // solo dígitos, con código de país (51999999999)
        });

        Schema::create('notificaciones_whatsapp', function (Blueprint $table) {
            $table->id();
            $table->foreignId('id_usuario')->nullable()->constrained('users')->nullOnDelete(); // a quién se le envió
            $table->string('tipo', 30); // confirmacion | recordatorio | otp | prueba
            $table->string('destinatario', 20);
            $table->string('estado', 10); // enviado | fallido
            $table->text('error')->nullable();
            $table->timestamp('created_at')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notificaciones_whatsapp');
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('telefono'));
    }
};
