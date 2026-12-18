<?php

namespace App\Http\Controllers;

use App\Models\Caso;
use App\Models\ChatAsignacion;
use App\Models\Contacto;
use App\Models\Embudo;
use App\Models\Reunion;
use App\Models\User;
use App\Services\WhatsappSistema;
use App\Support\Contactos;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;

/**
 * Módulo Contactos: las personas que escribieron a los números de la cuenta (tabla `contactos`, la llena el webhook
 * y el CRM). Lista con búsqueda y filtros, ficha con sus casos y reuniones, y edición de nombre, teléfono y correo.
 * El admin y quien ve todos los casos ven todos; los demás, solo los de sus casos o sus chats derivados.
 */
class ContactoController extends Controller
{
    public const POR_PAGINA = 50;

    public function index(Request $request)
    {
        $user = $this->permitir();
        $filtros = $request->validate([
            'q' => 'nullable|string|max:100',
            'filtro' => 'nullable|in:abierto,sin_casos,sin_nombre',
            'orden' => 'nullable|in:reciente,nombre',
        ]);
        $q = trim((string) ($filtros['q'] ?? ''));

        $query = $this->visibles($user)
            ->withCount('casos')
            ->with(['casos' => fn ($c) => $c->where('estado', 'abierto')->latest('id')
                ->with(['etapa:id,nombre,color', 'embudo:id,nombre,prefijo'])]);

        if ($q !== '') {
            $digitos = preg_replace('/\D/', '', $q);
            $query->where(function (Builder $w) use ($q, $digitos) {
                $w->where('nombre', 'ilike', "%{$q}%")->orWhere('correo', 'ilike', "%{$q}%");
                if (strlen($digitos) >= 3) {
                    $w->orWhere('telefono', 'like', "%{$digitos}%");
                }
            });
        }

        match ($filtros['filtro'] ?? null) {
            'abierto' => $query->whereHas('casos', fn ($c) => $c->where('estado', 'abierto')),
            'sin_casos' => $query->doesntHave('casos'),
            'sin_nombre' => $query->where(fn ($w) => $w->whereNull('nombre')->orWhere('nombre', '')),
            default => null,
        };

        if (($filtros['orden'] ?? 'reciente') === 'nombre') {
            $query->orderByRaw('nombre IS NULL, lower(nombre)')->orderBy('id');
        } else {
            $query->orderByRaw('ultimo_mensaje_en IS NULL, ultimo_mensaje_en DESC')->orderByDesc('id');
        }

        $pagina = $query->paginate(self::POR_PAGINA)->withQueryString();

        return Inertia::render('Contactos', [
            'contactos' => [
                'datos' => collect($pagina->items())->map(fn (Contacto $c) => $this->fila($c))->all(),
                'pagina' => $pagina->currentPage(),
                'ultima' => $pagina->lastPage(),
                'total' => $pagina->total(),
                'desde' => $pagina->firstItem(),
                'hasta' => $pagina->lastItem(),
            ],
            'filtros' => ['q' => $q, 'filtro' => $filtros['filtro'] ?? null, 'orden' => $filtros['orden'] ?? 'reciente'],
            'totalCuenta' => $this->visibles($user)->count(),
            'dispositivos' => $user->dispositivosPermitidos()->orderBy('id')->get(['instancia', 'numero', 'nombre_perfil'])
                ->map(fn ($d) => ['instancia' => $d->instancia, 'nombre' => $d->nombre_perfil ?: ($d->numero ? '+'.$d->numero : 'Número sin nombre')])->all(),
            'embudos' => $user->tienePermiso('crm.gestionar')
                ? Embudo::where('id_cuenta', $user->cuentaId())->where('activo', true)->orderBy('orden')->orderBy('id')->get(['id', 'nombre'])->all()
                : [],
            'puedeEditar' => $this->puedeEditar($user),
        ]);
    }

