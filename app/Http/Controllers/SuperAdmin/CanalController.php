<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Models\CanalCorreo;
use App\Models\CorreoEnviado;
use App\Models\Dispositivos;
use App\Services\EvolutionApi;
use App\Services\WhatsappSistema;
use App\Support\CorreoSistema;
use App\Support\UsoWhatsapp;
use Carbon\CarbonPeriod;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/**
 * Canales de envío de la plataforma: correo (cuentas SMTP gestionadas aquí) y WhatsApp (la API).
 */
class CanalController extends Controller
{
    private const DIAS = 30;

    // Valores por defecto de cada proveedor para el formulario.
    public const PROVEEDORES = [
        'mailtrap' => ['nombre' => 'Mailtrap', 'host' => 'live.smtp.mailtrap.io', 'puerto' => 587, 'cifrado' => 'tls', 'usuario' => 'api'],
        'gmail' => ['nombre' => 'Gmail', 'host' => 'smtp.gmail.com', 'puerto' => 587, 'cifrado' => 'tls', 'usuario' => ''],
        'smtp' => ['nombre' => 'Otro SMTP', 'host' => '', 'puerto' => 587, 'cifrado' => 'tls', 'usuario' => ''],
    ];

    public function index(EvolutionApi $api)
    {
        $hasta = now(UsoWhatsapp::ZONA)->startOfDay();
        $desde = $hasta->copy()->subDays(self::DIAS - 1);
        $fechas = collect(CarbonPeriod::create($desde, $hasta))->map->toDateString();
        $desdeUtc = $desde->copy()->utc();

        // ── Correo ──
        $correos = CorreoEnviado::where('created_at', '>=', $desdeUtc)->get(['id_canal', 'tipo', 'estado', 'created_at']);
        $porDia = $correos->groupBy(fn ($c) => $c->created_at->timezone(UsoWhatsapp::ZONA)->toDateString());
        $serieCorreo = $fechas->map(fn ($f) => [
            'fecha' => $f,
            'enviados' => ($porDia[$f] ?? collect())->where('estado', 'enviado')->count(),
            'fallidos' => ($porDia[$f] ?? collect())->where('estado', 'fallido')->count(),
        ])->values();

        $canales = CanalCorreo::orderByDesc('activo')->orderBy('nombre')->get()->map(fn (CanalCorreo $c) => [
            'id' => $c->id,
            'nombre' => $c->nombre,
            'proveedor' => $c->proveedor,
            'host' => $c->host,
            'puerto' => $c->puerto,
            'usuario' => $c->usuario,
            'tienePassword' => filled($c->getRawOriginal('password')),
            'cifrado' => $c->cifrado,
            'remitente_correo' => $c->remitente_correo,
            'remitente_nombre' => $c->remitente_nombre,
            'activo' => $c->activo,
            'probadoEn' => $c->probado_en?->toIso8601String(),
            'pruebaOk' => $c->prueba_ok,
            'pruebaError' => $c->prueba_error,
            'enviados' => $correos->where('id_canal', $c->id)->where('estado', 'enviado')->count(),
            'fallidos' => $correos->where('id_canal', $c->id)->where('estado', 'fallido')->count(),
        ]);

        $recientes = CorreoEnviado::with('canal:id,nombre')->latest('id')->limit(50)->get()->map(fn ($c) => [
            'id' => $c->id,
            'tipo' => $c->tipo,
            'destinatario' => $c->destinatario,
            'asunto' => $c->asunto,
            'estado' => $c->estado,
            'canal' => $c->canal?->nombre ?? '.env',
            'fecha' => $c->created_at?->toIso8601String(),
        ]);

        // ── WhatsApp ──
        $apiOnline = true;
        $remotas = collect();
        try {
            $remotas = $api->instances();
        } catch (\Throwable) {
            $apiOnline = false;
        }
        $usoDia = DB::table('uso_whatsapp')->whereBetween('fecha', [$desde->toDateString(), $hasta->toDateString()])
            ->groupBy('fecha')->selectRaw('fecha, SUM(enviados) AS enviados, SUM(recibidos) AS recibidos')->get()
            ->keyBy(fn ($r) => substr((string) $r->fecha, 0, 10));
        $serieWhatsapp = $fechas->map(fn ($f) => [
            'fecha' => $f,
            'enviados' => (int) ($usoDia[$f]->enviados ?? 0),
            'recibidos' => (int) ($usoDia[$f]->recibidos ?? 0),
        ])->values();

        // Número del negocio: el único del super admin (confirmaciones, recordatorios y avisos de la plataforma).
        $sistema = Dispositivos::whatsapp()->where('id_usuario', Auth::id())->orderBy('id')->limit(1)->get()->map(fn ($d) => [
            'instancia' => $d->instancia,
            'nombre' => $remotas[$d->instancia]['profileName'] ?? $d->nombre_perfil ?? 'Sin nombre',
            'numero' => $d->numero,
            'estado' => $apiOnline ? ($remotas[$d->instancia]['connectionStatus'] ?? 'missing') : ($d->estado_conexion ?? 'unknown'),
        ]);

        return Inertia::render('SuperAdmin/Canales', [
            'proveedores' => self::PROVEEDORES,
            'correo' => [
                'canales' => $canales,
                'respaldo' => CorreoSistema::respaldo(), // configuración del .env, que se usa si no hay canal activo (sin contraseña)
                'serie' => $serieCorreo,
                'porTipo' => $correos->groupBy('tipo')->map->count(),
                'enviados' => $correos->where('estado', 'enviado')->count(),
                'fallidos' => $correos->where('estado', 'fallido')->count(),
                'recientes' => $recientes,
            ],
            'whatsapp' => [
                'url' => config('services.whatsapp.url'),
                'apiOnline' => $apiOnline,
                'instancias' => $apiOnline ? $remotas->count() : null,
                'conectadas' => $apiOnline ? $remotas->where('connectionStatus', 'open')->count() : null,
                'serie' => $serieWhatsapp,
                'enviados' => $serieWhatsapp->sum('enviados'),
                'recibidos' => $serieWhatsapp->sum('recibidos'),
                'sistema' => $sistema,
                'notificaciones' => DB::table('notificaciones_whatsapp')
                    ->leftJoin('users', 'users.id', '=', 'notificaciones_whatsapp.id_usuario')
                    ->orderByDesc('notificaciones_whatsapp.id')->limit(30)
                    ->get(['notificaciones_whatsapp.id', 'tipo', 'destinatario', 'notificaciones_whatsapp.estado', 'error', 'notificaciones_whatsapp.created_at', 'users.name AS usuario'])
                    ->map(fn ($n) => (array) $n + ['fecha' => \Illuminate\Support\Carbon::parse($n->created_at)->toIso8601String()]),
            ],
        ]);
    }

