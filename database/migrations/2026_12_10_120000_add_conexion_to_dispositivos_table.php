<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Estado de conexión que informa la API por webhook (evento CONNECTION_UPDATE).
     */
    public function up(): void
    {
        Schema::table('dispositivos', function (Blueprint $table) {
            $table->string('estado_conexion', 20)->nullable()->after('estado'); // open | connecting | close | refused
            $table->string('numero', 30)->nullable()->after('estado_conexion');
            $table->string('nombre_perfil')->nullable()->after('numero');
            $table->text('foto')->nullable()->after('nombre_perfil');
            $table->timestamp('conectado_en')->nullable()->after('foto');
        });
    }

    public function down(): void
    {
        Schema::table('dispositivos', function (Blueprint $table) {
            $table->dropColumn(['estado_conexion', 'numero', 'nombre_perfil', 'foto', 'conectado_en']);
        });
    }
};
