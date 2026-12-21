<?php

namespace App\Services;

use App\Models\AgenteCuenta;
use App\Models\AgenteRegistro;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Cuánto atendió cada agente de IA, por día (hora de Lima). Los días recientes se calculan de agente_registros; antes de
 * borrar ese detalle se resume en agente_dias. Un día está en un solo lado, así que se pueden sumar.
 * recibidos/respondidos/fallas/sin_responder cuentan mensajes del cliente; respuestas y derivados, turnos.
 */
class EstadisticasAgente
{
    private const ZONA = 'America/Lima';

    private const CAMPOS = ['recibidos', 'respondidos', 'respuestas', 'derivados', 'fallas', 'sin_responder', 'conversaciones', 'ms'];

    public function resumen(AgenteCuenta $agente, int $dias): array
    {
        $hoy = CarbonImmutable::now(self::ZONA)->startOfDay();
        $desde = $hoy->subDays($dias - 1);

        $filas = DB::table('agente_dias')->where('id_agente_cuenta', $agente->id)->where('fecha', '>=', $desde->toDateString())->get()
            ->concat($this->porDia($desde, null, $agente->id))
            ->keyBy(fn ($f) => substr((string) $f->fecha, 0, 10));

        $serie = collect(range(0, $dias - 1))->map(function ($i) use ($desde, $filas) {
            $fecha = $desde->addDays($i)->toDateString();

            return ['fecha' => $fecha] + collect(self::CAMPOS)->mapWithKeys(fn ($c) => [$c => (int) ($filas[$fecha]->{$c} ?? 0)])->all();
        });
        $totales = collect(self::CAMPOS)->mapWithKeys(fn ($c) => [$c => $serie->sum($c)])->all();

        return [
            'totales' => $totales + ['msPromedio' => $totales['respuestas'] ? (int) round($totales['ms'] / $totales['respuestas']) : null],
            'serie' => $serie->all(),
            'historico' => (int) $agente->respuestas,
        ];
    }

    /** Resume y borra el detalle anterior a los últimos $dias días. Devuelve cuántos registros borró. */
    public function archivar(int $dias): int
    {
        $hasta = CarbonImmutable::now(self::ZONA)->startOfDay()->subDays($dias);

        return DB::transaction(function () use ($hasta) {
            $filas = $this->porDia(null, $hasta)->map(fn ($f) => (array) $f);
            foreach ($filas->chunk(500) as $grupo) {
                DB::table('agente_dias')->upsert($grupo->values()->all(), ['id_agente_cuenta', 'fecha'], self::CAMPOS);
            }

            return AgenteRegistro::where('created_at', '<', $hasta->utc())->delete();
        });
    }

    private function porDia(?CarbonImmutable $desde, ?CarbonImmutable $hasta, ?int $agenteId = null): Collection
    {
        $dia = "((created_at at time zone 'UTC') at time zone '".self::ZONA."')::date";
        $ok = "estado in ('respondio', 'derivo')";
        $atascado = now()->subMinutes(AgenteRegistro::MINUTOS_ATASCADO)->toDateTimeString();

        return DB::table('agente_registros')
            ->where('origen', 'chat')
            // El número escribiéndose a sí mismo no es un cliente.
            ->whereRaw("coalesce(motivo, '') <> 'propio'")
            ->when($agenteId, fn ($q) => $q->where('id_agente_cuenta', $agenteId))
            ->when($desde, fn ($q) => $q->where('created_at', '>=', $desde->utc()))
            ->when($hasta, fn ($q) => $q->where('created_at', '<', $hasta->utc()))
            ->groupBy('id_agente_cuenta')->groupByRaw($dia)
            ->selectRaw("id_agente_cuenta, {$dia} as fecha,
                sum(mensajes) as recibidos,
                coalesce(sum(mensajes) filter (where {$ok}), 0) as respondidos,
                count(*) filter (where {$ok}) as respuestas,
                count(*) filter (where estado = 'derivo') as derivados,
                coalesce(sum(mensajes) filter (where estado = 'error' or (estado in ('esperando', 'reintentando') and updated_at < ?)), 0) as fallas,
                coalesce(sum(mensajes) filter (where estado = 'omitido'), 0) as sin_responder,
                count(distinct instancia || jid) filter (where {$ok}) as conversaciones,
                coalesce(sum(ms) filter (where {$ok}), 0) as ms", [$atascado])
            ->get();
    }
}
