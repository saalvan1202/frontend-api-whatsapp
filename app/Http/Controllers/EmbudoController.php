<?php

namespace App\Http\Controllers;

use App\Models\Caso;
use App\Models\CrmAjuste;
use App\Models\Embudo;
use App\Models\Etapa;
use App\Services\AvanceAutomatico;
use App\Services\Gemini;
use App\Support\PlantillasEmbudo;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * Configuración del pipeline: cola de entrada y cada embudo (etapas, colores, tipos y campos propios). Permiso "embudos.configurar".
 */
class EmbudoController extends Controller
{
    private const MAX_EMBUDOS = 20;

    private const MAX_ETAPAS = 15;

    private const MAX_CAMPOS = 20;

    private const MAX_MENSAJES = 3;

    /** A los cuántos minutos se avisa un caso sin atender (0 = no avisar). */
    public const MINUTOS_PENDIENTE = [0, 15, 30, 60, 120];

    /** Variables de los mensajes automáticos (las reemplaza EnviarMensajeEtapa). */
    private const VARIABLES_MENSAJE = ['{nombre}', '{caso}', '{etapa}', '{embudo}', '{responsable}'];

    /** Configuración del pipeline: la cola de entrada (cada embudo se configura en su propio tablero). */
    public function configuracion()
    {
        $cuenta = $this->permitir();

        return Inertia::render('Crm/Configuracion', [
            'ajustes' => CrmAjuste::de($cuenta)->only(['cola_activa', 'ia_activa', 'descartar_personales', 'reevaluar_descartadas', 'id_coordinador', 'derivacion', 'minutos_pendiente']),
            // Para elegir al coordinador de entrada (y ver qué embudos ya tienen responsable).
            'equipo' => self::equipo($cuenta),
            'pushDisponible' => app(\App\Services\PushNotificaciones::class)->disponible(),
            'iaDisponible' => app(\App\Services\Gemini::class)->disponible(),
            'colaTotal' => Caso::where('id_cuenta', $cuenta)->where('estado', 'cola')->count(),
            'descartadasTotal' => Caso::where('id_cuenta', $cuenta)->where('estado', 'descartado')->count(),
            // Cómo identifica la cola cada embudo (palabras clave y descripción para la IA).
            'embudos' => Embudo::deCuenta($cuenta)->where('activo', true)->get()->map(fn (Embudo $e) => [
                'id' => $e->id,
                'nombre' => $e->nombre,
                'color' => $e->color,
                'palabras' => $e->palabrasClave(),
                'descripcionIa' => $e->entrada['descripcion'] ?? '',
                'avance' => $e->avanceIa()['modo'],
                'responsable' => $e->responsable()?->nombreCompleto(),
            ]),
        ]);
    }

    /** Datos del editor de un embudo (se abre desde su tablero). */
    public static function editor(Embudo $e): array
    {
        $e->loadMissing('etapas');
        $abiertos = Caso::where('id_embudo', $e->id)->where('estado', 'abierto')
            ->groupBy('id_etapa')->selectRaw('id_etapa, COUNT(*) AS total')->pluck('total', 'id_etapa');

        return [
            'id' => $e->id,
            'nombre' => $e->nombre,
            'prefijo' => $e->prefijo,
            'descripcion' => $e->descripcion,
            'entrada' => ['descripcion' => $e->entrada['descripcion'] ?? '', 'palabras' => $e->palabrasClave()],
            'tipo' => $e->tipo,
            'color' => $e->color,
            'activo' => $e->activo,
            'campos' => $e->campos ?? [],
            'avance' => $e->avanceIa(),
            'id_responsable' => $e->id_responsable,
            'etapas' => $e->etapas->map(fn (Etapa $et) => [
                'id' => $et->id, 'nombre' => $et->nombre, 'color' => $et->color, 'tipo' => $et->tipo, 'casos' => (int) ($abiertos[$et->id] ?? 0),
                'criterio' => $et->criterio ?? '', 'mensajes' => $et->mensajes(), 'mover' => $et->mover(), 'reunion' => $et->reunion(),
            ])->values(),
            'casosAbiertos' => (int) $abiertos->sum(),
        ];
    }

