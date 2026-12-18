<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Integraciones de la cuenta (por ahora Google: Calendar + Meet) y las reuniones creadas desde el chat.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('integraciones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('id_cuenta')->constrained('users')->cascadeOnDelete(); // admin de la cuenta
            $table->string('proveedor', 20); // google
            $table->string('email')->nullable(); // cuenta conectada
            $table->text('access_token')->nullable(); // cifrado
            $table->text('refresh_token')->nullable(); // cifrado
            $table->timestamp('expira_en')->nullable();
            $table->foreignId('conectado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['id_cuenta', 'proveedor']);
        });

        Schema::create('reuniones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('id_cuenta')->constrained('users')->cascadeOnDelete();
            $table->foreignId('id_usuario')->nullable()->constrained('users')->nullOnDelete(); // quién la creó
            $table->string('instancia', 100)->nullable();
            $table->string('jid', 120)->nullable();
            $table->string('titulo', 200);
            $table->timestamp('inicio');
            $table->timestamp('fin');
            $table->string('enlace', 300)->nullable(); // Google Meet
            $table->string('enlace_calendario', 500)->nullable();
            $table->string('evento_id', 200)->nullable();
            $table->timestamp('enviado_en')->nullable(); // enlace enviado por WhatsApp
            $table->timestamps();
            $table->index(['id_cuenta', 'inicio']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reuniones');
        Schema::dropIfExists('integraciones');
    }
};
