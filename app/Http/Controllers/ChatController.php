<?php

namespace App\Http\Controllers;

use App\Models\Caso;
use App\Models\ChatAsignacion;
use App\Models\ChatLectura;
use App\Models\ChatNota;
use App\Models\Contacto;
use App\Models\CrmAjuste;
use App\Models\Dispositivos;
use App\Models\Integracion;
use App\Models\Reunion;
use App\Models\User;
use App\Services\EvolutionApi;
use App\Services\Reuniones;
use App\Support\ChatEquipo;
use App\Support\ChatEventos;
use App\Support\ChatMensaje;
use App\Support\Contactos;
use App\Support\MensajesIa;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/**
 * Módulo de chat: lista de chats y contactos, mensajes, envío de todos los tipos, stickers y estados.
 * La fuente de los datos es la API (Evolution API guarda chats, contactos y mensajes en su base);
 * aquí solo se guardan en disco los archivos ya descargados y la biblioteca de stickers del usuario.
 */
class ChatController extends Controller
{
    private const POR_PAGINA = 40;

    private const MAX_KB = 65536; // 64 MB, el máximo de WhatsApp para documentos.

    public function __construct(private EvolutionApi $api) {}

    public function index(Request $request)
    {
        $user = Auth::user();
        $dispositivos = $user->dispositivosPermitidos()->orderBy('created_at')->get();

        $apiOnline = true;
        try {
            $remote = $dispositivos->contains(fn ($d) => ! $d->esInstagram()) ? $this->api->instances() : collect();
        } catch (\Throwable $e) {
            $apiOnline = false;
            $remote = collect();
        }

        $lista = $dispositivos
            // Las cuentas de Instagram no están en la API de WhatsApp: sus datos son los nuestros.
            ->filter(fn ($d) => $d->esInstagram() || $remote->has($d->instancia))
            ->map(function ($d) use ($remote) {
                if ($d->esInstagram()) {
                    return [
                        'instancia' => $d->instancia, 'nombre' => $d->nombre_perfil, 'numero' => null, 'foto' => $d->foto,
                        'estado' => $d->estado_conexion === 'open' ? 'open' : 'close', 'canal' => 'instagram',
                    ];
                }
                $r = $remote->get($d->instancia);

                return [
                    'instancia' => $d->instancia,
                    'nombre' => $r['profileName'] ?? $d->nombre_perfil,
                    'numero' => isset($r['ownerJid']) ? explode('@', $r['ownerJid'])[0] : $d->numero,
                    'foto' => $r['profilePicUrl'] ?? $d->foto,
                    'estado' => $r['connectionStatus'] ?? 'close',
                    'canal' => 'whatsapp',
                ];
            })->values();

        $pedida = $request->query('instancia');
        $actual = $lista->firstWhere('instancia', $pedida)
            ?? $lista->firstWhere('estado', 'open')
            ?? $lista->first();

        $leerEstados = null;
        $equipo = [];
        if ($actual) {
            // Que la instancia mande mensajes al webhook (se revisa como mucho una vez por hora).
            Cache::remember("chat:webhook:{$actual['instancia']}", 3600, fn () => $this->api->setWebhook($actual['instancia']) ?: null);

            if ($user->tienePermiso('estados.ver') && ($actual['canal'] ?? null) !== 'instagram') {
                try {
                    $leerEstados = (bool) ($this->api->settings($actual['instancia'])['readStatus'] ?? false);
                } catch (\Throwable $e) {
                    $leerEstados = null;
                }
            }

            $equipo = $this->equipo($dispositivos->firstWhere('instancia', $actual['instancia']));
        }

        return Inertia::render('Chat', [
            'dispositivos' => $lista,
            'instancia' => $actual['instancia'] ?? null,
            'seq' => $actual ? ChatEventos::seq($actual['instancia']) : 0,
            'leerEstados' => $leerEstados,
            'apiOnline' => $apiOnline,
            'equipo' => $equipo,
            'permisos' => $user->permisos(),
            'esAdmin' => $user->esAdmin(),
            'usuarioId' => $user->id,
            // Reuniones de Google Meet: la cuenta conectó Google en Integraciones.
            'reuniones' => $user->tienePermiso('chats.responder') && Integracion::google($user->cuentaId()) !== null,
            // Abrir un chat al entrar (enlace "Abrir chat" del CRM).
            'abrir' => $actual && $request->query('instancia') === $actual['instancia'] ? $request->query('jid') : null,
        ]);
    }

    // ───────────────────────── Listas ─────────────────────────

    /** Chats por página en la lista (scroll infinito). */
    public const CHATS_POR_PAGINA = 40;