    /** Cola de entrada (un caso por conversación nueva) y clasificación con IA. */
    public function ajustes(Request $request)
    {
        $cuenta = $this->permitir();
        $data = $request->validate([
            'cola_activa' => 'required|boolean',
            'ia_activa' => 'required|boolean',
            'descartar_personales' => 'sometimes|boolean',
            'reevaluar_descartadas' => 'sometimes|boolean',
            'id_coordinador' => 'sometimes|nullable|integer',
            'derivacion' => ['sometimes', Rule::in(CrmAjuste::DERIVACIONES)],
            'minutos_pendiente' => ['sometimes', 'integer', Rule::in(self::MINUTOS_PENDIENTE)],
        ]);
        if (! empty($data['id_coordinador'])) {
            $this->miembro($cuenta, (int) $data['id_coordinador'], 'id_coordinador');
        }

        $antes = CrmAjuste::de($cuenta)->cola_activa;
        CrmAjuste::updateOrCreate(['id_cuenta' => $cuenta], $data);

        if ($antes === $data['cola_activa']) {
            return back()->with('message', 'Ajustes de la cola guardados.');
        }

        return back()->with('message', $data['cola_activa']
            ? 'Cola de entrada activa: cada conversación nueva entra como caso sin identificar.'.($data['ia_activa'] ? ' La IA la clasificará.' : '')
            : 'Cola de entrada desactivada.');
    }

    /** Nuevo embudo desde una plantilla (ventas, soporte, tickets) o en blanco. */
    public function store(Request $request)
    {
        $cuenta = $this->permitir();
        $data = $request->validate([
            'plantilla' => ['nullable', Rule::in(array_keys(PlantillasEmbudo::LISTA))],
            'nombre' => 'nullable|string|max:80',
        ]);

        if (Embudo::where('id_cuenta', $cuenta)->count() >= self::MAX_EMBUDOS) {
            return back()->withErrors(['error' => 'Llegaste al máximo de '.self::MAX_EMBUDOS.' embudos.']);
        }

        $clave = $data['plantilla'] ?? null;
        $plantilla = $clave ? PlantillasEmbudo::LISTA[$clave] : null;

        $embudo = DB::transaction(function () use ($cuenta, $clave, $plantilla, $data) {
            $embudo = Embudo::create([
                'id_cuenta' => $cuenta,
                'nombre' => $nombre = trim($data['nombre'] ?? '') ?: ($plantilla['nombre'] ?? 'Nuevo embudo'),
                'prefijo' => Embudo::prefijoDe($nombre),
                'entrada' => ['descripcion' => $plantilla['ia'] ?? '', 'palabras' => $plantilla['palabras'] ?? []],
                'descripcion' => $plantilla['descripcion'] ?? null,
                'tipo' => $clave ?? 'otro',
                'color' => $plantilla['color'] ?? 'vino',
                'orden' => (int) Embudo::where('id_cuenta', $cuenta)->max('orden') + 1,
                'campos' => $clave ? PlantillasEmbudo::campos($clave) : [],
            ]);
            $etapas = $clave ? PlantillasEmbudo::etapas($clave) : [
                ['nombre' => 'Nuevo', 'color' => 'gris', 'tipo' => 'abierta'],
                ['nombre' => 'En proceso', 'color' => 'azul', 'tipo' => 'abierta'],
                ['nombre' => 'Terminado', 'color' => 'verde', 'tipo' => 'cerrada'],
            ];
            foreach ($etapas as $i => $et) {
                $embudo->etapas()->create($et + ['orden' => $i]);
            }

            return $embudo;
        });

        // Se abre su tablero con el editor para ajustarlo.
        return redirect()->route('crm', ['embudo' => $embudo->id, 'configurar' => 1])
            ->with('message', "Embudo «{$embudo->nombre}» creado. Ajusta sus etapas a tu proceso.");
    }

