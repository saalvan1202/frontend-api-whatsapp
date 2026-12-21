<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Registro de los agentes de IA: una fila por turno del cliente con lo que pasó (respondió, falló o no respondió y por
 * qué). Se borra solo a los RegistroAgente::DIAS días (agentes:limpiar-registros).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('agente_registros', function (Blueprint $table) {
            $table->id();
            $table->foreignId('id_agente_cuenta')->constrained('agentes_cuenta')->cascadeOnDelete();
            $table->string('origen', 10)->default('chat'); // chat | prueba
            $table->string('instancia')->nullable();
            $table->string('jid')->nullable();
            $table->string('nombre')->nullable();
            // esperando | reintentando | respondio | derivo | error | omitido
            $table->string('estado', 15);
            $table->string('motivo', 30)->nullable();
            $table->string('detalle', 500)->nullable();
            $table->string('pregunta', 300)->nullable();
            $table->string('respuesta', 500)->nullable();
            $table->unsignedSmallInteger('mensajes')->default(1);
            $table->unsignedInteger('ms')->nullable();
            // Token del turno (AgenteIa): enlaza el aviso del webhook con el resultado del job.
            $table->string('token', 20)->nullable()->index();
            $table->timestamps();

            $table->index(['id_agente_cuenta', 'id']);
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('agente_registros');
    }
};
