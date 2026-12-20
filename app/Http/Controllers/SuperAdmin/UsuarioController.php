<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Models\Dispositivos;
use App\Models\User;
use App\Services\WhatsappSistema;
use App\Support\UsoWhatsapp;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

/**
 * Usuarios de la plataforma: los clientes registrados (admins de su cuenta) y los colaboradores de cada uno.
 */
class UsuarioController extends Controller
{
    private const POR_PAGINA = 25;

    public function index(Request $request)
    {
        $tipo = in_array($request->query('tipo'), ['clientes', 'colaboradores', 'todos'], true) ? $request->query('tipo') : 'clientes';
        $estado = in_array($request->query('estado'), ['activos', 'desactivados', 'pendientes'], true) ? $request->query('estado') : null;
        $q = trim((string) $request->query('q', ''));

        $query = User::query()
            ->where('es_super_admin', false)
            ->with(['rol:id,nombre', 'cuenta:id,name,apellido_paterno,email'])
            ->when($tipo === 'clientes', fn ($w) => $w->whereNull('id_cuenta'))
            ->when($tipo === 'colaboradores', fn ($w) => $w->whereNotNull('id_cuenta'))
            ->when($estado === 'activos', fn ($w) => $w->where('estado', 'A')->whereNull('token_invitacion'))
            ->when($estado === 'desactivados', fn ($w) => $w->where('estado', '!=', 'A'))
            ->when($estado === 'pendientes', fn ($w) => $w->whereNotNull('token_invitacion'))
            ->when($q !== '', function ($w) use ($q) {
                $like = '%'.mb_strtolower($q).'%';
                $w->where(fn ($x) => $x->whereRaw('LOWER(name) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(apellido_paterno) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(email) LIKE ?', [$like])
                    ->orWhere('telefono', 'like', '%'.preg_replace('/\D/', '', $q).'%'));
            })
            ->orderByDesc('created_at');

        $pagina = $query->paginate(self::POR_PAGINA)->withQueryString();
        $ids = $pagina->getCollection()->pluck('id');

        // Datos de las cuentas de esta página: equipo, dispositivos y mensajes enviados (histórico).
        $equipos = User::whereIn('id_cuenta', $ids)->with('rol:id,nombre')->orderBy('name')->get()->groupBy('id_cuenta');
        $dispositivos = Dispositivos::whatsapp()->whereIn('id_usuario', $ids)->get(['id_usuario', 'instancia', 'numero', 'nombre_perfil', 'estado_conexion'])->groupBy('id_usuario');
        $uso = DB::table('uso_whatsapp')
            ->whereIn('instancia', $dispositivos->flatten()->pluck('instancia'))
            ->groupBy('instancia')
            ->selectRaw('instancia, SUM(enviados) AS enviados, MAX(fecha) AS ultimo')
            ->get()->keyBy('instancia');

        $usuarios = $pagina->getCollection()->map(function (User $u) use ($equipos, $dispositivos, $uso) {
            $disp = $dispositivos[$u->id] ?? collect();
            $equipo = $equipos[$u->id] ?? collect();

            return [
                'id' => $u->id,
                'nombre' => $u->nombreCompleto(),
                'email' => $u->email,
                'telefono' => $u->telefono,
                'esCliente' => $u->esAdmin(),
                'cuenta' => $u->cuenta ? ['id' => $u->cuenta->id, 'nombre' => $u->cuenta->nombreCompleto(), 'email' => $u->cuenta->email] : null,
                'area' => $u->rol?->nombre,
                'estado' => $this->estadoDe($u),
                'verificado' => (bool) $u->email_verified_at,
                'creado' => $u->created_at?->toIso8601String(),
                'colaboradores' => $equipo->count(),
                'colaboradoresActivos' => $equipo->filter(fn (User $c) => $this->estadoDe($c) === 'activo')->count(),
                'equipo' => $equipo->map(fn (User $c) => [
                    'id' => $c->id,
                    'nombre' => $c->nombreCompleto(),
                    'email' => $c->email,
                    'area' => $c->rol?->nombre,
                    'estado' => $this->estadoDe($c),
                    'creado' => $c->created_at?->toIso8601String(),
                ])->values(),
                'dispositivos' => $disp->count(),
                'conectados' => $disp->where('estado_conexion', 'open')->count(),
                'enviados' => (int) $disp->sum(fn ($d) => $uso[$d->instancia]->enviados ?? 0),
                'ultimoUso' => $disp->map(fn ($d) => $uso[$d->instancia]->ultimo ?? null)->filter()->max(),
            ];
        });

        $hace30 = now(UsoWhatsapp::ZONA)->subDays(30)->utc();
        $base = User::where('es_super_admin', false);

        return Inertia::render('SuperAdmin/Usuarios', [
            'usuarios' => $usuarios,
            'paginacion' => [
                'actual' => $pagina->currentPage(),
                'ultima' => $pagina->lastPage(),
                'total' => $pagina->total(),
                'desde' => $pagina->firstItem(),
                'hasta' => $pagina->lastItem(),
            ],
            'filtros' => ['tipo' => $tipo, 'estado' => $estado, 'q' => $q],
            'resumen' => [
                'clientes' => (clone $base)->whereNull('id_cuenta')->count(),
                'colaboradores' => (clone $base)->whereNotNull('id_cuenta')->count(),
                'nuevos' => (clone $base)->whereNull('id_cuenta')->where('created_at', '>=', $hace30)->count(),
                'desactivados' => (clone $base)->where('estado', '!=', 'A')->count(),
                'sinDispositivos' => (clone $base)->whereNull('id_cuenta')->whereDoesntHave('dispositivos')->count(),
                'conEquipo' => (clone $base)->whereNull('id_cuenta')->whereHas('colaboradores')->count(),
            ],
            'negocioConectado' => (bool) app(WhatsappSistema::class)->dispositivo(),
        ]);
    }

    /** Activa o desactiva a un usuario. Si es un cliente, su equipo tampoco puede entrar mientras esté desactivado. */
    public function estado(Request $request, User $usuario)
    {
        abort_if($usuario->esSuperAdmin(), 403);
        $activo = (bool) $request->validate(['activo' => 'required|boolean'])['activo'];

        $usuario->forceFill(['estado' => $activo ? 'A' : 'I'])->save();
        Cache::forget('dashboard:'.$usuario->id);

        $quien = $usuario->esAdmin() ? 'Cliente' : 'Colaborador';

        return back()->with('message', $activo ? "{$quien} activado." : "{$quien} desactivado: ya no puede entrar".($usuario->esAdmin() ? ' (ni su equipo).' : '.'));
    }

    /** Reenvía la confirmación de cuenta por el número del negocio. */
    public function confirmacion(User $usuario, WhatsappSistema $sistema)
    {
        abort_unless($usuario->esAdmin() && ! $usuario->esSuperAdmin(), 403);
        $error = $sistema->confirmarCuenta($usuario);

        return $error
            ? back()->withErrors(['error' => 'No se pudo enviar: '.$error])
            : back()->with('message', 'Confirmación reenviada por WhatsApp a +'.$usuario->telefono.'.');
    }

    private function estadoDe(User $u): string
    {
        return ! $u->activo() ? 'desactivado' : ($u->invitacionPendiente() ? 'pendiente' : 'activo');
    }
}
