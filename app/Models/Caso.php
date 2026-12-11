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
        'id_cuenta', 'id_embudo', 'id_etapa', 'id_contacto', 'instancia', 'titulo', 'id_asignado', 'valor',
        'prioridad', 'campos', 'estado', 'etapa_desde', 'cerrado_en', 'creado_por',
    ];

    protected $casts = [
        'campos' => 'array',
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

    /** Casos que puede ver el usuario: los de su cuenta; sin "crm.todos", solo los suyos. */
    public function scopeVisiblesPara(Builder $query, User $user): Builder
    {
        $query->where('casos.id_cuenta', $user->cuentaId());

        return $user->tienePermiso('crm.todos') ? $query : $query->where('casos.id_asignado', $user->id);
    }
}
