<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Embudo extends Model
{
    protected $table = 'embudos';

    protected $fillable = ['id_cuenta', 'nombre', 'prefijo', 'descripcion', 'tipo', 'color', 'orden', 'activo', 'campos', 'entrada', 'avance', 'id_responsable'];

    protected $casts = ['activo' => 'boolean', 'campos' => 'array', 'entrada' => 'array', 'avance' => 'array', 'id_responsable' => 'integer'];

    public function etapas(): HasMany
    {
        return $this->hasMany(Etapa::class, 'id_embudo')->orderBy('orden');
    }

    public function casos(): HasMany
    {
        return $this->hasMany(Caso::class, 'id_embudo');
    }

    /** Responsable por defecto (a quien se derivan sus casos), solo si sigue activo en la cuenta. */
    public function responsable(): ?User
    {
        $u = $this->id_responsable ? User::find($this->id_responsable) : null;

        return $u && $u->activo() && ! $u->invitacionPendiente() && $u->cuentaId() === $this->id_cuenta ? $u : null;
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

    public const MODOS_AVANCE = ['apagado', 'sugerir', 'automatico'];

    /**
     * Avance de etapas con IA: modo (apagado | sugerir | automatico), si puede cerrar casos sola (cerrar)
     * y si también lee las respuestas del negocio (respuestas).
     */
    public function avanceIa(): array
    {
        $a = $this->avance ?? [];

        return [
            'modo' => in_array($a['modo'] ?? null, self::MODOS_AVANCE, true) ? $a['modo'] : 'apagado',
            'cerrar' => (bool) ($a['cerrar'] ?? false),
            'respuestas' => (bool) ($a['respuestas'] ?? true),
        ];
    }

    public function scopeDeCuenta($query, int $cuentaId)
    {
        return $query->where('id_cuenta', $cuentaId)->orderBy('orden')->orderBy('id');
    }
}
