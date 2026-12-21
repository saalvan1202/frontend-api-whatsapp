<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Un turno atendido (o no) por un agente de IA. Lo escribe App\Services\RegistroAgente. */
class AgenteRegistro extends Model
{
    protected $table = 'agente_registros';

    protected $fillable = [
        'id_agente_cuenta', 'origen', 'instancia', 'jid', 'nombre', 'estado', 'motivo', 'detalle', 'pregunta', 'respuesta', 'mensajes', 'ms', 'token',
    ];

    /** Minutos sin que la cola lo tome para darlo por atascado (la espera más larga es de 1 min). */
    public const MINUTOS_ATASCADO = 3;

    public function atascado(): bool
    {
        return in_array($this->estado, ['esperando', 'reintentando'], true) && $this->updated_at?->lt(now()->subMinutes(self::MINUTOS_ATASCADO));
    }

    public function resumen(): array
    {
        return [
            'id' => $this->id,
            'origen' => $this->origen,
            'instancia' => $this->instancia,
            'jid' => $this->jid,
            'cliente' => $this->nombre ?: (str_ends_with((string) $this->jid, '@s.whatsapp.net') ? '+'.explode('@', $this->jid)[0] : null),
            'estado' => $this->atascado() ? 'atascado' : $this->estado,
            'motivo' => $this->motivo,
            'detalle' => $this->detalle,
            'pregunta' => $this->pregunta,
            'respuesta' => $this->respuesta,
            'mensajes' => $this->mensajes,
            'ms' => $this->ms,
            'fecha' => $this->created_at?->toIso8601String(),
        ];
    }
}
