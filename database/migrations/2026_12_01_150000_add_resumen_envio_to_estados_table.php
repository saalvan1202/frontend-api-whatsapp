<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * Resumen del envío que devuelve la API de estados (success / total / enviados / fallidos).
     * resultado pasa a admitir también 'parcial' (respuesta 207).
     */
    public function up(): void
    {
        Schema::table('estados', function (Blueprint $table) {
            $table->unsignedInteger('total')->nullable()->after('resultado');
            $table->unsignedInteger('enviados')->nullable()->after('total');
            $table->unsignedInteger('fallidos')->nullable()->after('enviados');
            $table->json('numeros_fallidos')->nullable()->after('fallidos');
            $table->json('motivos')->nullable()->after('numeros_fallidos');
        });
    }

    public function down(): void
    {
        Schema::table('estados', function (Blueprint $table) {
            $table->dropColumn(['total', 'enviados', 'fallidos', 'numeros_fallidos', 'motivos']);
        });
    }
};
