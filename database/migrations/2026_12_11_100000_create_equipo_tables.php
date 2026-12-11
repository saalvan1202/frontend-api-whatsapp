<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Equipo de trabajo por cuenta:
 *  - Una cuenta es un usuario administrador (users.id_cuenta = null). Sus colaboradores tienen id_cuenta = id del admin.
 *  - Cada colaborador tiene un área (roles) con permisos y acceso solo a algunos dispositivos (dispositivo_usuario).
 *  - Los chats se derivan a colaboradores (chat_asignaciones) y llevan notas internas (chat_notas).
 *  - La sesión se valida con un código OTP por correo; los navegadores validados quedan confiables (dispositivos_confiables).
 */
return new class extends Migration
{
    public function up(): void
    {
        // Áreas: ahora pertenecen a una cuenta y guardan sus permisos.
        Schema::table('roles', function (Blueprint $table) {
            $table->foreignId('id_cuenta')->nullable()->after('id')->constrained('users')->cascadeOnDelete();
            $table->string('descripcion')->nullable()->after('nombre');
            $table->json('permisos')->nullable()->after('slug');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('id_cuenta')->nullable()->after('id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('id_rol')->nullable()->after('id_cuenta')->constrained('roles')->nullOnDelete();
            $table->string('token_invitacion', 64)->nullable()->unique();
            $table->timestamp('invitacion_expira')->nullable();
            // A = activo, I = desactivado por el admin. Las bases nuevas ya la traen desde create_users_table.
            if (! Schema::hasColumn('users', 'estado')) {
                $table->char('estado', 1)->default('A');
            }
        });

        // Dispositivos (números) a los que tiene acceso cada colaborador.
        Schema::create('dispositivo_usuario', function (Blueprint $table) {
            $table->id();
            $table->foreignId('id_dispositivo')->constrained('dispositivos')->cascadeOnDelete();
            $table->foreignId('id_usuario')->constrained('users')->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['id_dispositivo', 'id_usuario']);
        });

        Schema::create('dispositivos_confiables', function (Blueprint $table) {
            $table->id();
            $table->foreignId('id_usuario')->constrained('users')->cascadeOnDelete();
            $table->string('token', 64)->unique(); // sha256 del valor de la cookie
            $table->string('agente')->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamp('ultimo_uso')->nullable();
            $table->timestamp('expira_en');
            $table->timestamps();
        });

        // Un chat (instancia + jid) derivado a un usuario del equipo.
        Schema::create('chat_asignaciones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('id_cuenta')->constrained('users')->cascadeOnDelete();
            $table->string('instancia')->index();
            $table->string('jid', 120);
            $table->foreignId('id_asignado')->nullable()->constrained('users')->nullOnDelete();
            $table->string('estado', 12)->default('abierto'); // abierto | resuelto
            $table->foreignId('asignado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('resuelto_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('resuelto_en')->nullable();
            $table->timestamps();
            $table->unique(['instancia', 'jid']);
        });

        // Notas internas y eventos (derivado, resuelto, reabierto) de cada chat. El cliente no los ve.
        Schema::create('chat_notas', function (Blueprint $table) {
            $table->id();
            $table->string('instancia')->index();
            $table->string('jid', 120);
            $table->foreignId('id_usuario')->nullable()->constrained('users')->nullOnDelete();
            $table->string('tipo', 12)->default('nota'); // nota | derivado | resuelto | reabierto
            $table->text('texto')->nullable();
            $table->timestamps();
            $table->index(['instancia', 'jid']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('chat_notas');
        Schema::dropIfExists('chat_asignaciones');
        Schema::dropIfExists('dispositivos_confiables');
        Schema::dropIfExists('dispositivo_usuario');

        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('id_rol');
            $table->dropConstrainedForeignId('id_cuenta');
            $table->dropColumn(['token_invitacion', 'invitacion_expira', 'estado']);
        });

        Schema::table('roles', function (Blueprint $table) {
            $table->dropConstrainedForeignId('id_cuenta');
            $table->dropColumn(['descripcion', 'permisos']);
        });
    }
};
