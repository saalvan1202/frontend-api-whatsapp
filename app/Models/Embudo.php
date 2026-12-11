<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Embudo extends Model
{
    protected $table = 'embudos';

    protected $fillable = ['id_cuenta', 'nombre', 'descripcion', 'tipo', 'color', 'orden', 'activo', 'campos', 'entrada'];

    protected $casts = ['activo' => 'boolean', 'campos' => 'array', 'entrada' => 'array'];

    public function etapas(): HasMany
    {
        return $this->hasMany(Etapa::class, 'id_embudo')->orderBy('orden');
    }

    public function casos(): HasMany
    {
        return $this->hasMany(Caso::class, 'id_embudo');
    }

    public function scopeDeCuenta($query, int $cuentaId)
    {
        return $query->where('id_cuenta', $cuentaId)->orderBy('orden')->orderBy('id');
    }
}
