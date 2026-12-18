<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Coordinador de entrada y notificaciones:
 *  - crm_ajustes.id_coordinador: recibe todos los casos nuevos de la cola; los deriva o los resuelve él.
 *  - crm_ajustes.derivacion: qué hace la IA al identificar el embudo (manual | sugerir | automatico).
 *  - crm_ajustes.minutos_pendiente: a los cuántos minutos se avisa un caso sin atender (0 = no avisar).
 *  - embudos.id_responsable: a quién se derivan los casos de ese embudo.
 *  - casos.avisos: recordatorios de "pendiente" ya enviados (para no repetirlos).
 *  - chat_lecturas.esperando_desde: primer mensaje del cliente que nadie respondió todavía.
 *  - notifications: notificaciones del panel (campanita), tabla estándar de Laravel.
 *  - suscripciones_push: navegadores / celulares de cada persona que aceptaron notificaciones push.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('crm_ajustes', function (Blueprint $table) {
            $table->foreignId('id_coordinador')->nullable()->after('reevaluar_descartadas')->constrained('users')->nullOnDelete();
            $table->string('derivacion', 12)->default('sugerir')->after('id_coordinador');
            $table->unsignedSmallInteger('minutos_pendiente')->default(30)->after('derivacion');
        });

        Schema::table('embudos', function (Blueprint $table) {
            $table->foreignId('id_responsable')->nullable()->after('avance')->constrained('users')->nullOnDelete();
        });

        Schema::table('casos', function (Blueprint $table) {
            $table->json('avisos')->nullable()->after('avance');
        });

        Schema::table('chat_lecturas', function (Blueprint $table) {
            $table->timestamp('esperando_desde')->nullable()->after('ultimo_recibido_en');
        });

        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->morphs('notifiable');
            $table->text('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });

        Schema::create('suscripciones_push', function (Blueprint $table) {
            $table->id();
            $table->foreignId('id_usuario')->constrained('users')->cascadeOnDelete();
            $table->text('endpoint');
            $table->char('endpoint_hash', 64)->unique();
            $table->string('p256dh', 255);
            $table->string('auth', 255);
            $table->string('agente', 255)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('suscripciones_push');
        Schema::dropIfExists('notifications');
        Schema::table('chat_lecturas', fn (Blueprint $table) => $table->dropColumn('esperando_desde'));
        Schema::table('casos', fn (Blueprint $table) => $table->dropColumn('avisos'));
        Schema::table('embudos', fn (Blueprint $table) => $table->dropConstrainedForeignId('id_responsable'));
        Schema::table('crm_ajustes', function (Blueprint $table) {
            $table->dropConstrainedForeignId('id_coordinador');
            $table->dropColumn(['derivacion', 'minutos_pendiente']);
        });
    }
};
