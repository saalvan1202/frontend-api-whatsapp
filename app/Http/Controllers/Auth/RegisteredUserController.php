<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\WhatsappSistema;
use App\Providers\RouteServiceProvider;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules;
use Inertia\Inertia;
use Inertia\Response;

class RegisteredUserController extends Controller
{
    /**
     * Display the registration view.
     */
    public function create(): Response
    {
        return Inertia::render('Auth/RegisterIndex');
    }

    /**
     * Handle an incoming registration request.
     *
     * @throws \Illuminate\Validation\ValidationException
     */
    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'apellido_paterno' => 'required|string|max:255',
            'apellido_materno' => 'required|string|max:255',
            'email' => 'required|string|lowercase|email|max:255|unique:' . User::class,
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
            'telefono' => ['required', 'string', 'max:25', function ($attr, $valor, $fail) {
                if (! WhatsappSistema::normalizar($valor)) {
                    $fail('Escribe un celular válido con código de país (ej: 51 999 999 999).');
                }
            }],
        ]);

        $user = User::create([
            'name' => $request->name,
            'email' => $request->email,
            'apellido_paterno' => $request->apellido_paterno,
            'apellido_materno' => $request->apellido_materno,
            'password' => Hash::make($request->password),
            'telefono' => WhatsappSistema::normalizar($request->telefono),
        ]);

        event(new Registered($user));

        Auth::login($user);

        // Confirmación por WhatsApp desde el número del negocio, después de responder (no demora el registro).
        $id = $user->id;
        dispatch(function () use ($id) {
            if ($u = User::find($id)) {
                app(WhatsappSistema::class)->confirmarCuenta($u);
            }
        })->afterResponse();

        return redirect(RouteServiceProvider::HOME);
    }
}
