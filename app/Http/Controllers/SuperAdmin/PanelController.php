<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Models\CorreoEnviado;
use App\Models\Dispositivos;
use App\Models\User;
use App\Services\EstadisticasWhatsapp;
use App\Services\EvolutionApi;
use App\Support\UsoWhatsapp;
use Carbon\CarbonPeriod;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

/**
 * Dashboard general del super admin: uso de toda la plataforma y de cada cuenta (admin).
 * Los mensajes salen de uso_whatsapp (los cuenta el webhook; el historial se puede importar de la API).
 */
class PanelController extends Controller
{
    public const PERIODOS = [7, 30, 90];

    public function index(Request $request, EvolutionApi $api)
    {
        $dias = in_array((int) $request->query('dias'), self::PERIODOS, true) ? (int) $request->query('dias') : 30;
        $hasta = now(UsoWhatsapp::ZONA)->startOfDay();
        $desde = $hasta->copy()->subDays($dias - 1);

        $dispositivos = Dispositivos::whatsapp()->get(['id', 'id_usuario', 'instancia', 'numero', 'nombre_perfil', 'estado_conexion', 'created_at', 'vinculado_en']);

        // Uso del periodo, solo desde que se vinculó cada número (el historial del celular no cuenta).
        $filas = EstadisticasWhatsapp::filas(EstadisticasWhatsapp::desdePorInstancia($dispositivos), $desde->toDateString(), $hasta->toDateString());

        // Uso por dispositivo en el periodo.
        $uso = $filas->groupBy('instancia')->map(fn ($f, $inst) => (object) [
            'instancia' => $inst,
            'enviados' => $f->sum('enviados'),
            'recibidos' => $f->sum('recibidos'),
            'ultimo' => $f->max('fecha'),
        ]);

        // Serie diaria de toda la plataforma (con los días sin datos en cero).
        $porDia = $filas->groupBy('fecha')->map(fn ($f) => (object) ['enviados' => $f->sum('enviados'), 'recibidos' => $f->sum('recibidos')]);
        $serie = collect(CarbonPeriod::create($desde, $hasta))->map(fn ($d) => [
            'fecha' => $d->toDateString(),
            'enviados' => (int) ($porDia[$d->toDateString()]->enviados ?? 0),
            'recibidos' => (int) ($porDia[$d->toDateString()]->recibidos ?? 0),
        ])->values();

        // Estado en la API (una sola llamada).
        $apiOnline = true;
        $remotas = collect();
        try {
            $remotas = $api->instances();
        } catch (\Throwable) {
            $apiOnline = false;
        }

        $porDueno = $dispositivos->groupBy('id_usuario');

        $admins = User::whereNull('id_cuenta')->orderByDesc('es_super_admin')->orderBy('name')->get();
        // Equipo de cada cuenta (nombre, área y estado de cada colaborador).
        $equipos = User::whereNotNull('id_cuenta')->with('rol:id,nombre')->orderBy('name')->get()
            ->groupBy('id_cuenta')
            ->map(fn ($lista) => $lista->map(fn (User $u) => [
                'nombre' => $u->nombreCompleto(),
                'email' => $u->email,
                'area' => $u->rol?->nombre,
                'estado' => ! $u->activo() ? 'desactivado' : ($u->invitacionPendiente() ? 'pendiente' : 'activo'),
            ])->values());

        $fila = function (Dispositivos $d) use ($uso, $remotas, $apiOnline) {
            $u = $uso[$d->instancia] ?? null;
            $remota = $remotas[$d->instancia] ?? null;

            return [
                'instancia' => $d->instancia,
                'nombre' => $remota['profileName'] ?? $d->nombre_perfil ?? 'Sin nombre',
                'numero' => $d->numero ?: (isset($remota['ownerJid']) ? explode('@', $remota['ownerJid'])[0] : null),
                'estado' => $apiOnline ? ($remota['connectionStatus'] ?? 'missing') : ($d->estado_conexion ?? 'unknown'),
                'enviados' => (int) ($u->enviados ?? 0),
                'recibidos' => (int) ($u->recibidos ?? 0),
                'ultimo' => $u->ultimo ?? null,
            ];
        };

        $cuentas = $admins->map(function (User $a) use ($porDueno, $equipos, $fila, $dias) {
            $equipo = $equipos[$a->id] ?? collect();
            $disp = ($porDueno[$a->id] ?? collect())->map($fila)->sortByDesc('enviados')->values();
            $enviados = $disp->sum('enviados');

            return [
                'id' => $a->id,
                'nombre' => $a->nombreCompleto(),
                'email' => $a->necesitaCorreo() ? null : $a->email,
                'superAdmin' => $a->esSuperAdmin(),
                'activo' => $a->activo(),
                'creado' => $a->created_at?->toDateString(),
                'telefono' => $a->telefono,
                'colaboradores' => $equipo->count(),
                'colaboradoresActivos' => $equipo->where('estado', 'activo')->count(),
                'equipo' => $equipo,
                'dispositivos' => $disp,
                'conectados' => $disp->where('estado', 'open')->count(),
                'enviados' => $enviados,
                'recibidos' => $disp->sum('recibidos'),
                'promedio' => round($enviados / $dias, 1),
                'ultimo' => $disp->pluck('ultimo')->filter()->max(),
            ];
        })->sortByDesc('enviados')->values();

        // El super admin (número del negocio) va aparte; la tabla es de los clientes registrados.
        $negocio = $cuentas->firstWhere('superAdmin', true);
        $clientes = $cuentas->where('superAdmin', false)->values();

        $notificaciones = DB::table('notificaciones_whatsapp')->where('created_at', '>=', $desde->copy()->utc())
            ->selectRaw('tipo, estado, COUNT(*) AS total')->groupBy('tipo', 'estado')->get();

        $enviados = $serie->sum('enviados');
        $correos = CorreoEnviado::where('created_at', '>=', $desde->copy()->utc())
            ->selectRaw('estado, COUNT(*) AS total')->groupBy('estado')->pluck('total', 'estado');

        return Inertia::render('SuperAdmin/Panel', [
            'dias' => $dias,
            'periodos' => self::PERIODOS,
            'serie' => $serie,
            'cuentas' => $clientes,
            'negocio' => $negocio ? $negocio + [
                'notificaciones' => [
                    'enviadas' => (int) $notificaciones->where('estado', 'enviado')->sum('total'),
                    'fallidas' => (int) $notificaciones->where('estado', 'fallido')->sum('total'),
                    'porTipo' => $notificaciones->where('estado', 'enviado')->groupBy('tipo')->map(fn ($g) => (int) $g->sum('total')),
                ],
            ] : null,
            'apiOnline' => $apiOnline,
            'totales' => [
                'cuentas' => $clientes->count(),
                'nuevos' => $clientes->filter(fn ($c) => $c['creado'] && $c['creado'] >= $desde->toDateString())->count(),
                'colaboradores' => $clientes->sum('colaboradores'),
                'dispositivos' => $dispositivos->count(),
                'conectados' => $cuentas->sum('conectados'),
                'instanciasApi' => $apiOnline ? $remotas->count() : null,
                'enviados' => $enviados,
                'recibidos' => $serie->sum('recibidos'),
                'promedio' => round($enviados / $dias, 1),
                'hoy' => $serie->last()['enviados'] ?? 0,
                'correosEnviados' => (int) ($correos['enviado'] ?? 0),
                'correosFallidos' => (int) ($correos['fallido'] ?? 0),
            ],
            'sinHistorial' => ! DB::table('uso_whatsapp')->exists(),
        ]);
    }

