<?php

namespace App\Services;

use App\Models\AgenteCuenta;
use App\Models\AgenteEvento;
use App\Models\AgenteInscripcion;
use App\Models\Contacto;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;

/**
 * Eventos de los agentes: inscripciones por día, habituales y destinatarios de los recordatorios.
 * Habitual = se inscribió al evento al menos habituales_minimo veces en los últimos 30 días.
 */
class EventosAgente
{
    public const DIAS_HABITUAL = 30;

    // Hasta cuántos días adelante se puede inscribir.
    public const DIAS_ADELANTE = 60;

    /**
     * Inscribe a una persona a un evento en una fecha. Con $simular valida todo pero no guarda (chat de prueba).
     *
     * @return array{ok: bool, mensaje: string, inscripcion?: AgenteInscripcion}
     */
    public function inscribir(AgenteEvento $evento, string $fecha, string $nombre, ?Contacto $contacto, ?string $telefono, string $origen, bool $simular = false): array
    {
        $nombre = mb_substr(trim($nombre), 0, 120);
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha)) {
            return ['ok' => false, 'mensaje' => 'Fecha no válida (usa AAAA-MM-DD).'];
        }
        if (! $evento->activo) {
            return ['ok' => false, 'mensaje' => "El evento «{$evento->nombre}» no está activo."];
        }
        if (! $evento->ocurreEl($fecha)) {
            return ['ok' => false, 'mensaje' => "Ese día no hay {$evento->nombre} (es {$evento->diasTexto()})."];
        }
        if (! $evento->inicio($fecha)->isFuture()) {
            return ['ok' => false, 'mensaje' => "El {$evento->nombre} de ese día ya empezó o ya pasó."];
        }
        if (! $evento->fecha && $evento->inicio($fecha)->gt(CarbonImmutable::now()->addDays(self::DIAS_ADELANTE))) {
            return ['ok' => false, 'mensaje' => 'Solo se puede inscribir hasta '.self::DIAS_ADELANTE.' días antes.'];
        }
        if ($nombre === '') {
            return ['ok' => false, 'mensaje' => 'Falta el nombre de la persona.'];
        }

        $cuenta = $evento->agente->id_cuenta;
        if (! $contacto && $telefono) {
            $contacto = $simular ? self::buscarContacto($cuenta, $telefono) : self::contactoPorTelefono($cuenta, $telefono);
        }
        if (! $contacto && ! $simular) {
            return ['ok' => false, 'mensaje' => 'Falta el teléfono de la persona.'];
        }

        if ($contacto && ($ya = AgenteInscripcion::where('id_evento', $evento->id)->whereDate('fecha', $fecha)->where('id_contacto', $contacto->id)->first())) {
            return ['ok' => true, 'mensaje' => "{$ya->nombre} ya estaba inscrito al {$evento->nombre} del ".self::fechaTexto($fecha).'.', 'inscripcion' => $ya];
        }
        $inscritos = $this->inscritos($evento, $fecha)->count();
        if ($evento->cupo && $inscritos >= $evento->cupo) {
            return ['ok' => false, 'mensaje' => "El {$evento->nombre} del ".self::fechaTexto($fecha).' ya no tiene cupos.'];
        }

        $texto = "{$nombre} quedó inscrito al {$evento->nombre} del ".self::fechaTexto($fecha)." a las {$evento->hora}."
            .($evento->cupo ? ' Quedan '.($evento->cupo - $inscritos - 1).' cupos.' : '');
        if ($simular) {
            return ['ok' => true, 'mensaje' => "(Prueba: no se guardó) {$texto}"];
        }

        // El nombre que da la persona sirve para el contacto si aún no tiene uno.
        if (! $contacto->nombre) {
            $contacto->update(['nombre' => $nombre]);
        }

        try {
            $inscripcion = AgenteInscripcion::create([
                'id_evento' => $evento->id,
                'fecha' => $fecha,
                'id_contacto' => $contacto->id,
                'nombre' => $nombre,
                'telefono' => $contacto->telefono,
                'origen' => $origen,
            ]);
        } catch (QueryException) {
            // Doble inscripción al mismo tiempo (índice único).
            return ['ok' => true, 'mensaje' => "{$nombre} ya estaba inscrito."];
        }

        return ['ok' => true, 'mensaje' => $texto, 'inscripcion' => $inscripcion];
    }

    /** @return array{ok: bool, mensaje: string} */
    public function cancelar(AgenteEvento $evento, string $fecha, ?Contacto $contacto, bool $simular = false): array
    {
        $inscripcion = $contacto
            ? AgenteInscripcion::where('id_evento', $evento->id)->whereDate('fecha', $fecha)->where('id_contacto', $contacto->id)->first()
            : null;
        if (! $inscripcion) {
            return ['ok' => false, 'mensaje' => "No estaba inscrito al {$evento->nombre} del ".self::fechaTexto($fecha).'.'];
        }
        if (! $simular) {
            $inscripcion->delete();
        }

        return ['ok' => true, 'mensaje' => ($simular ? '(Prueba: no se guardó) ' : '')."Se canceló la inscripción de {$inscripcion->nombre} al {$evento->nombre} del ".self::fechaTexto($fecha).'.'];
    }

    /** @return Collection<int, AgenteInscripcion> */
    public function inscritos(AgenteEvento $evento, string $fecha): Collection
    {
        return AgenteInscripcion::where('id_evento', $evento->id)->whereDate('fecha', $fecha)->orderBy('id')->get();
    }

    /**
     * Habituales: contactos con al menos $minimo inscripciones al evento en los 30 días antes de $hasta.
     *
     * @return Collection<int, array{id_contacto: int, nombre: string, telefono: ?string, veces: int}>
     */
    public function habituales(AgenteEvento $evento, int $minimo, ?CarbonImmutable $hasta = null): Collection
    {
        $hasta = ($hasta ?? CarbonImmutable::now(AgenteEvento::ZONA))->setTimezone(AgenteEvento::ZONA)->toDateString();
        $desde = CarbonImmutable::parse($hasta)->subDays(self::DIAS_HABITUAL)->toDateString();

        return AgenteInscripcion::where('id_evento', $evento->id)
            ->whereNotNull('id_contacto')
            ->whereDate('fecha', '>=', $desde)
            ->whereDate('fecha', '<', $hasta)
            ->get()
            ->groupBy('id_contacto')
            ->filter(fn ($g) => $g->count() >= max(1, $minimo))
            ->map(fn ($g, $id) => [
                'id_contacto' => (int) $id,
                'nombre' => $g->sortByDesc('fecha')->first()->nombre,
                'telefono' => $g->first()->telefono,
                'veces' => $g->count(),
            ])
            ->sortByDesc('veces')
            ->values();
    }

    /**
     * Contactos que reciben un recordatorio del evento en esa fecha. Sin los que pidieron BAJA ni repetidos.
     *
     * @return Collection<int, Contacto>
     */
    public function destinatarios(AgenteEvento $evento, string $fecha, string $quienes): Collection
    {
        $ids = collect();
        if (in_array($quienes, ['inscritos', 'ambos'], true)) {
            $ids = $ids->merge($this->inscritos($evento, $fecha)->pluck('id_contacto')->filter());
        }
        if (in_array($quienes, ['habituales', 'ambos'], true)) {
            $ids = $ids->merge($this->habituales($evento, (int) $evento->agente->habituales_minimo, CarbonImmutable::parse($fecha, AgenteEvento::ZONA))->pluck('id_contacto'));
        }

        return Contacto::whereIn('id', $ids->unique()->values())
            ->where('id_cuenta', $evento->agente->id_cuenta)
            ->whereNull('recordatorios_baja_en')
            ->get();
    }

    /** Texto para el prompt: eventos activos con sus próximas fechas y cupos. El administrador ve también los desactivados. */
    public function paraPrompt(AgenteCuenta $agente, ?Contacto $contacto = null, bool $admin = false): string
    {
        $eventos = $agente->eventos()->when(! $admin, fn ($q) => $q->where('activo', true))->orderBy('hora')->get();
        if ($eventos->isEmpty()) {
            return '';
        }

        $lineas = $eventos->map(function (AgenteEvento $e) {
            $fechas = collect($e->proximasFechas(6))->map(function ($f) use ($e) {
                $libres = $e->cupo ? max(0, $e->cupo - $this->inscritos($e, $f)->count()) : null;

                return $f.' ('.self::fechaTexto($f).($libres !== null ? ", {$libres} cupos libres" : '').')';
            })->implode('; ');

            return "- id {$e->id}: {$e->nombre}".($e->activo ? '' : ' (DESACTIVADO, los clientes no lo ven)')." — {$e->diasTexto()} a las {$e->hora} ({$e->duracion_minutos} min)"
                .($e->cupo ? ", cupo {$e->cupo}" : '')
                .($e->descripcion ? ". {$e->descripcion}" : '')
                .($e->promocionar ? '. PROMOCIONAR: sí' : '. PROMOCIONAR: no (solo si preguntan)')
                ."\n  Próximas fechas: ".($fechas ?: 'ninguna');
        })->implode("\n");

        $suyas = '';
        if ($contacto) {
            $suyas = AgenteInscripcion::whereIn('id_evento', $eventos->pluck('id'))
                ->where('id_contacto', $contacto->id)
                ->whereDate('fecha', '>=', CarbonImmutable::now(AgenteEvento::ZONA)->toDateString())
                ->with('evento:id,nombre,hora')
                ->orderBy('fecha')
                ->get()
                ->map(fn ($i) => "{$i->evento->nombre} el ".$i->fecha->toDateString())
                ->implode(', ');
        }

        return "EVENTOS DEL NEGOCIO:\n{$lineas}"
            .($suyas !== '' ? "\nEste cliente ya está inscrito en: {$suyas}." : '');
    }

    // ─────────────────────────────────────────────

    public static function fechaTexto(string $fecha): string
    {
        return CarbonImmutable::parse($fecha, AgenteEvento::ZONA)->locale('es')->isoFormat('dddd D [de] MMMM');
    }

    /** Teléfono en dígitos con código de país (9 dígitos = celular de Perú → 51…). */
    public static function normalizarTelefono(string $telefono): string
    {
        $digitos = preg_replace('/\D/', '', $telefono);

        return strlen($digitos) === 9 ? '51'.$digitos : $digitos;
    }

    public static function buscarContacto(int $cuenta, string $telefono): ?Contacto
    {
        $telefono = self::normalizarTelefono($telefono);
        if (strlen($telefono) < 8) {
            return null;
        }

        return Contacto::where('id_cuenta', $cuenta)
            ->where(fn ($q) => $q->where('telefono', $telefono)->orWhere('telefono', 'like', '%'.substr($telefono, -9)))
            ->orderByRaw("CASE WHEN jid LIKE '%@lid' THEN 0 ELSE 1 END")
            ->first();
    }

    /** Contacto de la cuenta con ese teléfono; si no existe se crea (jid del número). */
    public static function contactoPorTelefono(int $cuenta, string $telefono): ?Contacto
    {
        $telefono = self::normalizarTelefono($telefono);
        if (strlen($telefono) < 8) {
            return null;
        }

        return self::buscarContacto($cuenta, $telefono)
            ?? Contacto::firstOrCreate(['id_cuenta' => $cuenta, 'jid' => "{$telefono}@s.whatsapp.net"], ['telefono' => $telefono]);
    }
}
