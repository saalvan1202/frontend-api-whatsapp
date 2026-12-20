<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Eventos de los agentes de IA (p. ej. "Funcional", lunes a sábado 9:00):
 *  - agentes.capacidades: lo que el super admin habilita en la plantilla (eventos, admin).
 *  - agentes_cuenta.admins: números que pueden manejar el bot por WhatsApp; habituales_minimo: inscripciones en 30 días.
 *  - agente_eventos: los eventos de la empresa con su recordatorio automático.
 *  - agente_inscripciones: quién va a qué evento qué día (una por persona, evento y fecha).
 *  - agente_recordatorios: envíos programados (automáticos, desde el panel o pedidos por el admin del bot).
 *  - contactos.recordatorios_baja_en: respondió BAJA, no recibe más recordatorios.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('agentes', function (Blueprint $table) {
            $table->json('capacidades')->nullable()->after('campos');
        });

        Schema::table('agentes_cuenta', function (Blueprint $table) {
            $table->json('admins')->nullable()->after('instancias');
            $table->unsignedTinyInteger('habituales_minimo')->default(3)->after('admins');
        });

        Schema::table('contactos', function (Blueprint $table) {
            $table->timestamp('recordatorios_baja_en')->nullable();
        });

        Schema::create('agente_eventos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('id_agente_cuenta')->constrained('agentes_cuenta')->cascadeOnDelete();
            $table->string('nombre', 120);
            $table->string('descripcion', 1000)->nullable();
            // Días ISO: 1 = lunes … 7 = domingo. Hora local de Lima, "HH:MM".
            $table->json('dias');
            $table->string('hora', 5);
            $table->unsignedSmallInteger('duracion_minutos')->default(60);
            $table->unsignedSmallInteger('cupo')->nullable();
            $table->boolean('promocionar')->default(true);
            $table->boolean('activo')->default(true);
            // {activo, minutos_antes, destinatarios: inscritos|habituales|ambos, texto}
            $table->json('recordatorio')->nullable();
            $table->timestamps();
        });

        Schema::create('agente_inscripciones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('id_evento')->constrained('agente_eventos')->cascadeOnDelete();
            $table->date('fecha');
            $table->foreignId('id_contacto')->nullable()->constrained('contactos')->nullOnDelete();
            $table->string('nombre', 120);
            $table->string('telefono', 20)->nullable();
            // bot | manual | admin
            $table->string('origen', 10)->default('bot');
            $table->timestamps();

            $table->unique(['id_evento', 'fecha', 'id_contacto']);
            $table->index(['id_evento', 'fecha']);
        });

        Schema::create('agente_recordatorios', function (Blueprint $table) {
            $table->id();
            $table->foreignId('id_agente_cuenta')->constrained('agentes_cuenta')->cascadeOnDelete();
            $table->foreignId('id_evento')->nullable()->constrained('agente_eventos')->cascadeOnDelete();
            $table->date('fecha_evento')->nullable();
            $table->timestamp('enviar_en');
            $table->text('texto');
            // inscritos | habituales | ambos
            $table->string('destinatarios', 12)->default('ambos');
            // pendiente | enviando | enviado | cancelado | vencido
            $table->string('estado', 12)->default('pendiente');
            // automatico | panel | admin
            $table->string('origen', 12)->default('panel');
            $table->unsignedInteger('total')->default(0);
            $table->unsignedInteger('enviados')->default(0);
            $table->unsignedInteger('fallidos')->default(0);
            $table->foreignId('creado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['estado', 'enviar_en']);
            $table->index(['id_evento', 'fecha_evento', 'origen']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('agente_recordatorios');
        Schema::dropIfExists('agente_inscripciones');
        Schema::dropIfExists('agente_eventos');
        Schema::table('contactos', fn (Blueprint $t) => $t->dropColumn('recordatorios_baja_en'));
        Schema::table('agentes_cuenta', fn (Blueprint $t) => $t->dropColumn(['admins', 'habituales_minimo']));
        Schema::table('agentes', fn (Blueprint $t) => $t->dropColumn('capacidades'));
    }
};
