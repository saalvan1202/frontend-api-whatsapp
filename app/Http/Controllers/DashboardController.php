<?php

namespace App\Http\Controllers;

use App\Models\Dispositivos;
use App\Services\EstadisticasWhatsapp;
use App\Services\EvolutionApi;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;

/**
 * Dashboard: estado de los números y sus mensajes desde que se vincularon (no el historial del celular).
 * Enviados/recibidos salen de uso_whatsapp (webhook); chats, de los que tuvieron mensajes desde la vinculación.
 */
class DashboardController extends Controller
{
    private const TZ = 'America/Lima';

    private const DAYS = 7;

    public function index(EvolutionApi $api, EstadisticasWhatsapp $estadisticas)
    {
        $userId = Auth::id();

        // Se cachea un minuto por usuario para no golpear la API en cada recarga.
        $data = Cache::remember("dashboard:{$userId}", 60, fn () => $this->build($api, $estadisticas, $userId));

        return Inertia::render('Dashboard', $data);
    }

    private function build(EvolutionApi $api, EstadisticasWhatsapp $estadisticas, int $userId): array
    {
        $dispositivos = Dispositivos::whatsapp()->where('id_usuario', $userId)->orderBy('created_at')->get();

        $days = collect(range(self::DAYS - 1, 0))
            ->map(fn ($i) => Carbon::now(self::TZ)->subDays($i)->startOfDay())
            ->all();

        $apiOnline = true;
        $instances = collect();
        try {
            $instances = $api->instances();
        } catch (\Throwable $e) {
            $apiOnline = false;
            Log::warning('Dashboard: no se pudo consultar la API de WhatsApp', ['error' => $e->getMessage()]);
        }

        // Mensajes desde la vinculación de cada número.
        $filas = EstadisticasWhatsapp::filas(EstadisticasWhatsapp::desdePorInstancia($dispositivos));
        $porInstancia = $filas->groupBy('instancia');

        $devices = $dispositivos->map(function (Dispositivos $d) use ($instances, $porInstancia, $estadisticas, $apiOnline) {
            $remote = $instances->get($d->instancia);
            $uso = $porInstancia->get($d->instancia, collect());
            $enviados = $uso->sum('enviados');
            $recibidos = $uso->sum('recibidos');

            return [
                'id' => $d->id,
                'instancia' => $d->instancia,
                'nombre' => $remote['profileName'] ?? $d->nombre_perfil,
                'numero' => isset($remote['ownerJid']) ? explode('@', $remote['ownerJid'])[0] : $d->numero,
                'foto' => $remote['profilePicUrl'] ?? $d->foto,
                'estado' => $remote ? ($remote['connectionStatus'] ?? 'close') : ($apiOnline ? 'missing' : ($d->estado_conexion ?: 'close')),
                'mensajes' => $enviados + $recibidos,
                'enviados' => $enviados,
                'recibidos' => $recibidos,
                'chats' => $remote ? $estadisticas->chats($d) : null,
                'vinculado' => $d->vinculado_en?->toIso8601String(),
                'creado' => optional($d->created_at)->toIso8601String(),
            ];
        })->values();

        $porDia = $filas->groupBy('fecha');
        $serie = collect($days)->map(function (Carbon $day) use ($porDia) {
            $key = $day->toDateString();

            return [
                'fecha' => $key,
                'label' => ucfirst($day->locale('es')->isoFormat('ddd D')),
                'enviados' => $porDia->get($key, collect())->sum('enviados'),
                'recibidos' => $porDia->get($key, collect())->sum('recibidos'),
            ];
        })->values();

        $sum = fn (string $field) => $devices->sum(fn ($d) => $d[$field] ?? 0);

        return [
            'devices' => $devices,
            'stats' => [
                'dispositivos' => $devices->count(),
                'conectados' => $devices->where('estado', 'open')->count(),
                'mensajes' => $sum('mensajes'),
                'enviados' => $sum('enviados'),
                'recibidos' => $sum('recibidos'),
                'chats' => $sum('chats'),
                'enviadosSemana' => $serie->sum('enviados'),
                'enviadosHoy' => $serie->last()['enviados'] ?? 0,
            ],
            'serie' => $serie,
            'apiOnline' => $apiOnline,
            'actualizado' => Carbon::now(self::TZ)->format('H:i'),
        ];
    }
}
