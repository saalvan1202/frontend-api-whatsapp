<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Descripción del caso: qué pide el cliente (la escribe la IA al clasificar, o una persona). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('casos', function (Blueprint $table) {
            $table->text('descripcion')->nullable()->after('titulo');
        });
    }

    public function down(): void
    {
        Schema::table('casos', fn (Blueprint $table) => $table->dropColumn('descripcion'));
    }
};
