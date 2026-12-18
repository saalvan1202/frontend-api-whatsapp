<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Contactos de cada cuenta (base del CRM).
 *  - jid: como lo lista la API en los chats. Casi siempre "...@lid"; a veces "<número>@s.whatsapp.net".
 *  - telefono: el número real (solo dígitos). El webhook lo trae en remoteJidAlt; puede faltar en contactos viejos.
 * Se llenan solos con cada mensaje (webhook) y al abrir un caso desde el chat.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contactos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('id_cuenta')->constrained('users')->cascadeOnDelete();
            $table->string('jid', 120);
            $table->string('telefono', 20)->nullable();
            $table->string('nombre')->nullable();
            $table->string('correo')->nullable();
            $table->timestamp('ultimo_mensaje_en')->nullable();
            $table->timestamps();

            $table->unique(['id_cuenta', 'jid']);
            $table->index(['id_cuenta', 'telefono']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('contactos');
    }
};
