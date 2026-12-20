<?php

namespace App\Http\Controllers;

use App\Models\Dispositivos;
use App\Models\Estado;
use App\Services\EvolutionApi;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class EstadoController extends Controller
{
    // Tamaño máximo de archivo en KB (16 MB, el límite de WhatsApp para video).
    private const MAX_KB = 16384;

    private const MIMES = [
        'image' => 'jpg,jpeg,png,webp',
        'video' => 'mp4,3gp,mov',
        'audio' => 'ogg,opus',
    ];

    public function index(Request $request, EvolutionApi $api)
    {
        $userId = Auth::id();
        $dispositivos = Dispositivos::whatsapp()->where('id_usuario', $userId)->orderBy('created_at')->get();

        $apiOnline = true;
        try {
            $remote = $api->instances();
        } catch (\Throwable $e) {
            $apiOnline = false;
            $remote = collect();
        }

        $devices = $dispositivos
            ->filter(fn ($d) => $remote->has($d->instancia))
            ->map(function ($d) use ($remote) {
                $r = $remote->get($d->instancia);

                return [
                    'instancia' => $d->instancia,
                    'nombre' => $r['profileName'] ?? null,
                    'numero' => isset($r['ownerJid']) ? explode('@', $r['ownerJid'])[0] : null,
                    'foto' => $r['profilePicUrl'] ?? null,
                    'estado' => $r['connectionStatus'] ?? 'close',
                    'contactos' => $r['_count']['Contact'] ?? null,
                ];
            })->values();

        $historial = Estado::where('id_usuario', $userId)
            ->latest()
            ->limit(30)
            ->get()
            ->map(fn (Estado $e) => [
                'id' => $e->id,
                'instancia' => $e->instancia,
                'tipo' => $e->tipo,
                'texto' => $e->texto,
                'color_fondo' => $e->color_fondo,
                'fuente' => $e->fuente,
                'media' => $e->media_path ? route('estados.media', $e) : $e->media_url,
                'archivo_propio' => (bool) $e->media_path,
                'media_url' => $e->media_url,
                'todos_contactos' => $e->todos_contactos,
                'destinatarios' => $e->destinatarios ?? [],
                'resultado' => $e->resultado,
                'total' => $e->total,
                'enviados' => $e->enviados,
                'fallidos' => $e->fallidos,
                'numeros_fallidos' => $e->numeros_fallidos ?? [],
                'motivos' => $e->motivos ?? [],
                'error' => $e->error,
                'activo' => $e->activo,
                'creado' => $e->created_at->toIso8601String(),
            ]);

        return Inertia::render('Estados', [
            'devices' => $devices,
            'historial' => $historial,
            'apiOnline' => $apiOnline,
            'instanciaInicial' => $request->query('instancia'),
            'maxMb' => self::MAX_KB / 1024,
        ]);
    }

    public function store(Request $request, EvolutionApi $api)
    {
        $tipo = $request->input('tipo');
        $esMedia = in_array($tipo, ['image', 'video', 'audio'], true);

        $data = $request->validate([
            'instancia' => ['required', 'string', Rule::exists('dispositivos', 'instancia')->where('id_usuario', Auth::id())],
            'tipo' => ['required', Rule::in(['text', 'image', 'video', 'audio'])],
            // Texto
            'texto' => [$tipo === 'text' ? 'required' : 'nullable', 'string', 'max:700'],
            'color_fondo' => [Rule::requiredIf($tipo === 'text'), 'nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'fuente' => [Rule::requiredIf($tipo === 'text'), 'nullable', 'integer', 'between:0,5'],
            // Media: archivo o URL
            'origen' => [Rule::requiredIf($esMedia), 'nullable', Rule::in(['archivo', 'url', 'previo'])],
            // Reutilizar el archivo de un estado anterior propio, del mismo tipo
            'previo_id' => [
                Rule::requiredIf($esMedia && $request->input('origen') === 'previo'), 'nullable', 'integer',
                Rule::exists('estados', 'id')->where('id_usuario', Auth::id())->where('tipo', $tipo)->whereNotNull('media_path'),
            ],
            'archivo' => [
                Rule::requiredIf($esMedia && $request->input('origen') === 'archivo'),
                'nullable', 'file', 'max:'.self::MAX_KB,
                ...($esMedia ? ['mimes:'.self::MIMES[$tipo]] : []),
            ],
            'media_url' => [Rule::requiredIf($esMedia && $request->input('origen') === 'url'), 'nullable', 'url', 'max:2048'],
            // Audiencia
            'todos_contactos' => ['required', 'boolean'],
            'destinatarios' => ['exclude_if:todos_contactos,true', 'required', 'array', 'min:1', 'max:500'],
            'destinatarios.*' => ['regex:/^\d{8,15}$/'],
        ], [
            'archivo.mimes' => 'Formato no permitido. Usa: '.($esMedia ? self::MIMES[$tipo] : '').'.',
            'archivo.max' => 'El archivo supera los '.(self::MAX_KB / 1024).' MB.',
            'destinatarios.*.regex' => 'Cada número debe tener solo dígitos, con código de país (8 a 15 dígitos).',
            'destinatarios.required' => 'Agrega al menos un número o elige "Todos mis contactos".',
            'instancia.exists' => 'Ese dispositivo no es tuyo o no existe.',
        ], [
            'texto' => $tipo === 'text' ? 'texto' : 'pie de foto',
            'color_fondo' => 'color de fondo',
            'media_url' => 'URL',
        ]);

        $todos = (bool) $data['todos_contactos'];

        $estado = new Estado([
            'id_usuario' => Auth::id(),
            'instancia' => $data['instancia'],
            'tipo' => $tipo,
            'texto' => $data['texto'] ?? null,
            'color_fondo' => $tipo === 'text' ? strtoupper($data['color_fondo']) : null,
            'fuente' => $tipo === 'text' ? (int) $data['fuente'] : null,
            'todos_contactos' => $todos,
            'destinatarios' => $todos ? null : array_values(array_unique($data['destinatarios'])),
        ]);

        // Contenido que se envía a la API.
        if ($tipo === 'text') {
            $content = $data['texto'];
        } elseif (($data['origen'] ?? null) === 'archivo') {
            $file = $request->file('archivo');
            $estado->media_path = $file->store("estados/{$estado->id_usuario}", 'local');
            $estado->media_mime = $file->getMimeType();
            $content = base64_encode(file_get_contents($file->getRealPath()));
        } elseif (($data['origen'] ?? null) === 'previo') {
            $previo = Estado::findOrFail($data['previo_id']);
            abort_unless(Storage::disk('local')->exists($previo->media_path), 422, 'El archivo original ya no existe.');
            $estado->media_path = $previo->media_path;
            $estado->media_mime = $previo->media_mime;
            $content = base64_encode(Storage::disk('local')->get($previo->media_path));
        } else {
            $estado->media_url = $data['media_url'];
            $content = $data['media_url'];
        }

        $payload = array_filter([
            'type' => $tipo,
            'content' => $content,
            'caption' => in_array($tipo, ['image', 'video'], true) ? ($data['texto'] ?? null) : null,
            'backgroundColor' => $estado->color_fondo,
            'font' => $estado->fuente,
        ], fn ($v) => $v !== null && $v !== '');

        // Todos los contactos o una lista de números (solo dígitos, sin @s.whatsapp.net).
        if ($todos) {
            $payload['allContacts'] = true;
        } else {
            $payload['statusJidList'] = $estado->destinatarios;
        }

        // Con muchos contactos la API puede tardar varios minutos.
        set_time_limit(330);

        $r = $api->sendStatus($estado->instancia, $payload);

        $estado->fill([
            'resultado' => $r['resultado'],
            'total' => $r['total'],
            'enviados' => $r['enviados'],
            'fallidos' => $r['fallidos'],
            'numeros_fallidos' => $r['numerosFallidos'] ?: null,
            'motivos' => $r['motivos'] ?: null,
            'mensaje_id' => $r['id'],
            'error' => $r['resultado'] === 'enviado' ? null : ($r['mensaje'] ?? 'Error desconocido'),
        ]);
        $estado->save();

        if ($r['resultado'] !== 'enviado') {
            Log::warning('Estado no publicado por completo', ['instancia' => $estado->instancia] + $r);
        }

        // Resumen para la pantalla: éxito, envío parcial o error.
        $envio = [
            'resultado' => $r['resultado'],
            'mensaje' => $r['mensaje'],
            'total' => $r['total'],
            'enviados' => $r['enviados'],
            'fallidos' => $r['fallidos'],
            'numerosFallidos' => $r['numerosFallidos'],
            'motivos' => $r['motivos'],
        ];

        return $r['resultado'] === 'error'
            ? redirect()->back()->with('envio', $envio)
            : redirect()->route('estados')->with('envio', $envio);
    }

    /** Sirve el archivo de un estado propio (no se expone el disco públicamente). */
    public function media(Estado $estado)
    {
        abort_unless((int) $estado->id_usuario === (int) Auth::id() && $estado->media_path, 404);
        abort_unless(Storage::disk('local')->exists($estado->media_path), 404);

        return Storage::disk('local')->response($estado->media_path);
    }
}
