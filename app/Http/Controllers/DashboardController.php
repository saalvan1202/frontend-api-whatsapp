<?php

namespace App\Http\Controllers;

use App\Models\Dispositivos;
use App\Services\EvolutionApi;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;

class DashboardController extends Controller
{
    private const TZ = 'America/Lima';
    private const DAYS = 7;

    public function index(EvolutionApi $api)
    {
        $userId = Auth::id();

        // Se cachea un minuto por usuario para no golpear la API en cada recarga.
        $data = Cache::remember("dashboard:{$userId}", 60, fn () => $this->build($api, $userId));

        return Inertia::render('Dashboard', $data);
    }

    private function build(EvolutionApi $api, int $userId): array
    {
        $dispositivos = Dispositivos::where('id_usuario', $userId)->orderBy('created_at')->get();

        $days = collect(range(self::DAYS - 1, 0))
            ->map(fn ($i) => Carbon::now(self::TZ)->subDays($i)->startOfDay())
            ->all();

        $apiOnline = true;
        $instances = collect();
        $sent = [];

        try {
            $instances = $api->instances();
            $names = $dispositivos->pluck('instancia')->filter(fn ($n) => $instances->has($n))->values()->all();
            $sent = $api->sentCounts($names, $days);
        } catch (\Throwable $e) {
            $apiOnline = false;
            Log::warning('Dashboard: no se pudo consultar la API de WhatsApp', ['error' => $e->getMessage()]);
        }

        $devices = $dispositivos->map(function (Dispositivos $d) use ($instances, $sent) {
            $remote = $instances->get($d->instancia);
            $count = $remote['_count'] ?? [];
            $mensajes = $count['Message'] ?? null;
            $enviados = $sent[$d->instancia]['total'] ?? null;

            return [
                'id' => $d->id,
                'instancia' => $d->instancia,
                'nombre' => $remote['profileName'] ?? null,
                'numero' => isset($remote['ownerJid']) ? explode('@', $remote['ownerJid'])[0] : null,
                'foto' => $remote['profilePicUrl'] ?? null,
                'estado' => $remote ? ($remote['connectionStatus'] ?? 'close') : 'missing',
                'mensajes' => $mensajes,
                'enviados' => $enviados,
                'recibidos' => ($mensajes !== null && $enviados !== null) ? max(0, $mensajes - $enviados) : null,
                'contactos' => $count['Contact'] ?? null,
                'chats' => $count['Chat'] ?? null,
                'creado' => optional($d->created_at)->toIso8601String(),
            ];
        })->values();

        $serie = collect($days)->map(function (Carbon $day) use ($sent) {
            $key = $day->toDateString();
            return [
                'fecha' => $key,
                'label' => ucfirst($day->locale('es')->isoFormat('ddd D')),
                'enviados' => collect($sent)->sum(fn ($s) => $s['days'][$key] ?? 0),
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
                'contactos' => $sum('contactos'),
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
