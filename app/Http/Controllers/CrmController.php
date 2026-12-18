<?php

namespace App\Http\Controllers;

use App\Models\Caso;
use App\Models\CasoEvento;
use App\Models\Contacto;
use App\Models\Embudo;
use App\Models\Etapa;
use App\Models\Integracion;
use App\Models\User;
use App\Services\Crm;
use App\Services\Reuniones;
use App\Support\Contactos;
use App\Support\PlantillasEmbudo;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/**
 * Tablero del CRM (kanban por embudo) y acciones sobre los casos.
 * Las acciones responden JSON (el tablero se actualiza sin recargar).
 * Permisos: todo miembro entra y trabaja sus casos (mover, editar, notas); crm.todos (ver casos de otros y la cola),
 * crm.gestionar (crear, reasignar, cambiar de embudo, la cola y trabajar casos ajenos).
 */
class CrmController extends Controller
{
    // Los casos cerrados (ganados, perdidos, terminados) se muestran en el tablero durante estos días.
    private const DIAS_CERRADOS = 30;

    private const MAX_POR_ETAPA = 200;

    public function __construct(private Crm $crm) {}

    public function index(Request $request)
    {
        $user = $this->permitir('crm.ver');
        $cuenta = $user->cuentaId();

        $embudos = Embudo::deCuenta($cuenta)->where('activo', true)->get(['id', 'nombre', 'prefijo', 'tipo', 'color']);
        $puedeCola = $user->tienePermiso('crm.todos');

        // Se entra al embudo elegido (o a la cola); se recuerda la última elección.
        $pedido = $request->query('embudo', session('crm.embudo'));
        $enCola = $pedido === 'cola' && $puedeCola;
        $actual = $enCola ? null : ($embudos->firstWhere('id', (int) $pedido) ?? $embudos->first());
        session(['crm.embudo' => $enCola ? 'cola' : $actual?->id]);

        $etapas = [];
        $casos = [];
        $embudo = null;
        // En la cola: «Por identificar» (estado cola) o «Descartadas» (charlas personales).
        $bandeja = $request->query('bandeja') === 'descartadas' ? 'descartadas' : 'cola';
        if ($enCola) {
            $casos = Caso::visiblesPara($user)->where('estado', $bandeja === 'descartadas' ? 'descartado' : 'cola')
                ->with(['contacto:id,nombre,telefono,jid', 'asignado:id,name,apellido_paterno', 'ultimaReunion'])
                ->orderByDesc('updated_at')->limit(300)->get()
                ->map(fn (Caso $c) => $this->json($c))->values();
        } elseif ($actual) {
            $embudo = Embudo::with('etapas')->find($actual->id);
            $etapas = $embudo->etapas->map(fn (Etapa $e) => ['id' => $e->id, 'nombre' => $e->nombre, 'color' => $e->color, 'tipo' => $e->tipo, 'reunion' => $e->reunion()['activo'] ?? false, 'reunionDuracion' => $e->reunion()['duracion'] ?? 30])->values();

            $q = trim((string) $request->query('q', ''));
            $asignado = $request->query('asignado');

            $casos = Caso::visiblesPara($user)
                ->where('id_embudo', $embudo->id)
                ->where(fn ($w) => $w->where('estado', 'abierto')->orWhere('cerrado_en', '>=', now()->subDays(self::DIAS_CERRADOS)))
                ->when($asignado === 'yo', fn ($w) => $w->where('id_asignado', $user->id))
                ->when($asignado === 'sin', fn ($w) => $w->whereNull('id_asignado'))
                ->when(is_numeric($asignado), fn ($w) => $w->where('id_asignado', (int) $asignado))
                ->when($q !== '', function ($w) use ($q) {
                    $like = '%'.mb_strtolower($q).'%';
                    $digitos = preg_replace('/\D/', '', $q);
                    $w->where(fn ($x) => $x->whereRaw('LOWER(casos.titulo) LIKE ?', [$like])
                        ->orWhereHas('contacto', fn ($c) => $c->whereRaw('LOWER(nombre) LIKE ?', [$like])
                            ->when($digitos !== '', fn ($c) => $c->orWhere('telefono', 'like', "%{$digitos}%"))));
                })
                ->with(['contacto:id,nombre,telefono,jid', 'asignado:id,name,apellido_paterno', 'embudo:id,prefijo', 'etapa:id,acciones', 'ultimaReunion'])
                ->orderByDesc('updated_at')
                ->limit(self::MAX_POR_ETAPA * max(1, count($etapas)))
                ->get()
                ->map(fn (Caso $c) => $this->json($c))
                ->values();
        }

        return Inertia::render('Crm/Tablero', [
            'embudos' => $embudos,
            'embudo' => $embudo ? ['id' => $embudo->id, 'nombre' => $embudo->nombre, 'tipo' => $embudo->tipo, 'campos' => $embudo->campos ?? [], 'avance' => $embudo->avanceIa()['modo']] : null,
            'etapas' => $etapas,
            'casos' => $casos,
            'equipo' => $this->equipo($cuenta),
            'dispositivos' => $user->dispositivosPermitidos()->orderBy('created_at')->get(['instancia', 'nombre_perfil', 'numero'])
                ->map(fn ($d) => ['instancia' => $d->instancia, 'nombre' => $d->nombre_perfil ?: ($d->numero ? '+'.$d->numero : 'Número')]),
            'vista' => $enCola ? 'cola' : 'embudo',
            'bandeja' => $bandeja,
            'descartadasTotal' => $puedeCola ? Caso::where('id_cuenta', $cuenta)->where('estado', 'descartado')->count() : null,
            'colaTotal' => $puedeCola ? Caso::where('id_cuenta', $cuenta)->where('estado', 'cola')->count() : null,
            'colaActiva' => \App\Models\CrmAjuste::de($cuenta)->cola_activa,
            'filtros' => ['q' => $request->query('q', ''), 'asignado' => $request->query('asignado')],
            'puede' => [
                'gestionar' => $user->tienePermiso('crm.gestionar'),
                'configurar' => $user->tienePermiso('embudos.configurar'),
                'todos' => $user->tienePermiso('crm.todos'),
            ],
            'diasCerrados' => self::DIAS_CERRADOS,
            // Reuniones de Google Meet: la cuenta conectó Google en Integraciones.
            'google' => Integracion::google($cuenta) !== null,
            // Configuración del embudo abierto, en su propio tablero (editor, nuevas etapas, nuevo embudo).
            'config' => $user->tienePermiso('embudos.configurar') ? [
                'embudo' => $embudo ? EmbudoController::editor($embudo) : null,
                'plantillas' => PlantillasEmbudo::catalogo(),
                'colores' => PlantillasEmbudo::COLORES,
                'tiposCampo' => PlantillasEmbudo::TIPOS_CAMPO,
                'iaDisponible' => app(\App\Services\Gemini::class)->disponible(),
            ] : null,
            // ?configurar=1 abre el editor del embudo; ?nuevo=1 el de nuevo embudo (el "+" del menú).
            // ?caso=ID abre el detalle del caso (enlace del aviso de asignación).
            'abrirCaso' => $request->integer('caso') ?: null,
            'abrir' => $request->boolean('configurar') ? 'editor' : ($request->boolean('nuevo') ? 'nuevo' : null),
        ]);
    }

