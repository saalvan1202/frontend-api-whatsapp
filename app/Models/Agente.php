<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * Plantilla de agente de IA (la crea el super admin). Las empresas reciben una copia (AgenteCuenta) que personalizan;
 * las instrucciones base se leen siempre de aquí y la empresa nunca las ve.
 *
 * campos: [{clave, etiqueta, tipo: texto|largo, ayuda, requerido}] — lo que la empresa debe completar (horario, precios…).
 */
class Agente extends Model
{
    protected $table = 'agentes';

    public const CAPACIDADES = [
        'eventos' => ['Eventos e inscripciones', 'La empresa crea eventos (p. ej. una clase diaria), el bot los promociona, inscribe a los clientes y se envían recordatorios.'],
        'admin' => ['Modo administrador por WhatsApp', 'Números que la empresa elija pueden cambiar los datos del negocio y las ofertas, crear y editar eventos, consultar inscritos y programar recordatorios escribiéndole al bot.'],
    ];

    protected $fillable = ['nombre', 'descripcion', 'instrucciones', 'campos', 'capacidades', 'activo'];

    protected $casts = [
        'campos' => 'array',
        'capacidades' => 'array',
        'activo' => 'boolean',
    ];

    public function asignaciones(): HasMany
    {
        return $this->hasMany(AgenteCuenta::class, 'id_agente');
    }

    /** Campos limpios, con clave estable (se genera de la etiqueta si falta). */
    public static function normalizarCampos(array $campos): array
    {
        $vistos = [];

        return collect($campos)
            ->filter(fn ($c) => trim((string) ($c['etiqueta'] ?? '')) !== '')
            ->map(function ($c) use (&$vistos) {
                $clave = Str::slug((string) ($c['clave'] ?? '') ?: (string) $c['etiqueta'], '_') ?: 'campo';
                $base = $clave;
                for ($i = 2; in_array($clave, $vistos, true); $i++) {
                    $clave = "{$base}_{$i}";
                }
                $vistos[] = $clave;

                return [
                    'clave' => mb_substr($clave, 0, 60),
                    'etiqueta' => mb_substr(trim((string) $c['etiqueta']), 0, 80),
                    'tipo' => ($c['tipo'] ?? 'texto') === 'largo' ? 'largo' : 'texto',
                    'ayuda' => mb_substr(trim((string) ($c['ayuda'] ?? '')), 0, 200),
                    'requerido' => (bool) ($c['requerido'] ?? false),
                ];
            })
            ->values()
            ->all();
    }
}
