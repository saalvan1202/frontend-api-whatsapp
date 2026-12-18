<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Mensajes sin ver de cada chat, contados por Hilead (el número de la API no baja cuando se lee en el celular).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('chat_lecturas', function (Blueprint $table) {
            $table->id();
            $table->string('instancia', 100);
            $table->string('jid', 120);
            $table->unsignedInteger('no_leidos')->default(0);
            $table->timestamp('ultimo_recibido_en')->nullable();
            $table->timestamp('leido_en')->nullable();
            $table->timestamps();

            $table->unique(['instancia', 'jid']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('chat_lecturas');
    }
};