    /** Nuevo caso: desde el chat (instancia + jid) o a mano (teléfono + nombre). */
    public function store(Request $request)
    {
        $user = $this->permitir('crm.gestionar');
        $data = $request->validate([
            'id_embudo' => 'required|integer',
            'id_etapa' => 'nullable|integer',
            'titulo' => 'required|string|max:150',
            'descripcion' => 'nullable|string|max:2000',
            'instancia' => 'nullable|string|max:100',
            'jid' => 'nullable|string|max:120',
            'telefono' => 'nullable|string|max:25',
            'nombre' => 'nullable|string|max:255',
            'id_asignado' => 'nullable|integer',
            'valor' => 'nullable|numeric|min:0|max:9999999999',
            'prioridad' => ['nullable', Rule::in(Caso::PRIORIDADES)],
            'campos' => 'nullable|array',
        ], ['titulo.required' => 'Ponle un título al caso.']);

        $embudo = Embudo::where('id_cuenta', $user->cuentaId())->findOrFail($data['id_embudo']);

        // Número por el que se atiende: debe ser uno al que el usuario tiene acceso.
        $dispositivo = null;
        if (! empty($data['instancia'])) {
            $dispositivo = $user->dispositivosPermitidos()->where('instancia', $data['instancia'])->first();
            abort_unless($dispositivo, 403);
        }

        $contacto = null;
        if (! empty($data['jid'])) {
            abort_unless($dispositivo, 422, 'Falta el número del chat.');
            $contacto = Contactos::deChat($dispositivo, $data['jid'], $data['nombre'] ?? null);
        } elseif (! empty($data['telefono'])) {
            $telefono = \App\Services\WhatsappSistema::normalizar($data['telefono']);
            if (! $telefono) {
                return response()->json(['errors' => ['telefono' => ['Escribe el celular con código de país (ej: 51 999 999 999).']]], 422);
            }
            $contacto = Contacto::where('id_cuenta', $user->cuentaId())->where('telefono', $telefono)->first()
                ?? Contactos::registrar($user->cuentaId(), "{$telefono}@s.whatsapp.net", $telefono, $data['nombre'] ?? null);
        }

        // Sin "ver todos", el caso queda a su cargo (si no, no lo vería).
        $asignado = $data['id_asignado'] ?? null;
        if (! $user->tienePermiso('crm.todos')) {
            $asignado = $user->id;
        }

        $caso = $this->crm->crear($embudo, [
            'id_etapa' => $data['id_etapa'] ?? null,
            'titulo' => trim($data['titulo']),
            'descripcion' => trim((string) ($data['descripcion'] ?? '')) ?: null,
            'id_contacto' => $contacto?->id,
            'instancia' => $dispositivo?->instancia,
            'id_asignado' => $asignado ? $this->miembro($user, (int) $asignado)->id : null,
            'valor' => $data['valor'] ?? null,
            'prioridad' => $data['prioridad'] ?? null,
            'campos' => $data['campos'] ?? [],
        ], $user);

        return response()->json(['caso' => $this->json($caso->fresh(['contacto', 'asignado', 'embudo']))], 201);
    }

