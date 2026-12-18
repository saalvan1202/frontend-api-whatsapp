<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Nombre puesto a mano por el equipo: manda sobre el nombre de WhatsApp (pushName) en el chat y el CRM.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contactos', function (Blueprint $table) {
            $table->timestamp('nombre_editado_en')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('contactos', function (Blueprint $table) {
            $table->dropColumn('nombre_editado_en');
        });
    }
};
