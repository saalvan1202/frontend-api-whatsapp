<?php

namespace App\Services;

use App\Models\Dispositivos;
use App\Support\UsoWhatsapp;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Estadísticas de los números desde que se vincularon (dispositivos.vinculado_en): enviados y recibidos de
 * uso_whatsapp (los cuenta el webhook) y chats con algún mensaje desde la vinculación. El historial que WhatsApp
 * sincroniza al vincular no cuenta, ni la libreta de contactos del celular (los contactos son del CRM).
 */
class EstadisticasWhatsapp
{
    public function __construct(private EvolutionApi $api) {}

    /** Día (en Lima) desde el que cuenta cada instancia; las que no se han vinculado no cuentan. */
    public static function desdePorInstancia(Collection $dispositivos): array
    {
        return $dispositivos->filter(fn (Dispositivos $d) => $d->vinculado_en)
            ->mapWithKeys(fn (Dispositivos $d) => [$d->instancia => $d->vinculado_en->copy()->setTimezone(UsoWhatsapp::ZONA)->toDateString()])
            ->all();
    }

    /**
     * Filas de uso_whatsapp (instancia, fecha, enviados, recibidos) desde la vinculación de cada instancia.
     *
     * @param  array<string, string>  $desde  instancia → fecha (Y-m-d)
     */
    public static function filas(array $desde, ?string $entre = null, ?string $hasta = null): Collection
    {
        if (! $desde) {
            return collect();
        }

        return DB::table('uso_whatsapp')
            ->whereIn('instancia', array_keys($desde))
            ->when($entre, fn ($q) => $q->where('fecha', '>=', $entre))
            ->when($hasta, fn ($q) => $q->where('fecha', '<=', $hasta))
            ->get(['instancia', 'fecha', 'enviados', 'recibidos'])
            ->map(fn ($r) => (object) [
                'instancia' => $r->instancia,
                'fecha' => substr((string) $r->fecha, 0, 10),
                'enviados' => (int) $r->enviados,
                'recibidos' => (int) $r->recibidos,
            ])
            ->filter(fn ($r) => $r->fecha >= $desde[$r->instancia])
            ->values();
    }

    /**
     * Chats con al menos un mensaje (enviado o recibido) desde la vinculación: su último mensaje es posterior.
     * Null si la API no responde (no se guarda el fallo).
     */
    public function chats(Dispositivos $d): ?int
    {
        if (! $d->vinculado_en) {
            return 0;
        }
        $clave = "estadisticas:chats:{$d->instancia}:{$d->vinculado_en->getTimestamp()}";
        if (Cache::has($clave)) {
            return (int) Cache::get($clave);
        }

        try {
            $lista = $this->api->chats($d->instancia);
        } catch (\Throwable $e) {
            return null;
        }
        $desde = $d->vinculado_en->getTimestamp();
        $total = collect($lista)
            ->filter(fn ($c) => ! empty($c['remoteJid']) && $c['remoteJid'] !== 'status@broadcast' && ! str_ends_with($c['remoteJid'], '@newsletter'))
            ->filter(fn ($c) => (int) data_get($c, 'lastMessage.messageTimestamp', 0) >= $desde)
            ->count();
        Cache::put($clave, $total, 300);

        return $total;
    }

    /** Enviados, recibidos y chats de un número desde su vinculación. */
    public function resumen(Dispositivos $d): array
    {
        $filas = self::filas(self::desdePorInstancia(collect([$d])));

        return [
            'enviados' => $filas->sum('enviados'),
            'recibidos' => $filas->sum('recibidos'),
            'mensajes' => $filas->sum('enviados') + $filas->sum('recibidos'),
            'chats' => $this->chats($d),
            'desde' => $d->vinculado_en?->toIso8601String(),
        ];
    }

    /** Hoy en Lima (para series por día). */
    public static function hoy(): Carbon
    {
        return Carbon::now(UsoWhatsapp::ZONA)->startOfDay();
    }
}
