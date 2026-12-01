<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * Dispositivos (instancias de WhatsApp) de cada usuario.
     * La tabla se creó a mano en la base local; en una base nueva (producción) se crea aquí.
     */
    public function up(): void
    {
        if (Schema::hasTable('dispositivos')) {
            return;
        }

        Schema::create('dispositivos', function (Blueprint $table) {
            $table->id();
            $table->string('instancia')->nullable()->index();
            $table->foreignId('id_usuario')->nullable()->constrained('users')->nullOnDelete();
            $table->char('estado', 1)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dispositivos');
    }
};
