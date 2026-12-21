<?php

namespace App\Http\Controllers;

use App\Models\AgenteCuenta;
use App\Models\AgenteDocumento;
use App\Models\AgenteEvento;
use App\Models\AgenteInscripcion;
use App\Models\AgenteRegistro;
use App\Models\Dispositivos;
use App\Services\AgenteIa;
use App\Services\DocumentosAgente;
use App\Services\EstadisticasAgente;
use App\Services\EventosAgente;
use App\Services\RegistroAgente;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * Agentes de IA de la empresa (solo el admin de la cuenta). La plataforma se los asigna; aquí cada empresa los
 * personaliza: nombre, tono, datos del negocio, indicaciones, documentos y números donde responden.
 * Todo se filtra por la cuenta: una empresa nunca ve el agente de otra ni las instrucciones base de la plantilla.
 */
class AgenteController extends Controller
{
    public function __construct(private DocumentosAgente $documentos) {}

    public function index()
    {
        $cuenta = Auth::user()->cuentaId();
        $dispositivos = $this->dispositivos($cuenta)->keyBy('instancia');

        $agentes = AgenteCuenta::deCuenta($cuenta)
            ->with('agente:id,nombre,descripcion,activo,campos')
            ->withCount(['documentos'])
            ->orderBy('id')
            ->get()
            ->map(fn (AgenteCuenta $a) => [
                'id' => $a->id,
                'nombre' => $a->nombre,
                'plantilla' => $a->agente?->nombre,
                'descripcion' => $a->agente?->descripcion,
                'activo' => $a->activo,
                'habilitado' => $a->habilitado && (bool) $a->agente?->activo,
                'funcionando' => $a->funcionando(),
                'numeros' => collect($a->instancias ?? [])->map(fn ($i) => $dispositivos[$i]['etiqueta'] ?? null)->filter()->values(),
                'documentos' => $a->documentos_count,
                'faltantes' => $a->camposFaltantes(),
                'respuestas' => $a->respuestas,
                'ultimaRespuesta' => $a->ultima_respuesta_en?->toIso8601String(),
            ]);

        return Inertia::render('Agentes/Index', ['agentes' => $agentes]);
    }

