<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * CRM: cada cuenta arma sus embudos (ventas, soporte, tickets…) con sus etapas y campos propios.
 *  - casos: una oportunidad o ticket de un contacto dentro de un embudo. Un contacto puede tener varios casos.
 *  - caso_eventos: historial (creado, cambio de etapa, responsable, campos, notas, automatizaciones).
 *  - etapas.acciones / embudos.entrada: reservados para las automatizaciones (mensajes, reuniones).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('embudos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('id_cuenta')->constrained('users')->cascadeOnDelete();
            $table->string('nombre', 80);
            $table->string('descripcion')->nullable();
            $table->string('tipo', 20)->default('otro'); // ventas | soporte | tickets | otro (solo ícono y textos)
            $table->string('color', 20)->default('vino');
            $table->unsignedSmallInteger('orden')->default(0);
            $table->boolean('activo')->default(true);
            $table->json('campos')->nullable();  // [{clave, nombre, tipo: texto|numero|fecha|opcion, opciones: []}]
            $table->json('entrada')->nullable(); // automatizaciones: cómo entra un contacto (menú, palabras clave)
            $table->timestamps();
            $table->index(['id_cuenta', 'orden']);
        });

        Schema::create('etapas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('id_embudo')->constrained('embudos')->cascadeOnDelete();
            $table->string('nombre', 60);
            $table->string('color', 20)->default('gris');
            $table->unsignedSmallInteger('orden')->default(0);
            $table->string('tipo', 10)->default('abierta'); // abierta | ganada | perdida | cerrada
            $table->unsignedInteger('sla_horas')->nullable(); // tiempo máximo en la etapa (alertas, más adelante)
            $table->json('acciones')->nullable();             // automatizaciones al entrar a la etapa
            $table->timestamps();
            $table->index(['id_embudo', 'orden']);
        });

        Schema::create('casos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('id_cuenta')->constrained('users')->cascadeOnDelete();
            $table->foreignId('id_embudo')->constrained('embudos')->cascadeOnDelete();
            $table->foreignId('id_etapa')->constrained('etapas')->restrictOnDelete();
            $table->foreignId('id_contacto')->nullable()->constrained('contactos')->nullOnDelete();
            $table->string('instancia')->nullable(); // número por el que se atiende
            $table->string('titulo', 150);
            $table->foreignId('id_asignado')->nullable()->constrained('users')->nullOnDelete();
            $table->decimal('valor', 12, 2)->nullable();
            $table->string('prioridad', 10)->nullable(); // baja | media | alta | urgente
            $table->json('campos')->nullable();
            $table->string('estado', 10)->default('abierto'); // abierto | ganado | perdido | cerrado (sigue al tipo de la etapa)
            $table->timestamp('etapa_desde')->nullable();
            $table->timestamp('cerrado_en')->nullable();
            $table->foreignId('creado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['id_cuenta', 'id_embudo', 'estado']);
            $table->index(['id_etapa', 'estado']);
            $table->index(['id_contacto', 'estado']);
            $table->index(['id_asignado', 'estado']);
        });

        Schema::create('caso_eventos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('id_caso')->constrained('casos')->cascadeOnDelete();
            $table->foreignId('id_usuario')->nullable()->constrained('users')->nullOnDelete(); // null = sistema / automatización
            $table->string('tipo', 20); // creado | etapa | asignado | campo | nota | automatizacion
            $table->string('texto', 1000)->nullable();
            $table->json('datos')->nullable(); // {de, a, ...}
            $table->timestamp('created_at')->useCurrent();
            $table->index(['id_caso', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('caso_eventos');
        Schema::dropIfExists('casos');
        Schema::dropIfExists('etapas');
        Schema::dropIfExists('embudos');
    }
};
