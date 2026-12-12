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
        'prioridad', 'campos', 'clasificacion', 'avance', 'estado', 'etapa_desde', 'cerrado_en', 'creado_por',
    ];

    protected $casts = [
        'campos' => 'array',
        'clasificacion' => 'array',
        'avance' => 'array',
        'valor' => 'decimal:2',
        'etapa_desde' => 'datetime',
        'cerrado_en' => 'datetime',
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
