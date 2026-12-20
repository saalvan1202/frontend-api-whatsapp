<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // create_users_table ya incluye estas columnas en bases nuevas: solo se agregan si faltan.
        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'apellido_paterno')) {
                $table->string('apellido_paterno')->nullable();
            }
            if (! Schema::hasColumn('users', 'apellido_materno')) {
                $table->string('apellido_materno')->nullable();
            }
            if (! Schema::hasColumn('users', 'estado')) {
                $table->char('estado', 1)->nullable()->default('A');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn([
                'apellido_paterno',
                'apellido_materno',
                'estado',
            ]);
        });
    }
};
