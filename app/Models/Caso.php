<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Caso extends Model
{
    public const PRIORIDADES = ['baja', 'media', 'alta', 'urgente'];

    protected $table = 'casos';

    protected $fillable = [
        'id_cuenta', 'numero', 'id_embudo', 'id_etapa', 'id_contacto', 'instancia', 'titulo', 'descripcion', 'id_asignado', 'valor',
        'prioridad', 'campos', 'clasificacion', 'avance', 'avisos', 'estado', 'etapa_desde', 'cerrado_en', 'creado_por', 'reunion_omitida_en',
    ];

    protected $casts = [
        'campos' => 'array',
        'clasificacion' => 'array',
        'avance' => 'array',
        'avisos' => 'array',
        'valor' => 'decimal:2',
        'etapa_desde' => 'datetime',
        'cerrado_en' => 'datetime',
        'reunion_omitida_en' => 'datetime',
    ];

    public function embudo(): BelongsTo
    {
        return $this->belongsTo(Embudo::class, 'id_embudo');
    }

    public function etapa(): BelongsTo
    {
        return $this->belongsTo(Etapa::class, 'id_etapa');
    }

    public function contacto(): BelongsTo
    {
        return $this->belongsTo(Contacto::class, 'id_contacto');
    }

    public function asignado(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_asignado');
    }

    /** Última reunión de Google Meet agendada para el caso. */
    public function ultimaReunion(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(Reunion::class, 'id_caso')->latestOfMany();
    }

    /**
     * Reunión del caso para el tablero: la próxima (o la última) y si la etapa pide agendar una y aún no se hizo
     * desde que el caso entró (ni se omitió). Usa las relaciones etapa y ultimaReunion.
     */
    public function estadoReunion(): array
    {
        $r = $this->ultimaReunion;
        $desde = $this->etapa_desde;
        $pendiente = $this->estado === 'abierto'
            && ($this->etapa?->reunion()['activo'] ?? false)
            && ! ($r && $desde && $r->created_at->gte($desde->copy()->subSeconds(2)))
            && ! ($this->reunion_omitida_en && $desde && $this->reunion_omitida_en->gte($desde));

        return [
            'pendiente' => $pendiente,
            'ultima' => $r ? [
                'id' => $r->id, 'titulo' => $r->titulo, 'inicio' => $r->inicio?->toIso8601String(), 'fin' => $r->fin?->toIso8601String(),
                'duracion' => $r->inicio && $r->fin ? (int) $r->inicio->diffInMinutes($r->fin) : 30,
                'enlace' => $r->enlace, 'enviado' => $r->enviado_en !== null, 'futura' => (bool) $r->fin?->isFuture(),
                'puedeAvisar' => (bool) ($r->instancia && $r->jid),
            ] : null,
        ];
    }

    public function eventos(): HasMany
    {
        return $this->hasMany(CasoEvento::class, 'id_caso')->orderByDesc('created_at')->orderByDesc('id');
    }

    /** Identificador del caso con el tipo (prefijo del embudo): VEN-0012. En cola: COLA-0012. */
    public function codigo(): string
    {
        $prefijo = $this->id_embudo ? ($this->embudo?->prefijo ?: 'CAS') : 'COLA';

        return $prefijo.'-'.str_pad((string) $this->numero, 4, '0', STR_PAD_LEFT);
    }

    public static function siguienteNumero(int $cuentaId): int
    {
        return (int) static::where('id_cuenta', $cuentaId)->max('numero') + 1;
    }

    /** Casos que puede ver el usuario: los de su cuenta; sin "crm.todos", solo los suyos (la cola tampoco). */
    public function scopeVisiblesPara(Builder $query, User $user): Builder
    {
        $query->where('casos.id_cuenta', $user->cuentaId());

        return $user->tienePermiso('crm.todos') ? $query : $query->where('casos.id_asignado', $user->id);
    }
}
