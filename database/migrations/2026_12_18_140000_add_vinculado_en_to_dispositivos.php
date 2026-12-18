<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Cuándo se vinculó el número (escaneo del QR). Las estadísticas cuentan desde ahí: el historial que WhatsApp
 * sincroniza al vincular no cuenta. No cambia en las reconexiones ni al volver a vincular el mismo número.
 * Los números que ya estaban conectados cuentan desde hoy (inicio del día en Lima).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('dispositivos', function (Blueprint $table) {
            $table->timestamp('vinculado_en')->nullable();
        });

        $hoy = now('America/Lima')->startOfDay()->setTimezone(config('app.timezone'));
        DB::table('dispositivos')->where(fn ($q) => $q->whereNotNull('numero')->orWhere('estado_conexion', 'open'))
            ->update(['vinculado_en' => $hoy]);
    }

    public function down(): void
    {
        Schema::table('dispositivos', function (Blueprint $table) {
            $table->dropColumn('vinculado_en');
        });
    }
};