    public function show(AgenteCuenta $agente)
    {
        $this->propio($agente);
        $agente->load(['agente', 'documentos' => fn ($d) => $d->orderBy('id')]);
        $cuenta = $agente->id_cuenta;

        // Números que ya usa otro agente de la cuenta (cada número tiene un solo agente).
        $ocupados = AgenteCuenta::deCuenta($cuenta)->where('id', '!=', $agente->id)->get(['nombre', 'instancias'])
            ->flatMap(fn ($a) => collect($a->instancias ?? [])->mapWithKeys(fn ($i) => [$i => $a->nombre]));

        return Inertia::render('Agentes/Editar', [
            'agente' => [
                'id' => $agente->id,
                'nombre' => $agente->nombre,
                'plantilla' => $agente->agente?->nombre,
                'descripcion' => $agente->agente?->descripcion,
                'campos' => $agente->campos(),
                'tono' => $agente->tono,
                'tono_detalle' => $agente->tono_detalle,
                'datos' => (object) ($agente->datos ?? []),
                'instrucciones' => $agente->instrucciones,
                'instancias' => $agente->instancias ?? [],
                'pausa_minutos' => $agente->pausa_minutos,
                'espera_segundos' => $agente->espera_segundos,
                'dividir_mensajes' => $agente->dividir_mensajes,
                'mensaje_derivar' => $agente->mensaje_derivar,
                'activo' => $agente->activo,
                'habilitado' => $agente->habilitado && (bool) $agente->agente?->activo,
                'funcionando' => $agente->funcionando(),
                'faltantes' => $agente->camposFaltantes(),
                'respuestas' => $agente->respuestas,
                'ultimaRespuesta' => $agente->ultima_respuesta_en?->toIso8601String(),
                'capacidades' => $agente->agente?->capacidades ?? [],
                'admins' => $agente->admins ?? [],
                'habituales_minimo' => $agente->habituales_minimo,
            ],
            // Capacidad "eventos": eventos con sus próximas fechas e inscritos, y los recordatorios recientes.
            'eventos' => $agente->puede('eventos') ? $agente->eventos()->orderBy('hora')->get()->map(fn (AgenteEvento $e) => $e->resumen() + [
                'proximas' => collect($e->proximasFechas(3))->map(fn ($f) => [
                    'fecha' => $f,
                    'texto' => EventosAgente::fechaTexto($f),
                    'inscritos' => AgenteInscripcion::where('id_evento', $e->id)->whereDate('fecha', $f)->count(),
                ]),
            ]) : [],
            'recordatorios' => $agente->puede('eventos') ? $agente->recordatorios()->with('evento:id,nombre')
                ->where(fn ($q) => $q->whereIn('estado', ['pendiente', 'enviando'])->orWhere('enviar_en', '>=', now()->subDays(7)))
                ->orderByDesc('enviar_en')->limit(30)->get()->map->resumen() : [],
            // Lo que los administradores del bot cambiaron por WhatsApp.
            'cambios' => $agente->cambios()->latest('id')->limit(20)->get()->map->resumen(),
            'textoRecordatorio' => AgenteEvento::TEXTO_RECORDATORIO,
            'documentos' => $agente->documentos->map->resumen(),
            'dispositivos' => $this->dispositivos($cuenta)->map(fn ($d) => $d + ['ocupadoPor' => $ocupados[$d['instancia']] ?? null])->values(),
            'esperas' => AgenteIa::ESPERAS,
            'maxEspera' => AgenteIa::MAX_ESPERA,
            'tonos' => collect(AgenteCuenta::TONOS)->map(fn ($t, $clave) => ['clave' => $clave, 'nombre' => $t[0], 'descripcion' => $t[1]])->values(),
            'limites' => [
                'extensiones' => DocumentosAgente::EXTENSIONES,
                'maxKb' => DocumentosAgente::MAX_KB,
                'maxDocumentos' => DocumentosAgente::MAX_POR_AGENTE,
            ],
        ]);
    }

    public function update(Request $request, AgenteCuenta $agente)
    {
        $this->propio($agente);
        $agente->load('agente');

        $data = $request->validate([
            'nombre' => 'required|string|max:80',
            'tono' => ['required', Rule::in(array_keys(AgenteCuenta::TONOS))],
            'tono_detalle' => 'nullable|string|max:500',
            'datos' => 'array',
            'datos.*' => 'nullable|string|max:5000',
            'instrucciones' => 'nullable|string|max:5000',
            'instancias' => 'array',
            'instancias.*' => 'string',
            'pausa_minutos' => 'required|integer|min:5|max:1440',
            'espera_segundos' => ['required', 'integer', Rule::in(AgenteIa::ESPERAS)],
            'dividir_mensajes' => 'required|boolean',
            'mensaje_derivar' => 'nullable|string|max:500',
            'admins' => 'array|max:10',
            'admins.*' => ['nullable', 'string', 'max:20', 'regex:/^[+\d\s()-]*$/'],
            'habituales_minimo' => 'nullable|integer|min:1|max:30',
        ], ['admins.*.regex' => 'Escribe solo números de teléfono.']);

        // Números de administradores del bot: solo dígitos (con 51 si es un celular de Perú de 9 dígitos).
        $data['admins'] = $agente->puede('admin')
            ? collect($data['admins'] ?? [])->map(fn ($n) => EventosAgente::normalizarTelefono((string) $n))->filter(fn ($n) => strlen($n) >= 8)->unique()->values()->all()
            : ($agente->admins ?? []);
        $data['habituales_minimo'] = (int) ($data['habituales_minimo'] ?? $agente->habituales_minimo ?? 3);

        if ($data['tono'] === 'personalizado' && trim((string) ($data['tono_detalle'] ?? '')) === '') {
            throw ValidationException::withMessages(['tono_detalle' => 'Describe cómo quieres que hable tu agente.']);
        }

        // Solo los campos de la plantilla, las ofertas y el nombre del negocio.
        $claves = array_column($agente->camposEditables(), 'clave');
        $data['datos'] = collect($data['datos'] ?? [])->only($claves)->map(fn ($v) => trim((string) $v))->filter()->all();

        $data['instancias'] = $this->validarInstancias($agente, $data['instancias'] ?? []);

        $agente->update($data);

        // Si quedó incompleto, se apaga para no responder a medias.
        if ($agente->activo && ($error = $this->impedimento($agente->fresh('agente')))) {
            $agente->update(['activo' => false]);

            return back()->with('message', "Cambios guardados. El agente se apagó: {$error}");
        }

        return back()->with('message', 'Cambios guardados.');
    }