    /**
     * Lista de chats por páginas. Con la Cola de entrada activa solo salen los chats con caso (abierto, en cola,
     * descartado o cerrado hace menos de 7 días): así no se carga cada conversación del número. Con la cola
     * apagada salen todos (nadie crearía el caso de un cliente nuevo).
     * Sin búsqueda, filtro ni cola (y viendo todos los chats) se pide a la API solo la página; si no, se filtra la lista
     * completa (en caché unos segundos) y se corta.
     * "incluir" (jid) devuelve además ese chat aunque no esté en la página ni tenga caso (abrir un chat desde un enlace).
     * "nuevo" (jid) devuelve solo ese chat si debe estar en la lista (un chat que acaba de escribir).
     */
    public function chats(Request $request, string $instancia)
    {
        $dispositivo = $this->acceso($instancia);
        $datos = $request->validate([
            'pagina' => 'nullable|integer|min:1|max:1000',
            'q' => 'nullable|string|max:100',
            'filtro' => 'nullable|in:todos,noLeidos,grupos,sinAsignar,mios,abiertos,resueltos',
            'incluir' => 'nullable|string|max:120',
            'nuevo' => 'nullable|string|max:120',
        ]);
        $pagina = (int) ($datos['pagina'] ?? 1);
        $q = $this->normalizar($datos['q'] ?? '');
        $filtro = $datos['filtro'] ?? 'todos';
        $veTodo = $this->veTodo();

        $asignaciones = ChatAsignacion::with('asignado:id,name,apellido_paterno')
            ->where('instancia', $instancia)
            ->get()
            ->keyBy('jid');
        $formatear = $this->formateadorChats($instancia, $dispositivo, $asignaciones);
        $visible = fn ($c) => ! empty($c['remoteJid']) && $c['remoteJid'] !== 'status@broadcast' && ! str_ends_with($c['remoteJid'], '@newsletter')
            // Sin "ver todos los chats", solo los derivados a esta persona.
            && ($veTodo || ($asignaciones[$c['remoteJid']]->id_asignado ?? null) === Auth::id());
        $soloCasos = CrmAjuste::where('id_cuenta', $dispositivo->id_usuario)->where('cola_activa', true)->exists();
        $conCaso = $soloCasos ? $this->jidsConCaso($dispositivo) : null;
        $valido = fn ($c) => $visible($c) && ($conCaso === null || isset($conCaso[$c['remoteJid']]));

        // Un chat que acaba de escribir: se agrega a la lista solo si le toca estar.
        if (! empty($datos['nuevo'])) {
            $crudo = collect($this->api->chats($instancia, null, 0, $datos['nuevo']))->first(fn ($c) => ($c['remoteJid'] ?? null) === $datos['nuevo']);

            return response()->json(['chat' => $crudo && $valido($crudo) ? $formatear($crudo) : null, 'soloCasos' => $soloCasos]);
        }

        if ($veTodo && ! $soloCasos && $q === '' && $filtro === 'todos') {
            // Solo la página pedida: la API ordena del más reciente al más antiguo.
            $crudos = $this->api->chats($instancia, self::CHATS_POR_PAGINA, ($pagina - 1) * self::CHATS_POR_PAGINA);
            $hayMas = count($crudos) === self::CHATS_POR_PAGINA;
            $chats = collect($crudos)->filter($valido)->map($formatear)->sortByDesc('hora')->values();
        } else {
            $crudos = Cache::remember("chat:lista:{$instancia}", 20, fn () => $this->api->chats($instancia));
            $todos = collect($crudos)->filter($valido)->map($formatear)
                ->filter(fn ($c) => $this->pasaFiltro($c, $filtro))
                ->filter(fn ($c) => $q === '' || str_contains($this->normalizar($c['nombre']), $q)
                    || str_contains((string) $c['numero'], $q) || str_contains($this->normalizar($c['ultimo']), $q))
                ->sortByDesc('hora')->values();
            $chats = $todos->slice(($pagina - 1) * self::CHATS_POR_PAGINA, self::CHATS_POR_PAGINA)->values();
            $hayMas = $todos->count() > $pagina * self::CHATS_POR_PAGINA;
        }

        // El chat que se abre por enlace, aunque no esté en esta página.
        $incluido = null;
        $jid = $datos['incluir'] ?? null;
        if ($jid && ! $chats->contains('jid', $jid)) {
            try {
                $crudo = collect($this->api->chats($instancia, null, 0, $jid))->first(fn ($c) => ($c['remoteJid'] ?? null) === $jid);
                $incluido = $crudo && $visible($crudo) ? $formatear($crudo) : null;
            } catch (\Throwable $e) {
                $incluido = null;
            }
        }

        return response()->json(['chats' => $chats, 'pagina' => $pagina, 'hayMas' => $hayMas, 'incluido' => $incluido, 'soloCasos' => $soloCasos]);
    }

    /**
     * Jids (el del chat y el del número) de los contactos con un caso que se muestra en Chats: abierto, en cola,
     * descartado (chat personal: también es un contacto) o cerrado/ganado/perdido hace menos de 7 días, atendido por este número (o sin número asignado).
     *
     * @return array<string, int>
     */
    private function jidsConCaso(Dispositivos $dispositivo): array
    {
        return Caso::query()
            ->join('contactos', 'contactos.id', '=', 'casos.id_contacto')
            ->where('casos.id_cuenta', $dispositivo->id_usuario)
            ->where(fn ($w) => $w->where('casos.instancia', $dispositivo->instancia)->orWhereNull('casos.instancia'))
            ->where(fn ($w) => $w->whereIn('casos.estado', ['abierto', 'cola', 'descartado'])
                ->orWhere(fn ($x) => $x->whereIn('casos.estado', ['ganado', 'perdido', 'cerrado'])->where('casos.cerrado_en', '>=', now()->subDays(7))))
            ->get(['contactos.jid', 'contactos.telefono'])
            ->flatMap(fn ($c) => array_filter([$c->jid, $c->telefono ? $c->telefono.'@s.whatsapp.net' : null]))
            ->flip()
            ->all();
    }

