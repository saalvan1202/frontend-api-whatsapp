<?php

namespace App\Http\Controllers;

use App\Models\Dispositivos;
use App\Models\Rol;
use App\Models\User;
use App\Notifications\InvitacionColaborador;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/**
 * Colaboradores de la cuenta. El admin crea su usuario, elige su área y sus números; le llega un correo para crear su contraseña.
 */
class UsuarioController extends Controller
{
    public function index()
    {
        $admin = Auth::user();

        $colaboradores = User::where('id_cuenta', $admin->id)
            ->with(['rol:id,nombre', 'dispositivosAsignados:id'])
            ->orderBy('name')
            ->get()
            ->map(fn (User $u) => [
                'id' => $u->id,
                'name' => $u->name,
                'apellido_paterno' => $u->apellido_paterno,
                'apellido_materno' => $u->apellido_materno,
                'email' => $u->email,
                'id_rol' => $u->id_rol,
                'area' => $u->rol?->nombre,
                'dispositivos' => $u->dispositivosAsignados->pluck('id'),
                'estado' => $u->estado ?? 'A',
                'pendiente' => $u->invitacionPendiente(),
                'invitacionVencida' => $u->invitacionPendiente() && $u->invitacion_expira?->isPast(),
                'creado' => $u->created_at?->toIso8601String(),
            ]);

        return Inertia::render('Usuarios', [
            'colaboradores' => $colaboradores,
            'areas' => Rol::where('id_cuenta', $admin->id)->orderBy('nombre')->get(['id', 'nombre']),
            'dispositivos' => $this->dispositivosCuenta(),
        ]);
    }

    public function store(Request $request)
    {
        $admin = Auth::user();
        $data = $this->validar($request);

        $token = Str::random(64);

        $user = DB::transaction(function () use ($admin, $data, $token) {
            $user = new User([
                'name' => $data['name'],
                'apellido_paterno' => $data['apellido_paterno'] ?? null,
                'apellido_materno' => $data['apellido_materno'] ?? null,
                'email' => Str::lower($data['email']),
                'password' => Hash::make(Str::random(40)), // se reemplaza al aceptar la invitación
                'estado' => 'A',
            ]);
            $user->forceFill([
                'id_cuenta' => $admin->id,
                'id_rol' => $data['id_rol'],
                'token_invitacion' => hash('sha256', $token),
                'invitacion_expira' => now()->addDays((int) config('auth.invitacion_dias', 3)),
            ])->save();

            $user->dispositivosAsignados()->sync($data['dispositivos']);

            return $user;
        });

        return $this->enviarInvitacion($user, $token, 'Colaborador creado.');
    }

    public function update(Request $request, User $usuario)
    {
        $this->propio($usuario);
        $data = $this->validar($request, $usuario);

        DB::transaction(function () use ($usuario, $data) {
            $usuario->fill([
                'name' => $data['name'],
                'apellido_paterno' => $data['apellido_paterno'] ?? null,
                'apellido_materno' => $data['apellido_materno'] ?? null,
                'estado' => $data['estado'] ?? $usuario->estado,
            ]);
            $usuario->forceFill(['id_rol' => $data['id_rol']])->save();
            $usuario->dispositivosAsignados()->sync($data['dispositivos']);
        });

        return back()->with('message', 'Colaborador actualizado.');
    }

    public function reenviar(User $usuario)
    {
        $this->propio($usuario);
        abort_unless($usuario->invitacionPendiente(), 422, 'Este colaborador ya activó su cuenta.');

        $token = Str::random(64);
        $usuario->forceFill([
            'token_invitacion' => hash('sha256', $token),
            'invitacion_expira' => now()->addDays((int) config('auth.invitacion_dias', 3)),
        ])->save();

        return $this->enviarInvitacion($usuario, $token, 'Invitación reenviada.');
    }

    public function destroy(User $usuario)
    {
        $this->propio($usuario);
        // Sus chats derivados quedan sin asignar (id_asignado → null).
        $usuario->delete();

        return back()->with('message', 'Colaborador eliminado.');
    }

    // ───────────────────────── Ayudantes ─────────────────────────

    private function propio(User $usuario): void
    {
        abort_unless($usuario->id_cuenta === Auth::id(), 404);
    }

    private function validar(Request $request, ?User $usuario = null): array
    {
        $cuenta = Auth::id();

        return $request->validate([
            'name' => 'required|string|max:120',
            'apellido_paterno' => 'nullable|string|max:120',
            'apellido_materno' => 'nullable|string|max:120',
            'email' => $usuario ? 'prohibited' : 'required|email|max:190|unique:users,email',
            'id_rol' => ['required', Rule::exists('roles', 'id')->where('id_cuenta', $cuenta)],
            'dispositivos' => 'required|array|min:1',
            'dispositivos.*' => [Rule::exists('dispositivos', 'id')->where('id_usuario', $cuenta)],
            'estado' => ['nullable', Rule::in(['A', 'I'])],
        ], [
            'email.unique' => 'Ese correo ya tiene una cuenta en el sistema.',
            'dispositivos.required' => 'Elige al menos un número.',
            'id_rol.required' => 'Elige un área.',
        ]);
    }

    private function enviarInvitacion(User $user, string $token, string $mensaje)
    {
        try {
            $user->notify(new InvitacionColaborador(
                $token,
                Auth::user()->nombreCompleto(),
                $user->rol?->nombre,
                (int) config('auth.invitacion_dias', 3),
            ));
        } catch (\Throwable $e) {
            Log::error('No se pudo enviar la invitación', ['usuario' => $user->id, 'error' => $e->getMessage()]);

            return back()->withErrors(['email' => "{$mensaje} Pero no se pudo enviar el correo: revisa la configuración de correo y reenvía la invitación."]);
        }

        return back()->with('message', "{$mensaje} Le enviamos un correo a {$user->email} para que cree su contraseña.");
    }

    private function dispositivosCuenta()
    {
        return Dispositivos::where('id_usuario', Auth::id())
            ->orderBy('created_at')
            ->get(['id', 'instancia', 'nombre_perfil', 'numero', 'canal'])
            ->map(fn ($d) => [
                'id' => $d->id,
                'nombre' => $d->esInstagram() ? 'Instagram '.$d->nombre_perfil : ($d->nombre_perfil ?: 'Dispositivo '.Str::limit($d->instancia, 8, '')),
                'numero' => $d->numero,
            ]);
    }
}
