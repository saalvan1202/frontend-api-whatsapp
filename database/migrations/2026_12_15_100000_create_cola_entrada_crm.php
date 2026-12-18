<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Cola de entrada del CRM:
 *  - Cada conversación nueva entra como caso en cola (estado "cola", sin embudo ni etapa) hasta que se identifica su tipo
 *    (palabras clave, IA o una persona) y pasa a un embudo.
 *  - casos.numero: correlativo por cuenta; con el prefijo del embudo forma el código del caso (VEN-0012).
 *  - casos.clasificacion: últimos mensajes del cliente y resultado de la clasificación.
 *  - crm_ajustes: si la cuenta usa la cola y la IA.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE casos ALTER COLUMN id_embudo DROP NOT NULL');
        DB::statement('ALTER TABLE casos ALTER COLUMN id_etapa DROP NOT NULL');

        Schema::table('casos', function (Blueprint $table) {
            $table->unsignedInteger('numero')->nullable()->after('id_cuenta');
            $table->json('clasificacion')->nullable()->after('campos');
        });

        // Numera los casos que ya existen.
        foreach (DB::table('casos')->orderBy('id')->get(['id', 'id_cuenta']) as $i => $c) {
            $n = DB::table('casos')->where('id_cuenta', $c->id_cuenta)->max('numero') + 1;
            DB::table('casos')->where('id', $c->id)->update(['numero' => $n]);
        }

        Schema::table('casos', function (Blueprint $table) {
            $table->unique(['id_cuenta', 'numero']);
        });

        Schema::table('embudos', function (Blueprint $table) {
            $table->string('prefijo', 6)->nullable()->after('nombre');
        });
        foreach (DB::table('embudos')->get(['id', 'nombre']) as $e) {
            DB::table('embudos')->where('id', $e->id)->update(['prefijo' => \App\Models\Embudo::prefijoDe($e->nombre)]);
        }

        Schema::create('crm_ajustes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('id_cuenta')->unique()->constrained('users')->cascadeOnDelete();
            $table->boolean('cola_activa')->default(false); // crear un caso por cada conversación nueva
            $table->boolean('ia_activa')->default(false);   // clasificar con IA los casos en cola
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('crm_ajustes');
        Schema::table('embudos', fn (Blueprint $table) => $table->dropColumn('prefijo'));
        Schema::table('casos', function (Blueprint $table) {
            $table->dropUnique(['id_cuenta', 'numero']);
            $table->dropColumn(['numero', 'clasificacion']);
        });
        DB::table('casos')->whereNull('id_embudo')->delete();
        DB::statement('ALTER TABLE casos ALTER COLUMN id_embudo SET NOT NULL');
        DB::statement('ALTER TABLE casos ALTER COLUMN id_etapa SET NOT NULL');
    }
};
