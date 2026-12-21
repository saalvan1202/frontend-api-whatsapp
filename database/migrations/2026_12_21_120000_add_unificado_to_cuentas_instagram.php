<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Cuentas conectadas con "Unified login" de Meta (graph.facebook.com); las demás usan el inicio de sesión de Instagram.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cuentas_instagram', fn (Blueprint $table) => $table->boolean('unificado')->default(false));
    }

    public function down(): void
    {
        Schema::table('cuentas_instagram', fn (Blueprint $table) => $table->dropColumn('unificado'));
    }
};