    /** Guarda todo el embudo: datos, etapas (en orden) y campos. Las etapas que no vienen se eliminan si no tienen casos. */
    public function update(Request $request, Embudo $embudo)
    {
        $this->propio($embudo);
        $data = $request->validate([
            'nombre' => 'required|string|max:80',
            'prefijo' => ['required', 'string', 'max:6', 'regex:/^[A-Za-z0-9]+$/'],
            'descripcion' => 'nullable|string|max:255',
            'entrada' => 'array',
            'entrada.descripcion' => 'nullable|string|max:500',
            'entrada.palabras' => 'array|max:40',
            'entrada.palabras.*' => 'string|max:40',
            'color' => ['required', Rule::in(PlantillasEmbudo::COLORES)],
            'activo' => 'boolean',
            'etapas' => 'required|array|min:2|max:'.self::MAX_ETAPAS,
            'etapas.*.id' => 'nullable|integer',
            'etapas.*.nombre' => 'required|string|max:60',
            'etapas.*.color' => ['required', Rule::in(PlantillasEmbudo::COLORES)],
            'etapas.*.tipo' => ['required', Rule::in(Etapa::TIPOS)],
            'etapas.*.criterio' => 'nullable|string|max:300',
            'etapas.*.mensajes' => 'array|max:'.self::MAX_MENSAJES,
            'etapas.*.mensajes.*.texto' => 'required|string|max:1000',
            'etapas.*.mensajes.*.minutos' => 'nullable|integer|min:0|max:10080',
            'etapas.*.mensajes.*.activo' => 'boolean',
            'etapas.*.mover' => 'nullable|array',
            'etapas.*.mover.activo' => 'boolean',
            'etapas.*.mover.cuando' => ['required_with:etapas.*.mover', Rule::in(AvanceAutomatico::CUANDO)],
            'etapas.*.mover.minutos' => 'nullable|integer|min:0|max:10080',
            'etapas.*.mover.destino' => ['required_with:etapas.*.mover', 'regex:/^(siguiente|\d+)$/'],
            'etapas.*.reunion' => 'nullable|array',
            'etapas.*.reunion.activo' => 'boolean',
            'etapas.*.reunion.duracion' => 'nullable|integer|min:15|max:480',
            'etapas.*.reunion.mensaje' => 'nullable|string|max:1000',
            'avance' => 'array',
            'avance.modo' => ['nullable', Rule::in(Embudo::MODOS_AVANCE)],
            'avance.cerrar' => 'boolean',
            'avance.respuestas' => 'boolean',
            'id_responsable' => 'sometimes|nullable|integer',
            'campos' => 'array|max:'.self::MAX_CAMPOS,
            'campos.*.clave' => 'nullable|string|max:40',
            'campos.*.nombre' => 'required|string|max:60',
            'campos.*.tipo' => ['required', Rule::in(PlantillasEmbudo::TIPOS_CAMPO)],
            'campos.*.opciones' => 'array|max:30',
            'campos.*.opciones.*' => 'string|max:60',
        ], [
            'etapas.min' => 'El embudo necesita al menos 2 etapas.',
            'prefijo.regex' => 'El prefijo solo lleva letras y números (ej: VEN).',
            'etapas.*.nombre.required' => 'Cada etapa necesita un nombre.',
            'campos.*.nombre.required' => 'Cada campo necesita un nombre.',
            'etapas.*.mensajes.*.texto.required' => 'Cada mensaje automático necesita un texto.',
            'etapas.*.mensajes.max' => 'Máximo '.self::MAX_MENSAJES.' mensajes automáticos por etapa.',
        ]);

        if (! collect($data['etapas'])->contains('tipo', 'abierta')) {
            throw ValidationException::withMessages(['etapas' => 'Debe haber al menos una etapa abierta (donde se trabajan los casos).']);
        }

        $campos = $this->campos($data['campos'] ?? []);
        if (! empty($data['id_responsable'])) {
            $this->miembro($embudo->id_cuenta, (int) $data['id_responsable'], 'id_responsable');
        }

        DB::transaction(function () use ($embudo, $data, $campos) {
            $actuales = $embudo->etapas()->get()->keyBy('id');
            $quedan = collect($data['etapas'])->pluck('id')->filter()->map(fn ($id) => (int) $id);

            // "Pasar a otra etapa": el destino debe ser otra etapa que se queda en el embudo.
            foreach ($data['etapas'] as $et) {
                $destino = $et['mover']['destino'] ?? 'siguiente';
                if (! empty($et['mover']) && $destino !== 'siguiente' && (! $quedan->contains((int) $destino) || (int) $destino === (int) ($et['id'] ?? 0))) {
                    throw ValidationException::withMessages(['etapas' => "«{$et['nombre']}» pasa a una etapa que no existe o es ella misma: elige otra."]);
                }
            }

            // Etapas quitadas: solo si no tienen casos.
            foreach ($actuales->except($quedan->all()) as $etapa) {
                if (Caso::where('id_etapa', $etapa->id)->exists()) {
                    throw ValidationException::withMessages(['etapas' => "La etapa «{$etapa->nombre}» tiene casos: muévelos a otra etapa antes de quitarla."]);
                }
                $etapa->delete();
            }

            foreach ($data['etapas'] as $i => $et) {
                $valores = [
                    'nombre' => trim($et['nombre']), 'color' => $et['color'], 'tipo' => $et['tipo'], 'orden' => $i,
                    'criterio' => trim((string) ($et['criterio'] ?? '')) ?: null,
                    // Automatizaciones al entrar a la etapa: mensajes, pasar a otra etapa y agendar reunión.
                    'acciones' => [...array_map(fn ($m) => [
                        'tipo' => 'mensaje', 'texto' => trim($m['texto']), 'minutos' => (int) ($m['minutos'] ?? 0), 'activo' => (bool) ($m['activo'] ?? true),
                    ], $et['mensajes'] ?? []), ...(empty($et['mover']) ? [] : [[
                        'tipo' => 'mover', 'activo' => (bool) ($et['mover']['activo'] ?? true), 'cuando' => $et['mover']['cuando'],
                        'minutos' => $et['mover']['cuando'] === 'respuesta' ? 0 : (int) ($et['mover']['minutos'] ?? 0),
                        'destino' => (string) $et['mover']['destino'],
                    ]]), ...(empty($et['reunion']) ? [] : [[
                        'tipo' => 'reunion', 'activo' => (bool) ($et['reunion']['activo'] ?? true),
                        'duracion' => (int) ($et['reunion']['duracion'] ?? 30) ?: 30,
                        'mensaje' => trim((string) ($et['reunion']['mensaje'] ?? '')) ?: Etapa::MENSAJE_REUNION,
                    ]])] ?: null,
                ];
                $existente = isset($et['id']) ? $actuales->get((int) $et['id']) : null;
                if ($existente) {
                    $tipoAntes = $existente->tipo;
                    $existente->update($valores);
                    if ($tipoAntes !== $et['tipo']) {
                        // Cambió el tipo: los casos de la etapa toman el nuevo estado.
                        Caso::where('id_etapa', $existente->id)->update([
                            'estado' => Etapa::ESTADO_CASO[$et['tipo']],
                            'cerrado_en' => $et['tipo'] === 'abierta' ? null : DB::raw('COALESCE(cerrado_en, CURRENT_TIMESTAMP)'),
                        ]);
                    }
                } else {
                    $embudo->etapas()->create($valores);
                }
            }

            $embudo->update([
                'nombre' => trim($data['nombre']),
                'prefijo' => strtoupper($data['prefijo']),
                'descripcion' => $data['descripcion'] ?? null,
                'entrada' => [
                    'descripcion' => trim((string) ($data['entrada']['descripcion'] ?? '')),
                    'palabras' => array_values(array_unique(array_filter(array_map('trim', $data['entrada']['palabras'] ?? [])))),
                ],
                'color' => $data['color'],
                'activo' => $data['activo'] ?? $embudo->activo,
                'campos' => $campos,
                'id_responsable' => array_key_exists('id_responsable', $data) ? ($data['id_responsable'] ?: null) : $embudo->id_responsable,
                'avance' => [
                    'modo' => $data['avance']['modo'] ?? $embudo->avanceIa()['modo'],
                    'cerrar' => (bool) ($data['avance']['cerrar'] ?? $embudo->avanceIa()['cerrar']),
                    'respuestas' => (bool) ($data['avance']['respuestas'] ?? $embudo->avanceIa()['respuestas']),
                ],
            ]);
        });

        return redirect()->route('crm', ['embudo' => $embudo->id])->with('message', "Embudo «{$embudo->nombre}» guardado.");
    }