    /** Detalle para el panel lateral: datos, campos e historial. */
    public function show(Caso $caso)
    {
        $user = $this->permitir('crm.ver');
        $this->visible($caso, $user);

        $caso->load(['contacto', 'asignado', 'embudo.etapas']);
        $eventos = CasoEvento::where('id_caso', $caso->id)->with('usuario:id,name,apellido_paterno')
            ->orderByDesc('created_at')->orderByDesc('id')->limit(100)->get()
            ->map(fn (CasoEvento $e) => [
                'id' => $e->id,
                'tipo' => $e->tipo,
                'texto' => $e->texto,
                'autor' => $e->usuario?->nombreCompleto() ?? ($e->tipo === 'automatizacion' ? 'Automatización' : (($e->datos['origen'] ?? null) === 'ia' ? 'IA' : 'Sistema')),
                'fecha' => $e->created_at?->toIso8601String(),
            ]);

        return response()->json([
            'caso' => $this->json($caso),
            'embudo' => $caso->embudo ? ['id' => $caso->embudo->id, 'nombre' => $caso->embudo->nombre, 'campos' => $caso->embudo->campos ?? []] : null,
            'etapas' => $caso->embudo ? $caso->embudo->etapas->map(fn ($e) => ['id' => $e->id, 'nombre' => $e->nombre, 'color' => $e->color, 'tipo' => $e->tipo, 'reunion' => $e->reunion()['activo'] ?? false, 'reunionDuracion' => $e->reunion()['duracion'] ?? 30]) : [],
            'embudos' => Embudo::deCuenta($caso->id_cuenta)->where('activo', true)->get(['id', 'nombre', 'color']),
            'eventos' => $eventos,
            'otrosCasos' => $caso->id_contacto
                ? Caso::visiblesPara($user)->where('id_contacto', $caso->id_contacto)->where('casos.id', '!=', $caso->id)
                    ->with('embudo:id,nombre', 'etapa:id,nombre')->latest()->limit(10)->get()
                    ->map(fn ($c) => ['id' => $c->id, 'titulo' => $c->titulo, 'embudo' => $c->embudo?->nombre, 'etapa' => $c->etapa?->nombre, 'estado' => $c->estado])
                : [],
        ]);
    }

