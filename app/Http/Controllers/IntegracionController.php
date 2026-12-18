<?php

namespace App\Http\Controllers;

use App\Models\Integracion;
use App\Models\Reunion;
use App\Services\Google;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Inertia\Inertia;

/**
 * Integraciones de la cuenta (solo el admin). Google: OAuth para crear reuniones de Meet desde el chat.
 */
class IntegracionController extends Controller
{
    public function __construct(private Google $google) {}

    public function index()
    {
        $cuenta = Auth::user()->cuentaId();
        $google = Integracion::google($cuenta);

        return Inertia::render('Integraciones', [
            'google' => [
                'configurado' => Google::configurado(),
                'conectado' => (bool) $google,
                'email' => $google?->email,
                'conectadoEn' => $google?->updated_at?->toIso8601String(),
                'redirectUri' => Google::redirectUri(),
            ],
            'reuniones' => Reunion::where('id_cuenta', $cuenta)
                ->with('usuario:id,name,apellido_paterno')
                ->orderByDesc('inicio')
                ->limit(30)
                ->get()
                ->map->resumen(),
        ]);
    }

    public function conectarGoogle(Request $request)
    {
        if (! Google::configurado()) {
            return back()->withErrors(['error' => 'Falta configurar GOOGLE_CLIENT_ID y GOOGLE_CLIENT_SECRET en el servidor.']);
        }

        $state = Str::random(40);
        $request->session()->put('google_oauth_state', $state);

        return Inertia::location($this->google->urlAutorizacion($state));
    }

    public function callbackGoogle(Request $request)
    {
        $esperado = $request->session()->pull('google_oauth_state');

        if ($request->query('error')) {
            return redirect()->route('integraciones')->withErrors(['error' => 'No se conectó Google: se canceló el permiso.']);
        }
        if (! $esperado || ! hash_equals($esperado, (string) $request->query('state')) || ! $request->query('code')) {
            return redirect()->route('integraciones')->withErrors(['error' => 'La respuesta de Google no es válida. Intenta conectar de nuevo.']);
        }

        try {
            $integracion = $this->google->conectar(Auth::user()->cuentaId(), Auth::id(), (string) $request->query('code'));
        } catch (\Throwable $e) {
            report($e);

            return redirect()->route('integraciones')->withErrors(['error' => $e->getMessage()]);
        }

        return redirect()->route('integraciones')->with('message', 'Google conectado'.($integracion->email ? " ({$integracion->email})" : '').'. Ya puedes crear reuniones desde el chat.');
    }

    public function desconectarGoogle()
    {
        $integracion = Integracion::google(Auth::user()->cuentaId());
        if ($integracion) {
            $this->google->desconectar($integracion);
        }

        return back()->with('message', 'Google desconectado.');
    }
}