    /**
     * La IA escribe (texto vacío) o mejora un mensaje automático de una etapa. Devuelve una propuesta: no guarda nada.
     * La etapa puede no existir aún (se está creando en el editor): llegan su nombre, tipo y criterio.
     */
    public function mensajeIa(Request $request, Embudo $embudo, Gemini $gemini)
    {
        $this->propio($embudo);
        $data = $request->validate([
            'etapa' => 'required|string|max:60',
            'tipo' => ['required', Rule::in(Etapa::TIPOS)],
            'criterio' => 'nullable|string|max:300',
            'minutos' => 'nullable|integer|min:0|max:43200',
            'texto' => 'nullable|string|max:1000',
        ]);
        if (! $gemini->disponible()) {
            return response()->json(['error' => 'La IA no está configurada (falta GEMINI_API_KEY).'], 422);
        }

        $r = $gemini->redactarMensaje([
            'embudo' => $embudo->nombre,
            'descripcion' => $embudo->descripcion ?: ($embudo->entrada['descripcion'] ?? null),
            'etapa' => $data['etapa'],
            'tipo' => $data['tipo'],
            'criterio' => $data['criterio'] ?? null,
            'minutos' => (int) ($data['minutos'] ?? 0),
        ], (string) ($data['texto'] ?? ''), self::VARIABLES_MENSAJE);

        if (isset($r['error'])) {
            return response()->json(['error' => ! empty($r['temporal'])
                ? 'La IA está ocupada en este momento. Prueba de nuevo en unos segundos.'
                : 'La IA no pudo escribir el mensaje.'], 503);
        }

        return response()->json(['texto' => $r['texto']]);
    }

