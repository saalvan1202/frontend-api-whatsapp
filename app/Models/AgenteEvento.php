<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Evento de un agente de empresa (p. ej. "Funcional", lunes a sábado 9:00). Cada fecha es una ocasión distinta:
 * los clientes se inscriben por día. Horas en la zona de Lima.
 *
 * recordatorio: {activo, minutos_antes, destinatarios: inscritos|habituales|ambos, texto}
 */
class AgenteEvento extends Model
{
    public const ZONA = 'America/Lima';

    public const DIAS = [1 => 'lunes', 2 => 'martes', 3 => 'miércoles', 4 => 'jueves', 5 => 'viernes', 6 => 'sábado', 7 => 'domingo'];

    public const TEXTO_RECORDATORIO = 'Hola {nombre} 👋 te recordamos que hoy a las {hora} es el {evento}. ¡Te esperamos!';

    protected $table = 'agente_eventos';

    protected $fillable = [
        'id_agente_cuenta', 'nombre', 'descripcion', 'dias', 'hora', 'duracion_minutos', 'cupo', 'promocionar', 'activo', 'recordatorio',
    ];

    protected $casts = [
        'dias' => 'array',
        'recordatorio' => 'array',
        'promocionar' => 'boolean',
        'activo' => 'boolean',
    ];

    public function agente(): BelongsTo
    {
        return $this->belongsTo(AgenteCuenta::class, 'id_agente_cuenta');
    }

    public function inscripciones(): HasMany
    {
        return $this->hasMany(AgenteInscripcion::class, 'id_evento');
    }

    /** Recordatorio automático con valores por defecto. */
    public function recordatorioAuto(): array
    {
        $r = $this->recordatorio ?? [];

        return [
            'activo' => (bool) ($r['activo'] ?? false),
            'minutos_antes' => max(5, min(1440, (int) ($r['minutos_antes'] ?? 60))),
            'destinatarios' => in_array($r['destinatarios'] ?? null, ['inscritos', 'habituales', 'ambos'], true) ? $r['destinatarios'] : 'ambos',
            'texto' => trim((string) ($r['texto'] ?? '')) ?: self::TEXTO_RECORDATORIO,
        ];
    }

    /** ¿Hay evento ese día? (fecha Y-m-d) */
    public function ocurreEl(string $fecha): bool
    {
        return in_array((int) CarbonImmutable::parse($fecha, self::ZONA)->dayOfWeekIso, array_map('intval', $this->dias ?? []), true);
    }

    /** Inicio del evento en una fecha (zona de Lima). */
    public function inicio(string $fecha): CarbonImmutable
    {
        return CarbonImmutable::parse("{$fecha} {$this->hora}", self::ZONA);
    }

    /**
     * Próximas fechas (Y-m-d) desde hoy en Lima, contando hoy si aún no empezó.
     *
     * @return string[]
     */
    public function proximasFechas(int $cuantas = 7, ?CarbonImmutable $desde = null): array
    {
        $dia = ($desde ?? CarbonImmutable::now(self::ZONA))->setTimezone(self::ZONA);
        $fechas = [];
        for ($i = 0; $i < 60 && count($fechas) < $cuantas; $i++) {
            $fecha = $dia->addDays($i)->toDateString();
            if ($this->ocurreEl($fecha) && $this->inicio($fecha)->isFuture()) {
                $fechas[] = $fecha;
            }
        }

        return $fechas;
    }

    /** "lunes a sábado" / "lunes, miércoles y viernes". */
    public function diasTexto(): string
    {
        $dias = collect($this->dias ?? [])->map(fn ($d) => (int) $d)->sort()->values();
        if ($dias->count() === 7) {
            return 'todos los días';
        }
        // Días seguidos de 3 o más: "lunes a sábado".
        if ($dias->count() >= 3 && $dias->last() - $dias->first() === $dias->count() - 1) {
            return self::DIAS[$dias->first()].' a '.self::DIAS[$dias->last()];
        }
        $nombres = $dias->map(fn ($d) => self::DIAS[$d] ?? '')->filter()->values();

        return $nombres->count() > 1 ? $nombres->slice(0, -1)->implode(', ').' y '.$nombres->last() : (string) $nombres->first();
    }

    public function resumen(): array
    {
        return [
            'id' => $this->id,
            'nombre' => $this->nombre,
            'descripcion' => $this->descripcion,
            'dias' => array_map('intval', $this->dias ?? []),
            'diasTexto' => $this->diasTexto(),
            'hora' => $this->hora,
            'duracion_minutos' => $this->duracion_minutos,
            'cupo' => $this->cupo,
            'promocionar' => $this->promocionar,
            'activo' => $this->activo,
            'recordatorio' => $this->recordatorioAuto(),
        ];
    }
}
