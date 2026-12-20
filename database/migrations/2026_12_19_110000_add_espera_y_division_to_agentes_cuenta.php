<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Agente de IA más humano: cuánto espera a que el cliente termine de escribir y si divide las respuestas largas.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('agentes_cuenta', function (Blueprint $table) {
            $table->unsignedTinyInteger('espera_segundos')->default(10)->after('pausa_minutos');
            $table->boolean('dividir_mensajes')->default(true)->after('espera_segundos');
        });
    }

    public function down(): void
    {
        Schema::table('agentes_cuenta', function (Blueprint $table) {
            $table->dropColumn(['espera_segundos', 'dividir_mensajes']);
        });
    }
};
