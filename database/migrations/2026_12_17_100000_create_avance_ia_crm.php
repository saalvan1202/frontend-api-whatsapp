<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Seguimiento con IA y automatizaciones del CRM:
 *  - crm_ajustes.descartar_personales: la IA aparta las charlas personales (caso en estado "descartado", pestaña Descartadas).
 *  - crm_ajustes.reevaluar_descartadas: si quien fue descartado vuelve a escribir, se evalúa de nuevo (si no, queda descartado).
 *  - embudos.avance: {modo: apagado|sugerir|automatico, cerrar: bool, respuestas: bool} — la IA mueve o sugiere la etapa.
 *  - etapas.criterio: cuándo entra un caso a la etapa (lo lee la IA). etapas.acciones: mensajes automáticos al entrar.
 *  - casos.avance: últimos mensajes de la conversación, sugerencia de la IA, último movimiento de la IA y consultas del día.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('crm_ajustes', function (Blueprint $table) {
            $table->boolean('descartar_personales')->default(true)->after('ia_activa');
            $table->boolean('reevaluar_descartadas')->default(false)->after('descartar_personales');
        });

        Schema::table('embudos', function (Blueprint $table) {
            $table->json('avance')->nullable()->after('entrada');
        });

        Schema::table('etapas', function (Blueprint $table) {
            $table->string('criterio', 300)->nullable()->after('tipo');
        });

        Schema::table('casos', function (Blueprint $table) {
            $table->json('avance')->nullable()->after('clasificacion');
        });
    }

    public function down(): void
    {
        Schema::table('casos', fn (Blueprint $table) => $table->dropColumn('avance'));
        Schema::table('etapas', fn (Blueprint $table) => $table->dropColumn('criterio'));
        Schema::table('embudos', fn (Blueprint $table) => $table->dropColumn('avance'));
        Schema::table('crm_ajustes', fn (Blueprint $table) => $table->dropColumn(['descartar_personales', 'reevaluar_descartadas']));
    }
};