    /** Arma la fila de la lista de chats (nombre, foto, último mensaje, asignación) a partir del chat crudo de la API. */
    private function formateadorChats(string $instancia, Dispositivos $dispositivo, $asignaciones): \Closure
    {
        $contactos = $this->mapaContactos($instancia);
        $nombres = $this->mapaNombres($instancia);
        // Nombres puestos a mano por el equipo: mandan sobre los de WhatsApp.
        $editados = Contactos::nombresEditados($dispositivo->id_usuario);
        // Número real de los chats @lid que ya tienen contacto (si no hay nombre, se muestra el número).
        // Mensajes sin ver contados por Hilead (no el unreadCount de la API).
        $sinVer = ChatLectura::mapa($instancia);
        $telefonos = Contacto::where('id_cuenta', $dispositivo->id_usuario)->whereNotNull('telefono')->pluck('telefono', 'jid');
        // Nombres de grupos: solo si la lista trae algún grupo (con la cola activa no hay; en algunos números la API tarda mucho).
        $grupos = null;

        return function ($c) use ($instancia, $contactos, $nombres, $editados, $telefonos, $sinVer, &$grupos, $asignaciones) {
            $jid = $c['remoteJid'];
            $ultimo = $c['lastMessage'] ?? null;
            $esGrupo = str_ends_with($jid, '@g.us');
            $deMi = (bool) data_get($ultimo, 'key.fromMe', false);

            $nombre = $esGrupo
                ? (($grupos ??= $this->recordar("chat:grupos:{$instancia}", 600, fn () => $this->api->groupNames($instancia)))[$jid] ?? $c['name'] ?? null)
                : ($editados[$jid] ?? $contactos[$jid]['nombre'] ?? $c['pushName'] ?? $c['name'] ?? (! $deMi ? data_get($ultimo, 'pushName') : null) ?? ($nombres[$jid] ?? null));

            $numero = $this->numeroDe($jid) ?? ($esGrupo ? null : ($telefonos[$jid] ?? null));

            return [
                'jid' => $jid,
                'nombre' => $nombre ?: ($numero ? '+'.$numero : null),
                'numero' => $numero,
                'foto' => $c['profilePicUrl'] ?? ($contactos[$jid]['foto'] ?? null),
                'grupo' => $esGrupo,
                'ultimo' => $ultimo ? ChatMensaje::vistaPrevia($ultimo['message'] ?? [], $ultimo['messageType'] ?? null) : null,
                'ultimoDeMi' => $deMi,
                'hora' => (int) (data_get($ultimo, 'messageTimestamp') ?? 0) ?: (strtotime($c['updatedAt'] ?? '') ?: 0),
                'noLeidos' => (int) ($sinVer[$jid] ?? 0),
                'asignacion' => isset($asignaciones[$jid]) ? $asignaciones[$jid]->resumen() : null,
            ];
        };
    }

    // Mismos filtros que la lista del navegador (Chat.vue).
    private function pasaFiltro(array $c, string $filtro): bool
    {
        $a = $c['asignacion'];

        return match ($filtro) {
            'noLeidos' => $c['noLeidos'] > 0,
            'grupos' => $c['grupo'],
            'sinAsignar' => empty($a['idAsignado']),
            'mios' => ($a['idAsignado'] ?? null) === Auth::id(),
            'abiertos' => ($a['estado'] ?? null) !== 'resuelto',
            'resueltos' => ($a['estado'] ?? null) === 'resuelto',
            default => true,
        };
    }

    // Minúsculas y sin tildes (igual que normalizar() de Chat/util.js).
    private function normalizar(?string $texto): string
    {
        return Str::lower(Str::ascii(trim((string) $texto)));
    }

    public function contactos(string $instancia)
    {
        $this->permiso('contactos.ver');
        $this->acceso($instancia);

        $contactos = collect($this->mapaContactos($instancia))
            ->map(fn ($c, $jid) => ['jid' => $jid] + $c)
            ->filter(fn ($c) => ! str_ends_with($c['jid'], '@g.us'))
            ->sortBy(fn ($c) => Str::lower($c['nombre'] ?? 'zzz'))
            ->values();

        return response()->json(['contactos' => $contactos]);
    }

    /**
     * Vista previa de los mensajes no leídos (al pasar el mouse por un chat de la lista): los últimos `cantidad`
     * mensajes recibidos, del más viejo al más nuevo. No marca nada como leído.
     */
    public function vistaPrevia(Request $request, string $instancia)
    {
        $data = $request->validate([
            'jid' => 'required|string|max:120',
            'cantidad' => 'nullable|integer|min:1|max:20',
        ]);
        $this->accesoChat($instancia, $data['jid']);

        $res = $this->api->messages($instancia, ['key' => ['remoteJid' => $data['jid'], 'fromMe' => false]], 1, (int) ($data['cantidad'] ?? 5));

        return response()->json([
            'mensajes' => collect($res['records'])->map(fn ($r) => ChatMensaje::desde($r))->filter()->reverse()->values(),
        ]);
    }

