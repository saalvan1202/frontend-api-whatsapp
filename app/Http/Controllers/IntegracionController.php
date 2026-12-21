<?php

namespace App\Http\Controllers;

use App\Models\Dispositivos;
use App\Models\Integracion;
use App\Models\Reunion;
use App\Services\Google;
use App\Services\Instagram;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Inertia\Inertia;

/**
 * Integraciones de la cuenta (solo el admin). Google: OAuth para crear reuniones de Meet desde el chat.
 * Instagram: cada cuenta conectada es un "dispositivo" más (canal instagram) que responde en el Chat, el CRM y los agentes.
 */
class IntegracionController extends Controller
{
    public function __construct(private Google $google, private Instagram $instagram) {}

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
            'instagram' => [
                'configurado' => Instagram::configurado(),
                'redirectUri' => Instagram::redirectUri(),
                'cuentas' => Dispositivos::where('id_usuario', $cuenta)->where('canal', 'instagram')->with('instagram')->orderBy('id')->get()
                    ->map(fn (Dispositivos $d) => [
                        'instancia' => $d->instancia,
                        'usuario' => $d->instagram?->usuario,
                        'foto' => $d->foto,
                        'conectada' => $d->estado_conexion === 'open',
                        'venceEn' => $d->instagram?->token_expira_en?->toIso8601String(),
                        'conectadaEn' => $d->conectado_en?->toIso8601String(),
                    ]),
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

    // ───────────────────────── Instagram ─────────────────────────

    public function conectarInstagram(Request $request)
    {
        if (! Instagram::configurado()) {
            return back()->withErrors(['error' => 'Falta configurar INSTAGRAM_APP_ID e INSTAGRAM_APP_SECRET en el servidor.']);
        }

        $state = Str::random(40);
        $request->session()->put('instagram_oauth_state', $state);

        return Inertia::location($this->instagram->urlAutorizacion($state));
    }

    public function callbackInstagram(Request $request)
    {
        $esperado = $request->session()->pull('instagram_oauth_state');

        // Meta explica el fallo en error_message (configuración) o error_description (la persona canceló).
        if ($detalle = $request->query('error_message')) {
            return redirect()->route('integraciones')->withErrors(['error' => 'Meta no permitió conectar: '.Str::limit((string) $detalle, 300)]);
        }
        if ($request->query('error')) {
            return redirect()->route('integraciones')->withErrors(['error' => 'No se conectó Instagram: se canceló el permiso.']);
        }
        if (! $esperado || ! hash_equals($esperado, (string) $request->query('state')) || ! $request->query('code')) {
            return redirect()->route('integraciones')->withErrors(['error' => 'La respuesta de Instagram no es válida. Intenta conectar de nuevo.']);
        }

        try {
            // Instagram agrega "#_" al final del código.
            $dispositivos = $this->instagram->conectar(Auth::user()->cuentaId(), Auth::id(), Str::before((string) $request->query('code'), '#'));
        } catch (\Throwable $e) {
            report($e);

            return redirect()->route('integraciones')->withErrors(['error' => $e->getMessage()]);
        }
        Cache::forget('dashboard:'.Auth::id());

        return redirect()->route('integraciones')->with('message', 'Instagram '.collect($dispositivos)->pluck('nombre_perfil')->join(', ', ' y ').' conectado. Sus mensajes directos llegan al Chat.');
    }

    public function desconectarInstagram(string $instancia)
    {
        $dispositivo = Dispositivos::where('id_usuario', Auth::user()->cuentaId())->where('canal', 'instagram')
            ->where('instancia', $instancia)->firstOrFail();
        $nombre = $dispositivo->nombre_perfil;
        $this->instagram->desconectar($dispositivo);

        return back()->with('message', "Instagram {$nombre} desconectado.");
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
