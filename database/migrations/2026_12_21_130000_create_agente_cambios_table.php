<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * - agente_eventos.fecha: evento de una sola fecha (null = se repite cada semana según "dias").
 * - agente_cambios: lo que un administrador del bot cambió por WhatsApp, con el valor anterior.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('agente_eventos', function (Blueprint $table) {
            $table->date('fecha')->nullable()->after('dias');
        });

        Schema::create('agente_cambios', function (Blueprint $table) {
            $table->id();
            $table->foreignId('id_agente_cuenta')->constrained('agentes_cuenta')->cascadeOnDelete();
            // dato | evento
            $table->string('tipo', 10);
            // Qué se cambió: la etiqueta del dato o el nombre del evento.
            $table->string('que', 120);
            $table->text('antes')->nullable();
            $table->text('despues')->nullable();
            $table->string('autor', 160)->nullable();
            $table->timestamps();

            $table->index(['id_agente_cuenta', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('agente_cambios');
        Schema::table('agente_eventos', fn (Blueprint $t) => $t->dropColumn('fecha'));
    }
};