    public function store(Request $request)
    {
        CanalCorreo::create($this->validar($request));

        return back()->with('message', 'Canal de correo creado. Pruébalo antes de activarlo.');
    }

    public function update(Request $request, CanalCorreo $canal)
    {
        $data = $this->validar($request, $canal);
        if (blank($data['password'] ?? null)) {
            unset($data['password']); // vacío = mantener la contraseña guardada
        }
        $canal->update($data + ['probado_en' => null, 'prueba_ok' => null, 'prueba_error' => null]);

        return back()->with('message', 'Canal de correo actualizado.');
    }

    public function destroy(CanalCorreo $canal)
    {
        $canal->delete();

        return back()->with('message', $canal->activo ? 'Canal eliminado. Los correos vuelven a salir con la configuración del .env.' : 'Canal eliminado.');
    }

    /** Activa un canal (o ninguno: se usa el .env). */
    public function activar(Request $request)
    {
        $id = $request->validate(['id' => 'nullable|integer|exists:canales_correo,id'])['id'] ?? null;

        DB::transaction(function () use ($id) {
            CanalCorreo::where('activo', true)->update(['activo' => false]);
            if ($id) {
                CanalCorreo::whereKey($id)->update(['activo' => true]);
            }
        });
        \Illuminate\Support\Facades\Cache::forget(CanalCorreo::CACHE);

        return back()->with('message', $id ? 'Canal activado: los correos de la plataforma salen por aquí.' : 'Sin canal activo: se usa la configuración del .env.');
    }

    /** Envía un correo de prueba por este canal (esté o no activo). */
    public function probar(Request $request, CanalCorreo $canal)
    {
        $destino = $request->validate(['destino' => 'required|email|max:255'])['destino'];

        config(['mail.mailers.prueba_canal' => $canal->configMailer()]);
        Mail::purge('prueba_canal');

        try {
            Mail::mailer('prueba_canal')->raw(
                "Este es un correo de prueba del canal \"{$canal->nombre}\" de ".config('app.name').".\nSi lo recibiste, el canal funciona.",
                function ($m) use ($destino, $canal) {
                    $m->to($destino)
                        ->from($canal->remitente_correo, $canal->remitente_nombre ?: config('app.name'))
                        ->subject('Prueba de canal de correo: '.$canal->nombre);
                    // Para el registro: es una prueba y sale por este canal (aunque no sea el activo).
                    $m->getSymfonyMessage()->getHeaders()->addTextHeader(CorreoSistema::CABECERA_TIPO, 'prueba');
                    $m->getSymfonyMessage()->getHeaders()->addTextHeader(CorreoSistema::CABECERA_CANAL, (string) $canal->id);
                },
            );
            $canal->forceFill(['probado_en' => now(), 'prueba_ok' => true, 'prueba_error' => null])->save();

            return back()->with('message', "Correo de prueba enviado a {$destino}.");
        } catch (\Throwable $e) {
            $canal->forceFill(['probado_en' => now(), 'prueba_ok' => false, 'prueba_error' => mb_substr($e->getMessage(), 0, 500)])->save();

            return back()->withErrors(['error' => 'La prueba falló: '.mb_substr($e->getMessage(), 0, 300)]);
        }
    }

    /** Mensaje de prueba por el número del negocio. */
    public function probarWhatsapp(Request $request, WhatsappSistema $sistema)
    {
        $data = $request->validate([
            'numero' => 'required|string|max:25',
            'texto' => 'nullable|string|max:1000',
        ]);

        $error = $sistema->enviarTexto(
            $data['numero'],
            $data['texto'] ?: 'Mensaje de prueba del número del negocio de '.config('app.name').'. ✅',
            'prueba',
        );

        return $error
            ? back()->withErrors(['error' => 'No se pudo enviar: '.$error])
            : back()->with('message', 'Mensaje de prueba enviado por el número del negocio.');
    }

    private function validar(Request $request, ?CanalCorreo $canal = null): array
    {
        return $request->validate([
            'nombre' => 'required|string|max:80',
            'proveedor' => ['required', Rule::in(array_keys(self::PROVEEDORES))],
            'host' => 'required|string|max:255',
            'puerto' => 'required|integer|min:1|max:65535',
            'usuario' => 'nullable|string|max:255',
            'password' => [$canal ? 'nullable' : 'required', 'string', 'max:500'],
            'cifrado' => ['nullable', Rule::in(['tls', 'ssl'])],
            'remitente_correo' => 'required|email|max:255',
            'remitente_nombre' => 'nullable|string|max:120',
        ]);
    }
}