    public function update(Request $request, Caso $caso)
    {
        $user = $this->trabaja($caso);
        $data = $request->validate([
            'titulo' => 'sometimes|required|string|max:150',
            'descripcion' => 'sometimes|nullable|string|max:2000',
            'valor' => 'sometimes|nullable|numeric|min:0|max:9999999999',
            'prioridad' => ['sometimes', 'nullable', Rule::in(Caso::PRIORIDADES)],
            'campos' => 'sometimes|array',
            'id_asignado' => 'sometimes|nullable|integer',
        ]);

        $destino = null;
        if (array_key_exists('id_asignado', $data)) {
            // Cambiar el responsable es de quien gestiona; sin "ver todos", solo puede tomarlo él (no lo perdería de vista).
            abort_unless($user->tienePermiso('crm.gestionar'), 403);
            abort_if(! $user->tienePermiso('crm.todos') && (int) $data['id_asignado'] !== $user->id, 403);
            $destino = $data['id_asignado'] ? $this->miembro($user, (int) $data['id_asignado']) : null;
        }

        $this->crm->actualizar($caso, $data, $user);
        if (array_key_exists('id_asignado', $data)) {
            $this->crm->asignar($caso, $destino, $user);
        }

        return response()->json(['caso' => $this->json($caso->fresh(['contacto', 'asignado']))]);
    }

    public function mover(Request $request, Caso $caso)
    {
        $user = $this->trabaja($caso);
        $etapa = Etapa::where('id_embudo', $caso->id_embudo)->findOrFail((int) $request->validate(['id_etapa' => 'required|integer'])['id_etapa']);

        $this->crm->mover($caso, $etapa, $user);

        return response()->json(['caso' => $this->json($caso->fresh(['contacto', 'asignado']))]);
    }

    /** Envía el caso a un embudo: desde la cola (elegido por una persona) o cambiándolo de embudo. */
    public function ubicar(Request $request, Caso $caso)
    {
        $user = $this->permitir('crm.gestionar');
        $this->visible($caso, $user);
        $data = $request->validate(['id_embudo' => 'required|integer', 'id_etapa' => 'nullable|integer']);

        $embudo = Embudo::where('id_cuenta', $user->cuentaId())->findOrFail($data['id_embudo']);
        $etapa = isset($data['id_etapa']) ? Etapa::where('id_embudo', $embudo->id)->findOrFail($data['id_etapa']) : null;
        if ($caso->id_embudo === $embudo->id) {
            return response()->json(['caso' => $this->json($caso->fresh(['contacto', 'asignado', 'embudo']))]);
        }

        // Al sacarlo de la cola, queda a cargo de quien lo ubicó si no tenía responsable.
        if (in_array($caso->estado, ['cola', 'descartado'], true) && ! $caso->id_asignado) {
            $caso->update(['id_asignado' => $user->id]);
        }
        $this->crm->ubicar($caso, $embudo, $etapa, $user);

        return response()->json(['caso' => $this->json($caso->fresh(['contacto', 'asignado', 'embudo']))]);
    }

