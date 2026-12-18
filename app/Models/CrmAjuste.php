<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Ajustes del CRM por cuenta: cola de entrada, IA, qué hacer con las charlas personales,
 * coordinador de entrada (recibe los casos nuevos), cómo deriva la IA y a los cuántos minutos se avisa un pendiente.
 */
class CrmAjuste extends Model
{
    public const DERIVACIONES = ['manual', 'sugerir', 'automatico'];

    protected $table = 'crm_ajustes';

    protected $fillable = [
        'id_cuenta', 'cola_activa', 'ia_activa', 'descartar_personales', 'reevaluar_descartadas', 'id_coordinador', 'derivacion', 'minutos_pendiente',
    ];

    protected $casts = [
        'cola_activa' => 'boolean', 'ia_activa' => 'boolean', 'descartar_personales' => 'boolean', 'reevaluar_descartadas' => 'boolean',
        'id_coordinador' => 'integer', 'minutos_pendiente' => 'integer',
    ];

    public static function de(int $cuentaId): self
    {
        return static::firstOrNew(['id_cuenta' => $cuentaId], [
            'cola_activa' => false, 'ia_activa' => false, 'descartar_personales' => true, 'reevaluar_descartadas' => false,
            'derivacion' => 'sugerir', 'minutos_pendiente' => 30,
        ]);
    }

    public function coordinadorRel(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_coordinador');
    }

    /** El coordinador, solo si sigue activo y en la cuenta. */
    public function coordinador(): ?User
    {
        $u = $this->id_coordinador ? User::find($this->id_coordinador) : null;

        return $u && $u->activo() && ! $u->invitacionPendiente() && $u->cuentaId() === $this->id_cuenta ? $u : null;
    }

    public function modoDerivacion(): string
    {
        return in_array($this->derivacion, self::DERIVACIONES, true) ? $this->derivacion : 'sugerir';
    }
}
