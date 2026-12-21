<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Agente asignado a una empresa (id_cuenta = el admin de la cuenta). Lo personaliza solo esa empresa:
 * nombre, tono, datos (campos de la plantilla), instrucciones propias, documentos y números donde responde.
 */
class AgenteCuenta extends Model
{
    protected $table = 'agentes_cuenta';

    public const TONOS = [
        'cercano' => ['Cercano', 'Amable y natural, tutea al cliente.'],
        'profesional' => ['Profesional', 'Cordial y claro, sin ser frío.'],
        'formal' => ['Formal', 'Trata de usted, lenguaje cuidado.'],
        'divertido' => ['Divertido', 'Alegre y con energía, usa algún emoji.'],
        'personalizado' => ['Personalizado', 'Lo describes tú.'],
    ];

    protected $fillable = [
        'id_agente', 'id_cuenta', 'nombre', 'tono', 'tono_detalle', 'datos', 'instrucciones', 'instancias', 'admins', 'habituales_minimo',
        'pausa_minutos', 'espera_segundos', 'dividir_mensajes', 'mensaje_derivar', 'activo', 'habilitado', 'respuestas', 'ultima_respuesta_en', 'asignado_por',
    ];

    protected $casts = [
        'datos' => 'array',
        'instancias' => 'array',
        'admins' => 'array',
        'activo' => 'boolean',
        'habilitado' => 'boolean',
        'dividir_mensajes' => 'boolean',
        'ultima_respuesta_en' => 'datetime',
    ];

    public function agente(): BelongsTo
    {
        return $this->belongsTo(Agente::class, 'id_agente');
    }

    public function cuenta(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_cuenta');
    }

    public function documentos(): HasMany
    {
        return $this->hasMany(AgenteDocumento::class, 'id_agente_cuenta');
    }

    public function eventos(): HasMany
    {
        return $this->hasMany(AgenteEvento::class, 'id_agente_cuenta');
    }

    public function recordatorios(): HasMany
    {
        return $this->hasMany(AgenteRecordatorio::class, 'id_agente_cuenta');
    }

    public function cambios(): HasMany
    {
        return $this->hasMany(AgenteCambio::class, 'id_agente_cuenta');
    }

    /**
     * Campos de datos que llena la empresa: los de la plantilla y "Ofertas y promociones" (_ofertas), que se agrega
     * solo si la plantilla no trae ya un campo de ofertas.
     *
     * @return array<int, array{clave: string, etiqueta: string, tipo: string, ayuda: string, requerido: bool}>
     */
    public function campos(): array
    {
        $campos = array_values($this->agente?->campos ?? []);
        $trae = collect($campos)->contains(fn ($c) => preg_match('/ofert|promo/i', $c['etiqueta'].' '.$c['clave']));
        if (! $trae || trim((string) ($this->datos['_ofertas'] ?? '')) !== '') {
            $campos[] = [
                'clave' => '_ofertas', 'etiqueta' => 'Ofertas y promociones', 'tipo' => 'largo',
                'ayuda' => 'Ej: 2x1 en matrícula hasta el 31 de enero.', 'requerido' => false,
            ];
        }

        return $campos;
    }

    /** Lo que un administrador del bot puede cambiar por WhatsApp: el nombre del negocio y los campos(). */
    public function camposEditables(): array
    {
        return collect([['clave' => '_negocio', 'etiqueta' => 'Nombre del negocio'], ...$this->campos()])
            ->map(fn ($c) => ['clave' => $c['clave'], 'etiqueta' => $c['etiqueta'], 'requerido' => (bool) ($c['requerido'] ?? false)])
            ->all();
    }

    public function campoEditable(string $clave): ?array
    {
        return collect($this->camposEditables())->firstWhere('clave', $clave);
    }

    /** La plantilla habilita esta capacidad (eventos | admin). */
    public function puede(string $capacidad): bool
    {
        return in_array($capacidad, $this->agente?->capacidades ?? [], true);
    }

    /** ¿Este teléfono (solo dígitos) es administrador del bot? Se comparan los últimos 9 dígitos (con o sin código de país). */
    public function esAdminTelefono(?string $telefono): bool
    {
        $telefono = preg_replace('/\D/', '', (string) $telefono);
        if (! $this->puede('admin') || strlen($telefono) < 8) {
            return false;
        }

        return collect($this->admins ?? [])->contains(fn ($a) => self::mismoNumero($a, $telefono));
    }

    public static function mismoNumero(string $a, string $b): bool
    {
        $a = preg_replace('/\D/', '', $a);
        $b = preg_replace('/\D/', '', $b);

        return $a !== '' && ($a === $b || (strlen($a) >= 9 && strlen($b) >= 9 && substr($a, -9) === substr($b, -9)));
    }

    public function scopeDeCuenta(Builder $q, int $cuentaId): Builder
    {
        return $q->where('id_cuenta', $cuentaId);
    }

    /** Responde de verdad: la empresa lo encendió, la plataforma lo permite y la plantilla sigue activa. */
    public function funcionando(): bool
    {
        return $this->activo && $this->habilitado && (bool) $this->agente?->activo;
    }

    /** El agente que atiende un número, si hay uno funcionando. */
    public static function paraInstancia(int $cuentaId, string $instancia): ?self
    {
        return self::deCuenta($cuentaId)
            ->where('activo', true)
            ->where('habilitado', true)
            ->whereHas('agente', fn ($q) => $q->where('activo', true))
            ->with('agente')
            ->get()
            ->first(fn (self $a) => in_array($instancia, $a->instancias ?? [], true));
    }

    /** Campos de la plantilla que la empresa marcó como obligatorios y aún no llenó. */
    public function camposFaltantes(): array
    {
        return collect($this->agente?->campos ?? [])
            ->filter(fn ($c) => ($c['requerido'] ?? false) && trim((string) ($this->datos[$c['clave']] ?? '')) === '')
            ->pluck('etiqueta')
            ->values()
            ->all();
    }
}