    /**
     * Importa de la API los mensajes por día (por si el webhook no contó alguno). Solo los días posteriores a la
     * vinculación de cada número: el día en que se vinculó y los anteriores no se tocan (el historial no cuenta).
     */
    public function importar(Request $request, EvolutionApi $api)
    {
        $dias = min(max((int) $request->input('dias', 30), 1), 30);
        $hasta = now(UsoWhatsapp::ZONA)->startOfDay();
        $fechas = collect(CarbonPeriod::create($hasta->copy()->subDays($dias - 1), $hasta))->map(fn ($d) => $d->copy())->all();
        $vinculados = Dispositivos::whatsapp()->whereNotNull('vinculado_en')->get(['instancia', 'vinculado_en']);
        $desdeDia = EstadisticasWhatsapp::desdePorInstancia($vinculados);
        $instancias = array_keys($desdeDia);

        try {
            $remotas = $api->instances()->keys()->all();
        } catch (\Throwable) {
            return back()->withErrors(['error' => 'La API de WhatsApp no responde; no se pudo importar el historial.']);
        }
        $instancias = array_values(array_intersect($instancias, $remotas));

        $enviados = $api->dailyCounts($instancias, $fechas, true);
        $recibidos = $api->dailyCounts($instancias, $fechas, false);

        $filas = [];
        foreach ($instancias as $inst) {
            foreach ($fechas as $f) {
                $dia = $f->toDateString();
                if ($dia <= $desdeDia[$inst]) {
                    continue; // antes de vincular, o el mismo día (ese lo cuenta el webhook desde la vinculación)
                }
                $e = $enviados[$inst][$dia] ?? null;
                $r = $recibidos[$inst][$dia] ?? null;
                if ($e === null && $r === null) {
                    continue; // la API no respondió ese día: se deja lo que haya
                }
                if (($e ?? 0) + ($r ?? 0) === 0) {
                    continue;
                }
                $filas[] = ['instancia' => $inst, 'fecha' => $dia, 'enviados' => (int) $e, 'recibidos' => (int) $r];
            }
        }

        if ($filas) {
            DB::table('uso_whatsapp')->upsert($filas, ['instancia', 'fecha'], ['enviados', 'recibidos']);
        }

        return back()->with('message', 'Historial importado: '.count($filas).' días con actividad en '.count($instancias).' dispositivos.');
    }
}
