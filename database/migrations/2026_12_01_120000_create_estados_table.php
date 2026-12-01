<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * Historial de estados de WhatsApp publicados desde el panel.
     */
    public function up(): void
    {
        Schema::create('estados', function (Blueprint $table) {
            $table->id();
            $table->foreignId('id_usuario')->constrained('users')->cascadeOnDelete();
            $table->string('instancia');                      // nombre de la instancia en la API
            $table->string('tipo', 10);                       // text | image | video | audio
            $table->text('texto')->nullable();                // texto del estado o pie de foto/video
            $table->string('color_fondo', 9)->nullable();     // solo texto, ej. #7B1E2E
            $table->unsignedTinyInteger('fuente')->nullable(); // solo texto, 1-5
            $table->string('media_path')->nullable();         // archivo subido (disco local)
            $table->string('media_url', 2048)->nullable();    // o URL pública
            $table->string('media_mime')->nullable();
            $table->boolean('todos_contactos')->default(true);
            $table->json('destinatarios')->nullable();        // números si no es para todos
            $table->string('resultado', 10)->default('pendiente'); // pendiente | enviado | error
            $table->string('mensaje_id')->nullable();         // key.id que devuelve la API
            $table->text('error')->nullable();
            $table->timestamps();

            $table->index(['id_usuario', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('estados');
    }
};
