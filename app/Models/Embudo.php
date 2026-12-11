<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Embudo extends Model
{
    protected $table = 'embudos';

    protected $fillable = ['id_cuenta', 'nombre', 'prefijo', 'descripcion', 'tipo', 'color', 'orden', 'activo', 'campos', 'entrada'];

    protected $casts = ['activo' => 'boolean', 'campos' => 'array', 'entrada' => 'array'];

    public function etapas(): HasMany
    {
        return $this->hasMany(Etapa::class, 'id_embudo')->orderBy('orden');
    }

    public function casos(): HasMany
    {
        return $this->hasMany(Caso::class, 'id_embudo');
    }

    /** Prefijo del código de sus casos: "Ventas" → VEN, "Soporte técnico" → SOP. */
    public static function prefijoDe(string $nombre): string
    {
        $limpio = strtoupper(preg_replace('/[^A-Za-z]/', '', \Illuminate\Support\Str::ascii($nombre)));

        return substr($limpio, 0, 3) ?: 'CAS';
    }

    /** Lo que la cola usa para clasificar: descripción para la IA y palabras clave. */
    public function descripcionIa(): string
    {
        return trim((string) ($this->entrada['descripcion'] ?? '')) ?: (string) $this->descripcion;
    }

    public function palabrasClave(): array
    {
        return array_values(array_filter(array_map('trim', $this->entrada['palabras'] ?? [])));
    }

    public function scopeDeCuenta($query, int $cuentaId)
    {
        return $query->where('id_cuenta', $cuentaId)->orderBy('orden')->orderBy('id');
    }
}
