<?php

namespace App\Http\Controllers;

use App\Models\Rol;
use App\Support\Permisos;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/**
 * Áreas de la cuenta (Soporte, Ventas…) y sus permisos.
 */
class RolController extends Controller
{
    public function index()
    {
        $roles = Rol::where('id_cuenta', Auth::id())
            ->withCount('usuarios')
            ->orderBy('nombre')
            ->get(['id', 'nombre', 'descripcion', 'permisos', 'estado']);

        return Inertia::render('Roles', [
            'roles' => $roles,
            'catalogo' => Permisos::catalogo(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validar($request);

        Rol::create($data + [
            'id_cuenta' => Auth::id(),
            'slug' => Str::slug($data['nombre']),
            'estado' => 'A',
        ]);

        return back()->with('message', 'Área creada.');
    }

    public function update(Request $request, Rol $rol)
    {
        $this->propio($rol);
        $data = $this->validar($request, $rol);

        $rol->update($data + ['slug' => Str::slug($data['nombre'])]);

        return back()->with('message', 'Área actualizada.');
    }

    public function destroy(Rol $rol)
    {
        $this->propio($rol);

        if ($rol->usuarios()->exists()) {
            return back()->withErrors(['error' => 'Esta área tiene colaboradores. Cámbialos de área antes de eliminarla.']);
        }

        $rol->delete();

        return back()->with('message', 'Área eliminada.');
    }

    private function propio(Rol $rol): void
    {
        abort_unless($rol->id_cuenta === Auth::id(), 404);
    }

    private function validar(Request $request, ?Rol $rol = null): array
    {
        return $request->validate([
            'nombre' => [
                'required', 'string', 'max:60',
                Rule::unique('roles', 'nombre')->where('id_cuenta', Auth::id())->ignore($rol?->id),
            ],
            'descripcion' => 'nullable|string|max:190',
            'permisos' => 'present|array',
            'permisos.*' => ['string', Rule::in(Permisos::claves())],
        ], [
            'nombre.unique' => 'Ya tienes un área con ese nombre.',
        ]);
    }
}