    /** «No es un caso»: de la cola a Descartadas. */
    public function descartar(Caso $caso)
    {
        $user = $this->permitir('crm.gestionar');
        $this->visible($caso, $user);
        abort_unless($caso->estado === 'cola', 422, 'Solo se descartan casos de la cola.');
        $this->crm->descartar($caso, $user);

        return response()->json(['caso' => $this->json($caso->fresh(['contacto', 'asignado']))]);
    }

    /** De Descartadas a la cola. */
    public function restaurar(Caso $caso)
    {
        $user = $this->permitir('crm.gestionar');
        $this->visible($caso, $user);
        abort_unless($caso->estado === 'descartado', 422, 'El caso no está descartado.');
        $this->crm->restaurar($caso, $user, 'Lo devolvió '.$user->nombreCompleto().'.');

        return response()->json(['caso' => $this->json($caso->fresh(['contacto', 'asignado']))]);
    }

    /** Descarta la sugerencia de etapa de la IA (para aceptarla se usa mover). */
    public function descartarSugerencia(Caso $caso)
    {
        $user = $this->trabaja($caso);
        $this->crm->descartarSugerencia($caso, $user);

        return response()->json(['caso' => $this->json($caso->fresh(['contacto', 'asignado', 'embudo']))]);
    }

    /** El coordinador no deriva el caso a quien sugirió la IA (para aceptarlo se cambia el responsable con update). */
    public function descartarDerivacion(Caso $caso, \App\Services\DerivacionCrm $derivacion)
    {
        $user = $this->trabaja($caso);
        abort_unless($user->tienePermiso('crm.gestionar'), 403);
        $derivacion->descartarSugerencia($caso, $user);

        return response()->json(['caso' => $this->json($caso->fresh(['contacto', 'asignado', 'embudo']))]);
    }

    public function nota(Request $request, Caso $caso)
    {
        $user = $this->permitir('crm.ver');
        $this->visible($caso, $user);
        $texto = trim($request->validate(['texto' => 'required|string|max:1000'])['texto']);

        $e = $this->crm->nota($caso, $user, $texto);

        return response()->json(['evento' => ['id' => $e->id, 'tipo' => 'nota', 'texto' => $e->texto, 'autor' => $user->nombreCompleto(), 'fecha' => $e->created_at?->toIso8601String()]]);
    }

    public function destroy(Caso $caso)
    {
        $user = Auth::user();
        abort_unless($user->esAdmin() && $caso->id_cuenta === $user->id, 403);
        $caso->delete();

        return response()->json(['ok' => true]);
    }

    /** Casos del contacto de un chat (panel CRM dentro del chat) y embudos para crear uno nuevo. */
    public function chat(Request $request, string $instancia)
    {
        $user = $this->permitir('crm.ver');
        $dispositivo = $user->dispositivosPermitidos()->where('instancia', $instancia)->firstOrFail();
        $jid = $request->validate(['jid' => 'required|string|max:120'])['jid'];

        $contacto = Contacto::where('id_cuenta', $dispositivo->id_usuario)->where('jid', $jid)->first();
        $casos = $contacto
            ? Caso::visiblesPara($user)->where('id_contacto', $contacto->id)->with(['contacto', 'asignado', 'embudo:id,nombre,prefijo', 'etapa:id,nombre,color,acciones'])
                ->orderByRaw("CASE WHEN estado = 'abierto' THEN 0 ELSE 1 END")->latest()->limit(20)->get()
                ->map(fn ($c) => $this->json($c) + ['embudo' => $c->embudo?->nombre, 'etapa' => $c->etapa?->nombre, 'etapaColor' => $c->etapa?->color])
            : [];

        return response()->json([
            'contacto' => $contacto ? ['id' => $contacto->id, 'nombre' => $contacto->nombre, 'telefono' => $contacto->telefono] : null,
            'casos' => $casos,
            'embudos' => Embudo::deCuenta($user->cuentaId())->where('activo', true)->with('etapas:id,id_embudo,nombre,tipo,orden')->get()
                ->map(fn ($e) => ['id' => $e->id, 'nombre' => $e->nombre, 'etapas' => $e->etapas->map(fn ($et) => ['id' => $et->id, 'nombre' => $et->nombre, 'tipo' => $et->tipo])]),
            'equipo' => $this->equipo($user->cuentaId()),
            'puedeGestionar' => $user->tienePermiso('crm.gestionar'),
            'puedeVerTodos' => $user->tienePermiso('crm.todos'),
        ]);
    }

