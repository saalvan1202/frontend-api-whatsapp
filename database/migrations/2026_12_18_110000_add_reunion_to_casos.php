<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Reuniones desde el embudo: la reunión puede ser de un caso, y una etapa con "agendar reunión"
 * deja el caso pendiente hasta que se agenda o se omite (reunion_omitida_en).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reuniones', function (Blueprint $table) {
            $table->foreignId('id_caso')->nullable()->after('id_usuario')->constrained('casos')->nullOnDelete();
        });

        Schema::table('casos', function (Blueprint $table) {
            $table->timestamp('reunion_omitida_en')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('casos', fn (Blueprint $table) => $table->dropColumn('reunion_omitida_en'));
        Schema::table('reuniones', function (Blueprint $table) {
            $table->dropConstrainedForeignId('id_caso');
        });
    }
};