    /** Enciende o apaga el agente (deja de responder en sus números). */
    public function activar(Request $request, AgenteCuenta $agente)
    {
        $this->propio($agente);
        $activo = (bool) $request->validate(['activo' => 'required|boolean'])['activo'];

        if ($activo && ($error = $this->impedimento($agente->load('agente')))) {
            return back()->withErrors(['error' => "Aún no se puede activar: {$error}"]);
        }

        $agente->update(['activo' => $activo]);

        return back()->with('message', $activo ? "«{$agente->nombre}» ya responde en tus números." : "«{$agente->nombre}» está apagado.");
    }

    public function subirDocumento(Request $request, AgenteCuenta $agente)
    {
        $this->propio($agente);

        $request->validate([
            'archivo' => ['required', 'file', 'max:'.DocumentosAgente::MAX_KB, function ($attr, $archivo, $fail) {
                if (! in_array(strtolower($archivo->getClientOriginalExtension()), DocumentosAgente::EXTENSIONES, true)) {
                    $fail('Sube un PDF, Word (.docx), TXT, MD o CSV.');
                }
            }],
        ], ['archivo.max' => 'El archivo pesa más de 10 MB.']);

        if ($agente->documentos()->count() >= DocumentosAgente::MAX_POR_AGENTE) {
            return back()->withErrors(['archivo' => 'Llegaste al máximo de '.DocumentosAgente::MAX_POR_AGENTE.' documentos. Elimina alguno para subir otro.']);
        }

        $this->documentos->guardar($agente, $request->file('archivo'));

        return back()->with('message', 'Documento subido. Estamos leyendo su contenido.');
    }

    public function eliminarDocumento(AgenteCuenta $agente, AgenteDocumento $documento)
    {
        $this->propio($agente);
        abort_unless($documento->id_agente_cuenta === $agente->id, 404);

        $this->documentos->eliminar($documento);

        return back()->with('message', 'Documento eliminado.');
    }

    /** Chat de prueba: responde con la configuración guardada, sin enviar nada por WhatsApp. */
    public function probar(Request $request, AgenteCuenta $agente, AgenteIa $agentes)
    {
        $this->propio($agente);
        $data = $request->validate([
            'turnos' => 'required|array|min:1|max:30',
            'turnos.*.rol' => ['required', Rule::in(['cliente', 'agente'])],
            'turnos.*.texto' => 'required|string|max:2000',
            'como' => ['nullable', Rule::in(['cliente', 'admin'])],
        ]);

        $inicio = microtime(true);
        $r = $agentes->probar($agente, $data['turnos'], Auth::user(), $data['como'] ?? 'cliente');
        RegistroAgente::prueba($agente, end($data['turnos'])['texto'], $r, (int) ((microtime(true) - $inicio) * 1000));

        return isset($r['error'])
            ? response()->json(['error' => 'La IA no pudo responder: '.$r['error']], 422)
            : response()->json($r);
    }

    /** Cuántos mensajes respondió la IA, derivaciones y fallas por día (JSON). */
    public function estadisticas(Request $request, AgenteCuenta $agente, EstadisticasAgente $estadisticas)
    {
        $this->propio($agente);
        $dias = (int) ($request->validate(['dias' => ['nullable', Rule::in([7, 30, 90])]])['dias'] ?? 7);

        return response()->json($estadisticas->resumen($agente, $dias));
    }

