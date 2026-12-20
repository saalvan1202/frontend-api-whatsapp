<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Agentes de IA que responden por WhatsApp.
 *  - agentes: plantillas que crea el super admin (instrucciones base + campos que llena la empresa).
 *  - agentes_cuenta: la copia de una empresa (cuenta) con su personalización: nombre, tono, datos, documentos y números.
 *    Las instrucciones base no se copian: se leen de la plantilla, así una mejora llega a todas las empresas.
 *  - agente_documentos: archivos de la empresa con el texto ya extraído (contexto del agente).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('agentes', function (Blueprint $table) {
            $table->id();
            $table->string('nombre', 120);
            $table->string('descripcion', 500)->nullable();
            $table->text('instrucciones');
            // [{clave, etiqueta, tipo: texto|largo, ayuda, requerido}]
            $table->json('campos')->nullable();
            $table->boolean('activo')->default(true);
            $table->timestamps();
        });

        Schema::create('agentes_cuenta', function (Blueprint $table) {
            $table->id();
            $table->foreignId('id_agente')->constrained('agentes')->cascadeOnDelete();
            $table->foreignId('id_cuenta')->constrained('users')->cascadeOnDelete();
            $table->string('nombre', 80);
            $table->string('tono', 30)->default('cercano');
            $table->string('tono_detalle', 500)->nullable();
            $table->json('datos')->nullable();
            $table->text('instrucciones')->nullable();
            $table->json('instancias')->nullable();
            $table->unsignedSmallInteger('pausa_minutos')->default(60);
            $table->string('mensaje_derivar', 500)->nullable();
            // activo = la empresa lo encendió; habilitado = el super admin lo permite (pausa desde la plataforma).
            $table->boolean('activo')->default(false);
            $table->boolean('habilitado')->default(true);
            $table->unsignedInteger('respuestas')->default(0);
            $table->timestamp('ultima_respuesta_en')->nullable();
            $table->foreignId('asignado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['id_agente', 'id_cuenta']);
            $table->index('id_cuenta');
        });

        Schema::create('agente_documentos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('id_agente_cuenta')->constrained('agentes_cuenta')->cascadeOnDelete();
            $table->string('nombre', 200);
            $table->string('ruta', 300);
            $table->string('mime', 120)->nullable();
            $table->unsignedInteger('tamano')->default(0);
            $table->longText('texto')->nullable();
            // procesando | listo | error
            $table->string('estado', 20)->default('procesando');
            $table->string('error', 300)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('agente_documentos');
        Schema::dropIfExists('agentes_cuenta');
        Schema::dropIfExists('agentes');
    }
};