    /** Ficha: datos, casos (los que el usuario puede ver) y reuniones de Google Meet. */
    public function show(Contacto $contacto)
    {
        $user = $this->permitir();
        $this->visible($user, $contacto);

        $casos = Caso::visiblesPara($user)->where('id_contacto', $contacto->id)
            ->with(['etapa:id,nombre,color', 'embudo:id,nombre,prefijo', 'asignado:id,name,apellido_paterno'])
            ->latest('id')->get();

        $reuniones = Reunion::with('usuario')
            ->where('id_cuenta', $user->cuentaId())
            ->where(fn ($w) => $w->whereIn('id_caso', $contacto->casos()->pluck('id'))->orWhere('jid', $contacto->jid))
            ->latest('inicio')->limit(20)->get();

        return response()->json([
            'contacto' => $this->fila($contacto) + [
                'creado' => $contacto->created_at?->toIso8601String(),
                'nombreEditado' => $contacto->nombre_editado_en !== null,
                // Números por los que se le atendió (de sus casos), para abrir el chat por el correcto.
                'instancias' => $contacto->casos()->whereNotNull('instancia')->latest('id')->pluck('instancia')->unique()->values()->all(),
            ],
            'casos' => $casos->map(fn (Caso $c) => [
                'id' => $c->id,
                'codigo' => $c->codigo(),
                'titulo' => $c->titulo,
                'estado' => $c->estado,
                'idEmbudo' => $c->id_embudo,
                'embudo' => $c->embudo?->nombre,
                'etapa' => $c->etapa ? ['nombre' => $c->etapa->nombre, 'color' => $c->etapa->color] : null,
                'asignado' => $c->asignado?->nombreCompleto(),
                'creado' => $c->created_at?->toIso8601String(),
            ])->all(),
            'reuniones' => $reuniones->map->resumen()->all(),
        ]);
    }

    public function update(Request $request, Contacto $contacto)
    {
        $user = $this->permitir();
        $this->visible($user, $contacto);
        abort_unless($this->puedeEditar($user), 403, 'Tu área no puede editar contactos.');

        $data = $request->validate([
            'nombre' => 'nullable|string|max:120',
            'telefono' => 'nullable|string|max:25',
            'correo' => 'nullable|email|max:150',
        ], ['correo.email' => 'Escribe un correo válido.']);

        $telefono = null;
        if (trim((string) ($data['telefono'] ?? '')) !== '') {
            $telefono = WhatsappSistema::normalizar($data['telefono']);
            if (! $telefono) {
                return response()->json(['errors' => ['telefono' => ['Escribe el celular con código de país (ej: 51 999 999 999).']]], 422);
            }
            $otro = Contacto::where('id_cuenta', $contacto->id_cuenta)->where('telefono', $telefono)->where('id', '!=', $contacto->id)->exists();
            if ($otro) {
                return response()->json(['errors' => ['telefono' => ['Ya hay otro contacto con ese número.']]], 422);
            }
        }

        $nombre = trim((string) ($data['nombre'] ?? ''));
        if ($nombre !== '' && $nombre !== $contacto->nombre) {
            Contactos::renombrar($contacto, $nombre);
        }
        $contacto->update(['telefono' => $telefono, 'correo' => trim((string) ($data['correo'] ?? '')) ?: null]);

        return $this->show($contacto->fresh());
    }

    private function permitir(): User
    {
        $user = Auth::user();
        abort_unless($user->tienePermiso('contactos.ver'), 403, 'Tu área no tiene acceso a los contactos.');

        return $user;
    }

    /** Contactos que el usuario puede ver. */
    private function visibles(User $user): Builder
    {
        $query = Contacto::where('contactos.id_cuenta', $user->cuentaId());
        if ($user->esAdmin() || $user->tienePermiso('crm.todos')) {
            return $query;
        }

        // Sin "ver todos los casos": los de sus casos y los de sus chats derivados.
        $instancias = $user->dispositivosPermitidos()->pluck('instancia');
        $jids = ChatAsignacion::whereIn('instancia', $instancias)->where('id_asignado', $user->id)->pluck('jid');

        return $query->where(fn (Builder $w) => $w
            ->whereHas('casos', fn ($c) => $c->where('id_asignado', $user->id))
            ->orWhereIn('jid', $jids));
    }

    private function visible(User $user, Contacto $contacto): void
    {
        abort_unless($this->visibles($user)->whereKey($contacto->id)->exists(), 404);
    }

    private function puedeEditar(User $user): bool
    {
        return $user->tienePermiso('crm.gestionar') || $user->tienePermiso('chats.responder');
    }

    private function fila(Contacto $c): array
    {
        $abierto = $c->relationLoaded('casos') ? $c->casos->first() : null;

        return [
            'id' => $c->id,
            'jid' => $c->jid,
            'nombre' => $c->nombre,
            'etiqueta' => $c->etiqueta(),
            'telefono' => $c->telefono,
            'correo' => $c->correo,
            'ultimoMensaje' => $c->ultimo_mensaje_en?->toIso8601String(),
            'totalCasos' => $c->casos_count ?? $c->casos()->count(),
            'casoAbierto' => $abierto ? [
                'id' => $abierto->id,
                'codigo' => $abierto->codigo(),
                'idEmbudo' => $abierto->id_embudo,
                'embudo' => $abierto->embudo?->nombre,
                'etapa' => $abierto->etapa ? ['nombre' => $abierto->etapa->nombre, 'color' => $abierto->etapa->color] : null,
            ] : null,
        ];
    }
}