    public function mensajes(Request $request, string $instancia)
    {
        $data = $request->validate([
            'jid' => 'required|string|max:120',
            'pagina' => 'nullable|integer|min:1',
        ]);
        $this->accesoChat($instancia, $data['jid']);

        $pagina = (int) ($data['pagina'] ?? 1);
        $res = $this->api->messages($instancia, ['key' => ['remoteJid' => $data['jid']]], $pagina, self::POR_PAGINA);

        // La API los devuelve del más nuevo al más viejo; el chat los muestra al revés.
        $mensajes = collect($res['records'])
            ->map(fn ($r) => ChatMensaje::desde($r))
            ->filter()
            ->reverse()
            ->values();

        // Con la primera página van las notas internas y la derivación del chat.
        $extra = [];
        if ($pagina === 1) {
            $extra['notas'] = ChatNota::with('usuario:id,name,apellido_paterno')
                ->where('instancia', $instancia)->where('jid', $data['jid'])
                ->orderBy('id')->get()->map->resumen();
            $extra['asignacion'] = ChatAsignacion::with('asignado:id,name,apellido_paterno')
                ->where('instancia', $instancia)->where('jid', $data['jid'])->first()?->resumen();
        }

        return response()->json([
            'mensajes' => MensajesIa::marcar($instancia, $mensajes),
            'pagina' => $pagina,
            'paginas' => $res['pages'],
        ] + $extra);
    }

    public function novedades(Request $request, string $instancia)
    {
        $this->acceso($instancia);
        $resultado = ChatEventos::desde($instancia, (int) $request->query('desde', 0));

        // Sin "ver todos los chats", solo eventos de los chats derivados a esta persona
        // (y los cambios de derivación que la involucran, para que el chat aparezca o desaparezca).
        if (! $this->veTodo()) {
            $yo = Auth::id();
            $mios = ChatAsignacion::where('instancia', $instancia)->where('id_asignado', $yo)->pluck('jid')->flip();
            $resultado['eventos'] = array_values(array_filter($resultado['eventos'], function ($e) use ($mios, $yo) {
                if ($e['tipo'] === 'asignacion') {
                    return ($e['asignacion']['idAsignado'] ?? null) === $yo || ($e['anterior'] ?? null) === $yo;
                }
                $jid = $e['jid'] ?? ($e['mensaje']['jid'] ?? null);

                return $jid && isset($mios[$jid]);
            }));
        }

        return response()->json($resultado);
    }

    public function leer(Request $request, string $instancia)
    {
        $data = $request->validate([
            'jid' => 'required|string|max:120',
            'ids' => 'required|array|max:50',
            'ids.*' => 'string|max:100',
        ]);
        $this->accesoChat($instancia, $data['jid']);
        ChatLectura::leido($instancia, $data['jid']);

        try {
            $this->api->markAsRead($instancia, array_map(
                fn ($id) => ['remoteJid' => $data['jid'], 'fromMe' => false, 'id' => $id],
                $data['ids']
            ));
        } catch (\Throwable $e) {
            // Marcar como leído no es crítico.
        }

        return response()->json(['ok' => true]);
    }

    // ───────────────────────── Envío ─────────────────────────