    public function destroy(Embudo $embudo)
    {
        $this->propio($embudo);
        if ($embudo->casos()->exists()) {
            return back()->withErrors(['error' => "«{$embudo->nombre}» tiene casos. Desactívalo en lugar de eliminarlo para conservar su historial."]);
        }
        $embudo->delete();

        return redirect()->route('crm')->with('message', "Embudo «{$embudo->nombre}» eliminado.");
    }

    // ───────────────────────── Ayudantes ─────────────────────────

    /** Campos con clave estable (la clave identifica el dato guardado en cada caso; no cambia si se renombra el campo). */
    private function campos(array $campos): array
    {
        $usadas = [];
        $limpios = [];
        foreach ($campos as $c) {
            $clave = Str::slug($c['clave'] ?? '', '_') ?: Str::slug($c['nombre'], '_') ?: 'campo';
            $base = $clave;
            for ($n = 2; in_array($clave, $usadas, true); $n++) {
                $clave = "{$base}_{$n}";
            }
            $usadas[] = $clave;

            $opciones = $c['tipo'] === 'opcion' ? array_values(array_unique(array_filter(array_map('trim', $c['opciones'] ?? [])))) : [];
            if ($c['tipo'] === 'opcion' && ! $opciones) {
                throw ValidationException::withMessages(['campos' => "El campo «{$c['nombre']}» es de opciones: agrega al menos una opción."]);
            }
            $limpios[] = ['clave' => $clave, 'nombre' => trim($c['nombre']), 'tipo' => $c['tipo'], 'opciones' => $opciones];
        }

        return $limpios;
    }

    /** Personas activas de la cuenta (admin incluido), para elegir coordinador o responsable. */
    public static function equipo(int $cuenta): array
    {
        return \App\Models\User::deCuenta($cuenta)
            ->where(fn ($q) => $q->whereNull('estado')->orWhere('estado', 'A'))
            ->whereNull('token_invitacion')
            ->orderBy('name')
            ->get()
            ->map(fn (\App\Models\User $u) => ['id' => $u->id, 'nombre' => $u->nombreCompleto(), 'esAdmin' => $u->esAdmin(), 'area' => $u->rol?->nombre])
            ->values()
            ->all();
    }

    private function miembro(int $cuenta, int $id, string $campo): void
    {
        if (! collect(self::equipo($cuenta))->contains('id', $id)) {
            throw ValidationException::withMessages([$campo => 'Esa persona no es de tu equipo.']);
        }
    }

    private function permitir(): int
    {
        abort_unless(Auth::user()->tienePermiso('embudos.configurar'), 403);

        return Auth::user()->cuentaId();
    }

    private function propio(Embudo $embudo): void
    {
        abort_unless($embudo->id_cuenta === $this->permitir(), 404);
    }
}