    /** Consola del bot (JSON): últimos turnos con su resultado, resumen de 24 h y lo que impide responder. */
    public function registros(Request $request, AgenteCuenta $agente)
    {
        $this->propio($agente);
        $data = $request->validate([
            'filtro' => ['nullable', Rule::in(['errores', 'respondidos', 'omitidos', 'pruebas'])],
            'limite' => 'nullable|integer|min:1|max:500',
        ]);
        $limite = (int) ($data['limite'] ?? 50);
        $atascado = now()->subMinutes(AgenteRegistro::MINUTOS_ATASCADO);
        $errores = fn ($q) => $q->whereIn('estado', ['error', 'reintentando'])
            ->orWhere(fn ($x) => $x->where('estado', 'esperando')->where('updated_at', '<', $atascado));

        $registros = AgenteRegistro::where('id_agente_cuenta', $agente->id)
            ->when($data['filtro'] ?? null, fn ($q, $f) => match ($f) {
                'errores' => $q->where($errores),
                'respondidos' => $q->whereIn('estado', ['respondio', 'derivo']),
                'omitidos' => $q->where('estado', 'omitido'),
                'pruebas' => $q->where('origen', 'prueba'),
            })
            ->latest('id')->limit($limite + 1)->get();

        $dia = fn () => AgenteRegistro::where('id_agente_cuenta', $agente->id)->where('origen', 'chat')->where('created_at', '>=', now()->subDay());

        return response()->json([
            'registros' => $registros->take($limite)->map->resumen()->values(),
            'hayMas' => $registros->count() > $limite && $limite < 500,
            'problemas' => RegistroAgente::problemas($agente->load('agente')),
            'resumen' => [
                'respondidos' => $dia()->whereIn('estado', ['respondio', 'derivo'])->count(),
                'errores' => $dia()->where($errores)->count(),
                'omitidos' => $dia()->where('estado', 'omitido')->count(),
                'dias' => RegistroAgente::DIAS,
            ],
        ]);
    }

    // ─────────────────────────────────────────────

    private function propio(AgenteCuenta $agente): void
    {
        abort_unless($agente->id_cuenta === Auth::user()->cuentaId(), 404);
    }

    /** Por qué no puede responder todavía (null = puede). */
    private function impedimento(AgenteCuenta $agente): ?string
    {
        if (! $agente->habilitado || ! $agente->agente?->activo) {
            return 'la plataforma lo tiene pausado.';
        }
        if (! $agente->instancias) {
            return 'elige al menos un número donde responda.';
        }
        if ($faltan = $agente->camposFaltantes()) {
            return 'completa '.implode(', ', $faltan).'.';
        }

        return null;
    }

    /** Solo números de la cuenta y que no use otro agente. */
    private function validarInstancias(AgenteCuenta $agente, array $instancias): array
    {
        $propias = Dispositivos::where('id_usuario', $agente->id_cuenta)->pluck('instancia')->all();
        $instancias = array_values(array_unique(array_intersect($instancias, $propias)));

        $ocupadas = AgenteCuenta::deCuenta($agente->id_cuenta)->where('id', '!=', $agente->id)->get(['instancias'])
            ->flatMap(fn ($a) => $a->instancias ?? [])->all();
        if (array_intersect($instancias, $ocupadas)) {
            throw ValidationException::withMessages(['instancias' => 'Uno de los números ya tiene otro agente. Cada número puede tener un solo agente.']);
        }

        return $instancias;
    }

    /** Números de la cuenta: [{instancia, etiqueta, numero, conectado}]. */
    private function dispositivos(int $cuenta)
    {
        return Dispositivos::where('id_usuario', $cuenta)->orderBy('id')->get(['instancia', 'numero', 'nombre_perfil', 'estado_conexion', 'canal'])
            ->map(fn ($d) => [
                'instancia' => $d->instancia,
                'numero' => $d->numero,
                'etiqueta' => $d->esInstagram() ? 'Instagram '.$d->nombre_perfil : trim(($d->nombre_perfil ?: 'Número').($d->numero ? ' · +'.$d->numero : '')),
                'conectado' => $d->estado_conexion === 'open',
            ]);
    }
}