    public function enviar(Request $request, string $instancia)
    {
        $this->permiso('chats.responder');
        $this->accesoChat($instancia, (string) $request->input('jid'));

        $data = $request->validate([
            'jid' => 'required|string|max:120',
            'tipo' => ['required', Rule::in(['texto', 'archivo', 'audio', 'sticker', 'ubicacion', 'contacto', 'encuesta'])],
            'texto' => 'nullable|string|max:4096',
            'archivo' => 'nullable|file|max:'.self::MAX_KB,
            'citado' => 'nullable|string|max:100',
            // sticker: uno de la biblioteca (propio:<archivo>) o de un mensaje (mensaje:<id>)
            'sticker' => 'nullable|string|max:150',
            'lat' => 'nullable|numeric|between:-90,90',
            'lng' => 'nullable|numeric|between:-180,180',
            'lugar' => 'nullable|string|max:200',
            'direccion' => 'nullable|string|max:300',
            'contactoNombre' => 'nullable|string|max:120',
            'contactoNumero' => 'nullable|string|max:30',
            'opciones' => 'nullable|array|min:2|max:12',
            'opciones.*' => 'string|max:100',
        ]);

        $jid = $data['jid'];

        try {
            [$endpoint, $payload] = match ($data['tipo']) {
                'texto' => ['sendText', ['text' => $this->requerido($data['texto'] ?? null, 'Escribe un mensaje.')]],
                'archivo' => ['sendMedia', $this->payloadArchivo($request, $data)],
                'audio' => ['sendWhatsAppAudio', ['audio' => $this->base64Subido($request)]],
                'sticker' => ['sendSticker', ['sticker' => $this->base64Sticker($instancia, $data['sticker'] ?? null, $request)]],
                'ubicacion' => ['sendLocation', [
                    'latitude' => (float) $this->requerido($data['lat'] ?? null, 'Falta la latitud.'),
                    'longitude' => (float) $this->requerido($data['lng'] ?? null, 'Falta la longitud.'),
                    'name' => $data['lugar'] ?? 'Ubicación',
                    'address' => $data['direccion'] ?? '',
                ]],
                'contacto' => ['sendContact', ['contact' => [[
                    'fullName' => $this->requerido($data['contactoNombre'] ?? null, 'Falta el nombre del contacto.'),
                    'wuid' => preg_replace('/\D/', '', (string) ($data['contactoNumero'] ?? '')),
                    'phoneNumber' => '+'.preg_replace('/\D/', '', $this->requerido($data['contactoNumero'] ?? null, 'Falta el número del contacto.')),
                ]]]],
                'encuesta' => ['sendPoll', [
                    'name' => $this->requerido($data['texto'] ?? null, 'Escribe la pregunta.'),
                    'selectableCount' => 1,
                    'values' => array_values(array_filter($data['opciones'] ?? [], fn ($o) => trim($o) !== '')),
                ]],
            };
        } catch (\InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        $payload['number'] = $jid;
        if (! empty($data['citado'])) {
            $payload['quoted'] = ['key' => ['id' => $data['citado']]];
        }

        try {
            $respuesta = $this->api->send($instancia, $endpoint, $payload);
        } catch (\Throwable $e) {
            return response()->json(['message' => 'No se pudo enviar: '.$e->getMessage()], 502);
        }

        return response()->json(['mensaje' => ChatMensaje::desde($respuesta)]);
    }

    public function reaccionar(Request $request, string $instancia)
    {
        $this->permiso('chats.responder');
        $data = $request->validate([
            'jid' => 'required|string|max:120',
            'id' => 'required|string|max:100',
            'deMi' => 'required|boolean',
            'emoji' => 'present|nullable|string|max:16', // vacío = quitar la reacción
        ]);
        $this->accesoChat($instancia, $data['jid']);

        try {
            $this->api->send($instancia, 'sendReaction', [
                'key' => ['remoteJid' => $data['jid'], 'fromMe' => (bool) $data['deMi'], 'id' => $data['id']],
                'reaction' => $data['emoji'] ?? '',
            ]);
        } catch (\Throwable $e) {
            return response()->json(['message' => 'No se pudo reaccionar: '.$e->getMessage()], 502);
        }

        return response()->json(['ok' => true]);
    }

    // ───────────────────────── Archivos ─────────────────────────

    /**
     * Archivo de un mensaje (imagen, video, audio, documento, sticker). Se descarga de la API una vez y se guarda en disco.
     */
    public function media(Request $request, string $instancia, string $id)
    {
        $this->acceso($instancia);
        abort_unless(preg_match('/^[A-Za-z0-9_\-]{6,100}$/', $id), 404);

        $media = $this->mediaEnDisco($instancia, $id);
        abort_unless($media, 404);

        $headers = ['Content-Type' => $media['mime'], 'Cache-Control' => 'private, max-age=604800'];

        return $request->boolean('descargar')
            ? response()->download($media['ruta'], $media['nombre'] ?: "{$id}", $headers)
            : response()->file($media['ruta'], $headers);
    }

    // ───────────────────────── Stickers ─────────────────────────

    /**
     * Biblioteca de stickers: los que el usuario guardó (propios) y los últimos que pasaron por sus chats (recientes).
     */
    public function stickers(string $instancia)
    {
        $this->acceso($instancia);

        $propios = collect(Storage::files($this->carpetaStickers()))
            ->sortByDesc(fn ($f) => Storage::lastModified($f))
            ->map(fn ($f) => ['id' => 'propio:'.basename($f), 'url' => route('chat.stickers.archivo', basename($f))])
            ->values();

        $recientes = Cache::remember("chat:stickers:{$instancia}", 120, function () use ($instancia) {
            try {
                $res = $this->api->messages($instancia, ['messageType' => 'stickerMessage'], 1, 60);
            } catch (\Throwable $e) {
                return [];
            }

            return collect($res['records'])->pluck('key.id')->filter()->unique()->values()->all();
        });

        return response()->json([
            'propios' => $propios,
            'recientes' => collect($recientes)->map(fn ($id) => [
                'id' => "mensaje:{$id}",
                'url' => route('chat.media', [$instancia, $id]),
            ])->values(),
        ]);
    }

    // Guarda un sticker en la biblioteca: un archivo subido o el sticker de un mensaje.
    public function stickerGuardar(Request $request, string $instancia)
    {
        $this->acceso($instancia);
        $request->validate([
            'archivo' => 'nullable|file|mimes:webp,png,jpg,jpeg,gif|max:2048',
            'mensaje' => 'nullable|string|max:100',
        ]);

        $nombre = Str::uuid()->toString();

        if ($request->hasFile('archivo')) {
            $ext = strtolower($request->file('archivo')->getClientOriginalExtension() ?: 'webp');
            Storage::putFileAs($this->carpetaStickers(), $request->file('archivo'), "{$nombre}.{$ext}");
        } elseif ($request->filled('mensaje')) {
            $media = $this->mediaEnDisco($instancia, $request->input('mensaje'));
            if (! $media) {
                return response()->json(['message' => 'No se encontró el sticker.'], 404);
            }
            Storage::put($this->carpetaStickers()."/{$nombre}.webp", file_get_contents($media['ruta']));
        } else {
            return response()->json(['message' => 'Sube un archivo o elige un sticker.'], 422);
        }

        return response()->json(['ok' => true]);
    }

    public function stickerEliminar(string $archivo)
    {
        abort_unless(preg_match('/^[a-f0-9\-]{36}\.(webp|png|jpe?g|gif)$/', $archivo), 404);
        Storage::delete($this->carpetaStickers()."/{$archivo}");

        return response()->json(['ok' => true]);
    }

    public function stickerArchivo(string $archivo)
    {
        abort_unless(preg_match('/^[a-f0-9\-]{36}\.(webp|png|jpe?g|gif)$/', $archivo), 404);
        $ruta = $this->carpetaStickers()."/{$archivo}";
        abort_unless(Storage::exists($ruta), 404);

        return response()->file(Storage::path($ruta), ['Cache-Control' => 'private, max-age=604800']);
    }

    // ───────────────────────── Estados ─────────────────────────

    /**
     * Estados (historias) de los contactos de las últimas 24 h, agrupados por contacto.
     * La API solo los guarda si la instancia tiene activado `readStatus`.
     */
    public function estados(string $instancia)
    {
        $this->permiso('estados.ver');
        $this->acceso($instancia);

        $res = $this->api->messages($instancia, ['key' => ['remoteJid' => 'status@broadcast']], 1, 200);
        $desde = now()->subDay()->timestamp;
        $contactos = $this->mapaContactos($instancia);

        $grupos = collect($res['records'])
            ->filter(fn ($r) => (int) ($r['messageTimestamp'] ?? 0) >= $desde)
            ->map(fn ($r) => ChatMensaje::desde($r))
            ->filter(fn ($m) => $m && in_array($m['tipo'], ['texto', 'imagen', 'video', 'audio'], true))
            ->groupBy(fn ($m) => $m['deMi'] ? 'yo' : ($m['participante'] ?? 'desconocido'))
            ->map(function ($items, $jid) use ($contactos) {
                $items = $items->sortBy('hora')->values();

                return [
                    'jid' => $jid,
                    'nombre' => $jid === 'yo' ? 'Mi estado' : ($contactos[$jid]['nombre'] ?? $items->last()['autor'] ?? $this->numeroDe($jid)),
                    'foto' => $contactos[$jid]['foto'] ?? null,
                    'hora' => $items->last()['hora'],
                    'items' => $items,
                ];
            })
            ->sortByDesc('hora')
            ->values();

        return response()->json(['estados' => $grupos]);
    }

    // Activa o desactiva que la instancia reciba (y guarde) los estados de los contactos.
    public function leerEstados(Request $request, string $instancia)
    {
        // Cambia un ajuste del número: solo el administrador.
        abort_unless(Auth::user()->esAdmin(), 403, 'Solo el administrador puede cambiar este ajuste.');
        $this->acceso($instancia);
        $activo = (bool) $request->validate(['activo' => 'required|boolean'])['activo'];

        try {
            $this->api->updateSettings($instancia, ['readStatus' => $activo]);
        } catch (\Throwable $e) {
            return response()->json(['message' => 'No se pudo cambiar el ajuste: '.$e->getMessage()], 502);
        }

        return response()->json(['leerEstados' => $activo]);
    }

    // ───────────────────────── Equipo: derivar, resolver, notas ─────────────────────────

    public function derivar(Request $request, string $instancia)
    {
        $user = Auth::user();
        abort_unless($user->tienePermiso('chats.derivar'), 403, 'No tienes permiso para derivar chats.');

        $data = $request->validate([
            'jid' => 'required|string|max:120',
            'id_usuario' => 'nullable|integer', // null = quitar la derivación
            'nota' => 'nullable|string|max:500',
        ]);
        $dispositivo = $this->accesoChat($instancia, $data['jid']);

        $destino = null;
        if (! empty($data['id_usuario'])) {
            $destino = collect($this->equipo($dispositivo))->firstWhere('id', (int) $data['id_usuario']);
            abort_unless($destino, 422, 'Esa persona no tiene acceso a este número.');
            $destino = User::find($destino['id']);
        }

        $asignacion = ChatEquipo::derivar($dispositivo->id_usuario, $instancia, $data['jid'], $destino, $user, $data['nota'] ?? null);

        return response()->json(['asignacion' => $asignacion->load('asignado')->resumen()]);
    }

    public function resolver(Request $request, string $instancia)
    {
        $user = Auth::user();
        abort_unless($user->tienePermiso('chats.resolver'), 403, 'No tienes permiso para resolver chats.');

        $jid = $request->validate(['jid' => 'required|string|max:120'])['jid'];
        $dispositivo = $this->accesoChat($instancia, $jid);

        $asignacion = ChatEquipo::resolver($dispositivo->id_usuario, $instancia, $jid, $user);

        return response()->json(['asignacion' => $asignacion->load('asignado')->resumen()]);
    }

    public function nota(Request $request, string $instancia)
    {
        $data = $request->validate([
            'jid' => 'required|string|max:120',
            'texto' => 'required|string|max:2000',
        ]);
        $this->accesoChat($instancia, $data['jid']);

        return response()->json(['nota' => ChatEquipo::nota($instancia, $data['jid'], Auth::user(), $data['texto'])->resumen()]);
    }

    // ───────────────────────── Reuniones (Google Meet) ─────────────────────────

    /** Crea una reunión de Google Meet en el calendario conectado en Integraciones. No la envía: eso es enviarReunion. */
    /** Cambia el nombre del contacto del chat (solo en nuestra base; en WhatsApp sigue igual). */
    public function renombrarContacto(Request $request, string $instancia)
    {
        $this->permiso('chats.responder');
        $data = $request->validate(['jid' => 'required|string|max:120', 'nombre' => 'required|string|max:120']);
        abort_if(str_ends_with($data['jid'], '@g.us'), 422, 'Los grupos no se renombran aquí.');
        $dispositivo = $this->accesoChat($instancia, $data['jid']);

        $contacto = Contactos::deChat($dispositivo, $data['jid']);
        abort_unless($contacto, 422, 'Este chat no es de un contacto.');
        Contactos::renombrar($contacto, $data['nombre']);

        return response()->json(['nombre' => $contacto->nombre]);
    }

    public function reunion(Request $request, string $instancia, Reuniones $reuniones)
    {
        $this->permiso('chats.responder');

        $data = $request->validate([
            'jid' => 'required|string|max:120',
            'titulo' => 'required|string|max:200',
            'fecha' => 'required|date_format:Y-m-d',
            'hora' => 'required|date_format:H:i',
            'duracion' => 'required|integer|min:15|max:480',
            'invitado' => 'nullable|email|max:150',
            'descripcion' => 'nullable|string|max:1000',
        ]);
        $dispositivo = $this->accesoChat($instancia, $data['jid']);

        if (! Integracion::google($dispositivo->id_usuario)) {
            return response()->json(['message' => 'La cuenta no tiene Google conectado. El administrador puede conectarlo en Integraciones.'], 422);
        }
        try {
            $inicio = Reuniones::inicio($data['fecha'], $data['hora']);
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        try {
            $reunion = $reuniones->crear($dispositivo->id_usuario, Auth::user(), $data['titulo'], $inicio, (int) $data['duracion'],
                $instancia, $data['jid'], null, $data['invitado'] ?? null, $data['descripcion'] ?? null);
        } catch (\Throwable $e) {
            report($e);

            return response()->json(['message' => 'No se pudo crear la reunión: '.$e->getMessage()], 502);
        }

        return response()->json(['reunion' => $reunion->resumen(), 'nota' => $reunion->notaChat?->resumen()]);
    }

    /** Envía al contacto el mensaje con el enlace de la reunión. */
    public function enviarReunion(Request $request, string $instancia, Reunion $reunion, Reuniones $reuniones)
    {
        $this->permiso('chats.responder');
        abort_unless($reunion->instancia === $instancia && $reunion->jid, 404);
        $this->accesoChat($instancia, $reunion->jid);

        $texto = $request->validate(['texto' => 'required|string|max:4096'])['texto'];

        try {
            $mensaje = $reuniones->enviar($reunion, $texto);
        } catch (\Throwable $e) {
            return response()->json(['message' => 'No se pudo enviar: '.$e->getMessage()], 502);
        }

        return response()->json(['mensaje' => $mensaje, 'reunion' => $reunion->load('usuario')->resumen()]);
    }

    // ───────────────────────── Ayudantes ─────────────────────────

    // Dispositivo de la cuenta al que el usuario tiene acceso (404 si no).
    private function acceso(string $instancia): Dispositivos
    {
        return Auth::user()->dispositivosPermitidos()->where('instancia', $instancia)->firstOrFail();
    }

    // Además del dispositivo, el chat: sin "ver todos los chats", tiene que estar derivado a esta persona.
    private function accesoChat(string $instancia, string $jid): Dispositivos
    {
        $dispositivo = $this->acceso($instancia);

        if (! $this->veTodo()) {
            $mio = ChatAsignacion::where('instancia', $instancia)->where('jid', $jid)->where('id_asignado', Auth::id())->exists();
            abort_unless($mio, 403, 'Este chat no está derivado a ti.');
        }

        return $dispositivo;
    }

    private function veTodo(): bool
    {
        return Auth::user()->tienePermiso('chats.todos');
    }

    private function permiso(string $permiso): void
    {
        abort_unless(Auth::user()->tienePermiso($permiso), 403, 'No tienes permiso para hacer esto.');
    }

    /**
     * Personas a las que se puede derivar un chat de este número: el admin y los colaboradores activos con acceso al número.
     *
     * @return array<int, array{id: int, nombre: string, area: ?string, admin: bool}>
     */
    private function equipo(?Dispositivos $dispositivo): array
    {
        if (! $dispositivo) {
            return [];
        }

        return User::deCuenta($dispositivo->id_usuario)
            ->where(fn ($q) => $q->whereNull('estado')->orWhere('estado', 'A'))
            ->where(fn ($q) => $q->whereNull('id_cuenta')
                ->orWhereHas('dispositivosAsignados', fn ($d) => $d->where('dispositivos.id', $dispositivo->id)))
            ->with('rol:id,nombre')
            ->orderBy('name')
            ->get()
            ->map(fn (User $u) => [
                'id' => $u->id,
                'nombre' => $u->nombreCompleto(),
                'area' => $u->esAdmin() ? 'Administrador' : $u->rol?->nombre,
                'admin' => $u->esAdmin(),
                'pendiente' => $u->invitacionPendiente(),
            ])
            ->values()
            ->all();
    }

    /** @return array<string, array{nombre: ?string, foto: ?string, numero: ?string}> */
    private function mapaContactos(string $instancia): array
    {
        return $this->recordar("chat:contactos:{$instancia}", 300, fn () => collect($this->api->contacts($instancia))
            ->filter(fn ($c) => ! empty($c['remoteJid']))
            ->mapWithKeys(fn ($c) => [$c['remoteJid'] => [
                'nombre' => $c['pushName'] ?? null,
                'foto' => $c['profilePicUrl'] ?? null,
                'numero' => $this->numeroDe($c['remoteJid']),
            ]])->all());
    }

    /**
     * Nombre (pushName) de cada chat sacado de sus mensajes entrantes. La mayoría de chats son @lid y
     * findChats no trae su nombre: con una sola consulta de los mensajes recibidos se resuelven casi todos.
     * Se acumula en el respaldo, así los chats cuyos mensajes ya quedaron fuera de los últimos 5000 conservan su nombre.
     *
     * @return array<string, string>
     */
    private function mapaNombres(string $instancia): array
    {
        return $this->recordar("chat:nombres:{$instancia}", 300, function () use ($instancia) {
            $mapa = [];
            foreach ($this->api->messages($instancia, ['key' => ['fromMe' => false]], 1, 5000)['records'] as $m) {
                $jid = $m['key']['remoteJid'] ?? null;
                // En grupos el pushName es de quien escribió, no del grupo.
                if ($jid && ! isset($mapa[$jid]) && ! empty($m['pushName']) && ! str_ends_with($jid, '@g.us') && $jid !== 'status@broadcast') {
                    $mapa[$jid] = $m['pushName'];
                }
            }

            return $mapa;
        }, acumular: true);
    }

    /**
     * Caché de datos de la API con respaldo. Un fallo de la API no se guarda como lista vacía (antes quedaba así
     * 5 minutos y los chats salían "Sin nombre"): se usa la última respuesta buena, que se guarda aparte (1 día; 30 si
     * se acumula). Lo que sí se anota es que falló, por 2 minutos, para no esperar a la API en cada carga.
     * Con $acumular, cada respuesta buena se suma a lo que ya había (lo nuevo manda).
     */
    private function recordar(string $clave, int $segundos, callable $calcular, bool $acumular = false): array
    {
        $valor = Cache::get($clave);
        if (is_array($valor)) {
            return $valor;
        }

        $respaldo = Cache::get("{$clave}:respaldo", []);
        if (Cache::has("{$clave}:fallo")) {
            return $respaldo;
        }
        try {
            $valor = $calcular();
        } catch (\Throwable $e) {
            Log::info("Chat: la API no respondió ({$clave}), se usa la última copia buena: ".$e->getMessage());
            Cache::put("{$clave}:fallo", true, 120);

            return $respaldo;
        }

        if ($acumular) {
            $valor += $respaldo;
        }
        Cache::put($clave, $valor, $segundos);
        Cache::put("{$clave}:respaldo", $valor, now()->addDays($acumular ? 30 : 1));

        return $valor;
    }

    // Número visible de un jid de teléfono (los @lid no son números).
    private function numeroDe(string $jid): ?string
    {
        return str_ends_with($jid, '@s.whatsapp.net') ? explode('@', $jid)[0] : null;
    }

    /** @return array{ruta: string, mime: string, nombre: ?string}|null */
    private function mediaEnDisco(string $instancia, string $id): ?array
    {
        if (! preg_match('/^[A-Za-z0-9_\-]{6,100}$/', $id)) {
            return null;
        }

        $dir = "chat-media/{$instancia}";
        $archivo = "{$dir}/{$id}";
        $meta = "{$dir}/{$id}.json";

        if (! Storage::exists($archivo)) {
            try {
                $media = $this->api->media($instancia, $id);
            } catch (\Throwable $e) {
                $media = null;
            }
            if (! $media) {
                return null;
            }
            Storage::put($archivo, base64_decode($media['base64']));
            Storage::put($meta, json_encode(['mime' => $media['mimetype'], 'nombre' => $media['fileName']]));
        }

        $info = json_decode((string) Storage::get($meta), true) ?: [];

        return [
            'ruta' => Storage::path($archivo),
            'mime' => explode(';', $info['mime'] ?? 'application/octet-stream')[0],
            'nombre' => $info['nombre'] ?? null,
        ];
    }

    private function carpetaStickers(): string
    {
        return 'stickers/'.Auth::id();
    }

    private function payloadArchivo(Request $request, array $data): array
    {
        $archivo = $request->file('archivo') ?? throw new \InvalidArgumentException('Elige un archivo.');
        $mime = $archivo->getMimeType() ?: 'application/octet-stream';

        $mediatype = match (true) {
            str_starts_with($mime, 'image/') && $mime !== 'image/gif' => 'image',
            str_starts_with($mime, 'video/') => 'video',
            str_starts_with($mime, 'audio/') => 'audio',
            default => 'document',
        };

        return [
            'mediatype' => $mediatype,
            'mimetype' => $mime,
            'caption' => $data['texto'] ?? '',
            'fileName' => $archivo->getClientOriginalName(),
            'media' => base64_encode(file_get_contents($archivo->getRealPath())),
        ];
    }

    private function base64Subido(Request $request): string
    {
        $archivo = $request->file('archivo') ?? throw new \InvalidArgumentException('Falta el audio.');

        return base64_encode(file_get_contents($archivo->getRealPath()));
    }

    private function base64Sticker(string $instancia, ?string $sticker, Request $request): string
    {
        if ($request->hasFile('archivo')) {
            return $this->base64Subido($request);
        }

        [$origen, $valor] = array_pad(explode(':', (string) $sticker, 2), 2, null);

        if ($origen === 'propio' && preg_match('/^[a-f0-9\-]{36}\.(webp|png|jpe?g|gif)$/', (string) $valor)) {
            $ruta = $this->carpetaStickers()."/{$valor}";
            if (Storage::exists($ruta)) {
                return base64_encode(Storage::get($ruta));
            }
        }

        if ($origen === 'mensaje' && ($media = $this->mediaEnDisco($instancia, (string) $valor))) {
            return base64_encode(file_get_contents($media['ruta']));
        }

        throw new \InvalidArgumentException('No se encontró el sticker.');
    }

    private function requerido($valor, string $mensaje)
    {
        if ($valor === null || (is_string($valor) && trim($valor) === '')) {
            throw new \InvalidArgumentException($mensaje);
        }

        return $valor;
    }
}
