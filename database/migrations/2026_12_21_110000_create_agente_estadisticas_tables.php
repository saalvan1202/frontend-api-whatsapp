<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Agentes de IA:
 *  - agente_dias: resumen por día (hora de Lima) de los turnos que ya se borraron de agente_registros.
 *  - agente_mensajes: qué mensajes enviados escribió la IA (etiqueta en el chat). Sin FK: la etiqueta queda aunque se
 *    quite el agente.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('agente_dias', function (Blueprint $table) {
            $table->id();
            $table->foreignId('id_agente_cuenta')->constrained('agentes_cuenta')->cascadeOnDelete();
            $table->date('fecha');
            foreach (['recibidos', 'respondidos', 'respuestas', 'derivados', 'fallas', 'sin_responder', 'conversaciones'] as $c) {
                $table->unsignedInteger($c)->default(0);
            }
            $table->unsignedBigInteger('ms')->default(0);
            $table->unique(['id_agente_cuenta', 'fecha']);
        });

        Schema::create('agente_mensajes', function (Blueprint $table) {
            $table->id();
            $table->string('instancia');
            $table->string('id_mensaje', 120);
            $table->string('agente', 80);
            $table->timestamp('created_at')->nullable()->index();
            $table->unique(['instancia', 'id_mensaje']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('agente_mensajes');
        Schema::dropIfExists('agente_dias');
    }
};