    // ───────────────────────── Reuniones (Google Meet) ─────────────────────────

    /**
     * Agenda una reunión de Google Meet para el caso (al entrar a una etapa con "agendar reunión", o cuando se quiera)
     * y, si se pide, envía el enlace al cliente por WhatsApp con el mensaje de la etapa.
     */
    public function reunion(Request $request, Caso $caso, Reuniones $reuniones)
    {
        $user = $this->trabaja($caso);
        $data = $request->validate([
            'fecha' => 'required|date_format:Y-m-d',
            'hora' => 'required|date_format:H:i',
            'duracion' => 'required|integer|min:15|max:480',
            'titulo' => 'nullable|string|max:200',
            'invitado' => 'nullable|email|max:150',
            'enviar' => 'boolean',
        ]);
        $caso->load(['contacto', 'etapa', 'embudo', 'asignado']);

        if (! Integracion::google($caso->id_cuenta)) {
            return response()->json(['message' => 'La cuenta no tiene Google conectado. El administrador puede conectarlo en Integraciones.'], 422);
        }
        $enviar = (bool) ($data['enviar'] ?? false);
        if ($enviar && (! $caso->instancia || ! $caso->contacto?->jid)) {
            return response()->json(['message' => 'El caso no tiene un chat de WhatsApp al que enviar el enlace.'], 422);
        }
        try {
            $inicio = Reuniones::inicio($data['fecha'], $data['hora']);
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        $titulo = trim((string) ($data['titulo'] ?? '')) ?: 'Reunión'.($caso->contacto?->nombre ? " con {$caso->contacto->nombre}" : '')." · {$caso->codigo()}";
        try {
            $reunion = $reuniones->crear($caso->id_cuenta, $user, mb_substr($titulo, 0, 200), $inicio, (int) $data['duracion'],
                $caso->instancia, $caso->contacto?->jid, $caso, $data['invitado'] ?? null, $caso->titulo);
        } catch (\Throwable $e) {
            report($e);

            return response()->json(['message' => 'No se pudo crear la reunión: '.$e->getMessage()], 502);
        }

        $aviso = null;
        if ($enviar && $reunion->enlace) {
            $plantilla = $caso->etapa?->reunion()['mensaje'] ?? Etapa::MENSAJE_REUNION;
            try {
                $reuniones->enviar($reunion, Reuniones::componer($plantilla, $reunion, $caso));
                $this->crm->evento($caso, $user, 'reunion', 'Se envió el enlace de la reunión por WhatsApp.');
            } catch (\Throwable $e) {
                $aviso = 'La reunión se creó, pero no se pudo enviar el enlace: '.$e->getMessage();
            }
        }

        return response()->json(['caso' => $this->json($caso->fresh(['contacto', 'asignado', 'etapa', 'ultimaReunion'])), 'reunion' => $reunion->resumen(), 'aviso' => $aviso]);
    }

    /** "Omitir": la etapa pedía agendar una reunión y no hace falta (deja de mostrarse como pendiente). */
    public function omitirReunion(Caso $caso)
    {
        $this->trabaja($caso);
        $caso->update(['reunion_omitida_en' => now()]);

        return response()->json(['caso' => $this->json($caso->fresh(['contacto', 'asignado', 'etapa', 'ultimaReunion']))]);
    }

    /** Cambia el nombre del contacto del caso (solo en nuestra base). */
    public function renombrarContacto(Request $request, Caso $caso)
    {
        $this->trabaja($caso);
        abort_unless($caso->contacto, 422, 'El caso no tiene contacto.');
        $data = $request->validate(['nombre' => 'required|string|max:120']);

        Contactos::renombrar($caso->contacto, $data['nombre']);

        return response()->json(['caso' => $this->json($caso->fresh(['contacto', 'asignado', 'etapa', 'ultimaReunion']))]);
    }

    // ───────────────────────── Ayudantes ─────────────────────────

    private function json(Caso $c): array
    {
        return [
            'id' => $c->id,
            'codigo' => $c->codigo(),
            'titulo' => $c->titulo,
            'descripcion' => $c->descripcion,
            'idEmbudo' => $c->id_embudo,
            'clasificacion' => $c->clasificacion ? array_intersect_key($c->clasificacion, array_flip(['estado', 'motivo', 'origen', 'mensajes', 'intentos', 'ultimo', 'en', 'desde'])) : null,
            'idEtapa' => $c->id_etapa,
            'estado' => $c->estado,
            'valor' => $c->valor !== null ? (float) $c->valor : null,
            'prioridad' => $c->prioridad,
            'campos' => (object) ($c->campos ?? []),
            'instancia' => $c->instancia,
            // Avance con IA: etapa sugerida y último movimiento hecho por la IA (para deshacerlo).
            'ia' => [
                'sugerencia' => $c->avance['sugerencia'] ?? null,
                'movido' => ($c->avance['movido']['a'] ?? null) === $c->id_etapa && $c->id_etapa ? $c->avance['movido'] : null,
                // Coordinador de entrada: la IA sugiere derivarlo al responsable del embudo {id, nombre, embudo}.
                'derivar' => $c->clasificacion['derivar'] ?? null,
            ],
            'contacto' => $c->contacto ? [
                'id' => $c->contacto->id, 'nombre' => $c->contacto->nombre, 'telefono' => $c->contacto->telefono, 'jid' => $c->contacto->jid,
                'etiqueta' => $c->contacto->etiqueta(),
            ] : null,
            'asignado' => $c->asignado ? ['id' => $c->asignado->id, 'nombre' => $c->asignado->nombreCompleto()] : null,
            'etapaDesde' => $c->etapa_desde?->toIso8601String(),
            'creado' => $c->created_at?->toIso8601String(),
            'actualizado' => $c->updated_at?->toIso8601String(),
            'cerradoEn' => $c->cerrado_en?->toIso8601String(),
            // Reunión de Google Meet: la etapa pide agendarla (pendiente) y la última agendada.
            'reunion' => $c->estadoReunion(),
        ];
    }

    private function equipo(int $cuenta): array
    {
        return User::deCuenta($cuenta)
            ->where(fn ($q) => $q->whereNull('estado')->orWhere('estado', 'A'))
            ->whereNull('token_invitacion')
            ->orderBy('name')
            ->get()
            ->map(fn (User $u) => ['id' => $u->id, 'nombre' => $u->nombreCompleto()])
            ->values()
            ->all();
    }

    private function miembro(User $user, int $id): User
    {
        $m = User::deCuenta($user->cuentaId())->where(fn ($q) => $q->whereNull('estado')->orWhere('estado', 'A'))->find($id);
        abort_unless($m, 422, 'Esa persona no es de tu equipo.');

        return $m;
    }

    private function permitir(string $permiso): User
    {
        $user = Auth::user();
        abort_unless($user->tienePermiso($permiso), 403);

        return $user;
    }

    /** Mover, editar y decidir sugerencias: quien gestiona casos, o el responsable en su propio caso. */
    private function trabaja(Caso $caso): User
    {
        $user = Auth::user();
        $this->visible($caso, $user);
        abort_unless($user->tienePermiso('crm.gestionar') || $caso->id_asignado === $user->id, 403);

        return $user;
    }

    private function visible(Caso $caso, User $user): void
    {
        abort_unless(Caso::visiblesPara($user)->whereKey($caso->id)->exists(), 404);
    }
}
