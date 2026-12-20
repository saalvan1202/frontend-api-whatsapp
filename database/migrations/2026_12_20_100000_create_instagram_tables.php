<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Instagram (mensajes directos por la API oficial de Meta, "Instagram API with Instagram Login").
 * Cada cuenta de Instagram conectada es un dispositivo más (canal = instagram): así reutiliza permisos, chat, CRM y agentes.
 * Meta no guarda un historial que podamos consultar como Evolution, así que los mensajes se guardan aquí.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('dispositivos', function (Blueprint $table) {
            $table->string('canal', 20)->default('whatsapp')->index();
        });

        Schema::create('cuentas_instagram', function (Blueprint $table) {
            $table->id();
            $table->foreignId('id_dispositivo')->unique()->constrained('dispositivos')->cascadeOnDelete();
            $table->string('ig_id', 40)->unique(); // user_id de la cuenta profesional (entry.id del webhook)
            $table->string('usuario', 100)->nullable();
            $table->text('token'); // cifrado
            $table->timestamp('token_expira_en')->nullable();
            $table->foreignId('conectado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('instagram_mensajes', function (Blueprint $table) {
            $table->id();
            $table->string('instancia', 60);
            $table->string('jid', 80); // {IGSID}@instagram
            $table->string('clave', 40)->unique(); // id corto y estable (sha1 del mid): es el key.id del chat
            $table->text('mid');
            $table->boolean('de_mi')->default(false);
            $table->string('tipo', 20)->default('texto'); // texto | imagen | video | audio | documento
            $table->text('texto')->nullable();
            $table->text('media_url')->nullable();
            $table->string('mime', 100)->nullable();
            $table->string('estado', 20)->nullable(); // enviado | leido (solo los nuestros)
            $table->timestamp('enviado_en');
            $table->timestamps();

            $table->index(['instancia', 'jid', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('instagram_mensajes');
        Schema::dropIfExists('cuentas_instagram');
        Schema::table('dispositivos', fn (Blueprint $table) => $table->dropColumn('canal'));
    }
};
