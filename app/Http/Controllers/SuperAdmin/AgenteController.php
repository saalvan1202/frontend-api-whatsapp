<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Models\Agente;
use App\Models\AgenteCuenta;
use App\Models\User;
use App\Services\DocumentosAgente;
use App\Services\Notificar;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/**
 * Agentes de IA de la plataforma: el super admin crea las plantillas (instrucciones base y campos) y las asigna a las
 * empresas. Cada empresa personaliza su copia (AgenteController); aquí solo se ve su estado, no su contenido.
 */
class AgenteController extends Controller
{
    private const POR_PAGINA = 30;

    public function __construct(private DocumentosAgente $documentos) {}

    public function index(Request $request)
    {
        $vista = $request->query('vista') === 'empresas' ? 'empresas' : 'plantillas';
        $q = trim((string) $request->query('q', ''));

        $plantillas = Agente::withCount('asignaciones')->orderBy('nombre')->get()->map(fn (Agente $a) => [
            'id' => $a->id,
            'nombre' => $a->nombre,
            'descripcion' => $a->descripcion,
            'instrucciones' => $a->instrucciones,
            'campos' => $a->campos ?? [],
            'capacidades' => $a->capacidades ?? [],
            'activo' => $a->activo,
            'empresas' => $a->asignaciones_count,
        ]);

        $pagina = User::query()
            ->whereNull('id_cuenta')
            ->where('es_super_admin', false)
            ->when($q !== '', function ($w) use ($q) {
                $like = '%'.mb_strtolower($q).'%';
                $w->where(fn ($x) => $x->whereRaw('LOWER(name) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(apellido_paterno) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(email) LIKE ?', [$like]));
            })
            // Primero las que ya tienen agentes.
            ->withCount('agentes')
            ->orderByDesc('agentes_count')
            ->orderBy('name')
            ->paginate(self::POR_PAGINA)
            ->withQueryString();

        $asignados = AgenteCuenta::whereIn('id_cuenta', $pagina->getCollection()->pluck('id'))
            ->with('agente:id,nombre,activo,campos')
            ->withCount(['documentos', 'documentos as documentos_listos_count' => fn ($d) => $d->where('estado', 'listo')])
            ->orderBy('id')
            ->get()
            ->groupBy('id_cuenta');

        $empresas = $pagina->getCollection()->map(fn (User $u) => [
            'id' => $u->id,
            'nombre' => $u->nombreCompleto(),
            'email' => $u->email,
            'activa' => $u->activo(),
            'agentes' => ($asignados[$u->id] ?? collect())->map(fn (AgenteCuenta $a) => [
                'id' => $a->id,
                'idAgente' => $a->id_agente,
                'plantilla' => $a->agente?->nombre,
                'nombre' => $a->nombre,
                'activo' => $a->activo,
                'habilitado' => $a->habilitado,
                'funcionando' => $a->funcionando(),
                'numeros' => count($a->instancias ?? []),
                'documentos' => $a->documentos_count,
                'faltantes' => $a->camposFaltantes(),
                'respuestas' => $a->respuestas,
                'ultimaRespuesta' => $a->ultima_respuesta_en?->toIso8601String(),
                'asignado' => $a->created_at?->toIso8601String(),
            ])->values(),
        ]);

        return Inertia::render('SuperAdmin/Agentes', [
            'vista' => $vista,
            'plantillas' => $plantillas,
            'empresas' => $empresas,
            'paginacion' => [
                'actual' => $pagina->currentPage(),
                'ultima' => $pagina->lastPage(),
                'total' => $pagina->total(),
            ],
            'filtros' => ['q' => $q],
            // Para elegir la empresa al asignar desde una plantilla.
            'cuentas' => User::whereNull('id_cuenta')->where('es_super_admin', false)->orderBy('name')->limit(1000)
                ->get(['id', 'name', 'apellido_paterno', 'email'])
                ->map(fn (User $u) => ['id' => $u->id, 'nombre' => $u->nombreCompleto(), 'email' => $u->email]),
            'asignadosPorCuenta' => AgenteCuenta::get(['id_cuenta', 'id_agente'])->groupBy('id_cuenta')->map(fn ($g) => $g->pluck('id_agente')),
            'capacidades' => collect(Agente::CAPACIDADES)->map(fn ($c, $clave) => ['clave' => $clave, 'nombre' => $c[0], 'descripcion' => $c[1]])->values(),
            'resumen' => [
                'plantillas' => Agente::count(),
                'asignados' => AgenteCuenta::count(),
                'funcionando' => AgenteCuenta::where('activo', true)->where('habilitado', true)->whereHas('agente', fn ($a) => $a->where('activo', true))->count(),
                'respuestas' => (int) AgenteCuenta::sum('respuestas'),
            ],
        ]);
    }

    public function store(Request $request)
    {
        Agente::create($this->validar($request));

        return back()->with('message', 'Agente creado. Ya puedes asignarlo a una empresa.');
    }

    public function update(Request $request, Agente $agente)
    {
        $agente->update($this->validar($request));

        return back()->with('message', 'Agente actualizado: los cambios llegan a todas las empresas que lo tienen.');
    }

    public function destroy(Agente $agente)
    {
        $agente->asignaciones()->get()->each(fn (AgenteCuenta $a) => $this->documentos->eliminarTodos($a));
        $agente->delete();

        return back()->with('message', 'Agente eliminado (y quitado de las empresas que lo tenían).');
    }

    /** Asigna una plantilla a una empresa: se crea su copia, apagada, para que la personalice. */
    public function asignar(Request $request)
    {
        $data = $request->validate([
            'id_agente' => ['required', Rule::exists('agentes', 'id')],
            'id_cuenta' => ['required', Rule::exists('users', 'id')->where(fn ($q) => $q->whereNull('id_cuenta')->where('es_super_admin', false))],
        ]);

        $agente = Agente::findOrFail($data['id_agente']);
        if (AgenteCuenta::where('id_agente', $agente->id)->where('id_cuenta', $data['id_cuenta'])->exists()) {
            return back()->withErrors(['error' => 'Esa empresa ya tiene este agente.']);
        }

        $copia = AgenteCuenta::create([
            'id_agente' => $agente->id,
            'id_cuenta' => $data['id_cuenta'],
            'nombre' => mb_substr($agente->nombre, 0, 80),
            'tono' => 'cercano',
            'datos' => [],
            'instancias' => [],
            'activo' => false,
            'habilitado' => true,
            'asignado_por' => Auth::id(),
        ]);

        $empresa = User::find($data['id_cuenta']);
        Notificar::a(
            $empresa,
            'agente',
            'Tienes un nuevo agente de IA',
            "«{$agente->nombre}» ya está en tu cuenta. Personalízalo con los datos de tu negocio y actívalo.",
            route('agentes.show', $copia->id),
        );

        return back()->with('message', "«{$agente->nombre}» asignado a {$empresa->nombreCompleto()}.");
    }

    /** Pausa (o vuelve a permitir) el agente de una empresa desde la plataforma. */
    public function habilitar(Request $request, AgenteCuenta $asignacion)
    {
        $habilitado = (bool) $request->validate(['habilitado' => 'required|boolean'])['habilitado'];
        $asignacion->update(['habilitado' => $habilitado]);

        return back()->with('message', $habilitado ? 'Agente habilitado para la empresa.' : 'Agente pausado: no responderá hasta que lo vuelvas a habilitar.');
    }

    /** Quita el agente a la empresa: se borra su personalización y sus documentos. */
    public function quitar(AgenteCuenta $asignacion)
    {
        $this->documentos->eliminarTodos($asignacion);
        $asignacion->delete();

        return back()->with('message', 'Agente quitado de la empresa.');
    }

    private function validar(Request $request): array
    {
        $data = $request->validate([
            'nombre' => 'required|string|max:120',
            'descripcion' => 'nullable|string|max:500',
            'instrucciones' => 'required|string|max:20000',
            'activo' => 'boolean',
            'campos' => 'array|max:30',
            'campos.*.clave' => 'nullable|string|max:60',
            'campos.*.etiqueta' => 'required|string|max:80',
            'campos.*.tipo' => ['nullable', Rule::in(['texto', 'largo'])],
            'campos.*.ayuda' => 'nullable|string|max:200',
            'campos.*.requerido' => 'boolean',
            'capacidades' => 'array',
            'capacidades.*' => [Rule::in(array_keys(Agente::CAPACIDADES))],
        ], [], ['campos.*.etiqueta' => 'nombre del campo']);

        $data['campos'] = Agente::normalizarCampos($data['campos'] ?? []);
        $data['activo'] = (bool) ($data['activo'] ?? true);
        $data['capacidades'] = array_values(array_unique($data['capacidades'] ?? []));

        return $data;
    }
}
