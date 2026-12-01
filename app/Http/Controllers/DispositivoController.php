<?php

namespace App\Http\Controllers;

use App\Models\Dispositivos;
use DB;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Inertia\Inertia;

class DispositivoController extends Controller
{
    private $apiKey;
    private $baseUrl;

    public function __construct()
    {
        $this->apiKey = config('services.whatsapp.key');
        $this->baseUrl = rtrim(config('services.whatsapp.url'), '/') . "/instance";
    }

    public function index()
    {
        $dispositivosApp = Dispositivos::where("id_usuario", Auth::id())->get();

        $response = Http::withHeaders([
            "apiKey" => $this->apiKey,
        ])->get("{$this->baseUrl}/fetchInstances");

        $apiOk = $response->successful();
        $collection = $apiOk ? collect($response->json()) : collect();

        foreach ($dispositivosApp as $dispositivo) {
            $remote = $collection->firstWhere('name', $dispositivo->instancia);

            // Siempre se envían todos los campos, aunque la instancia no exista en la API.
            $dispositivo->name = $dispositivo->instancia;
            $dispositivo->profileName = $remote['profileName'] ?? null;
            $dispositivo->ownerJid = isset($remote['ownerJid']) ? explode('@', $remote['ownerJid'])[0] : null;
            $dispositivo->connectionStatus = $remote
                ? ($remote['connectionStatus'] ?? 'close')
                : ($apiOk ? 'missing' : 'unknown');
        }

        return Inertia::render("Dispositivos", [
            "dispositivos" => $dispositivosApp
        ]);
    }

    public function store(Request $request)
    {
        $request->validate([
            'instanceName' => 'required|string|max:255',
        ]);

        $token = bin2hex(random_bytes(16));

        $response = Http::withHeaders([
            "apiKey" => $this->apiKey,
        ])->post("{$this->baseUrl}/create", [
                    "instanceName" => $token,
                    "profileName" => $request->instanceName,
                    "token" => $token,
                    "qrcode" => true,
                    "integration" => "WHATSAPP-BAILEYS"
                ]);

        if (!$response->successful()) {
            return redirect()
                ->back()
                ->withErrors(['error' => 'Error al crear la instancia']);
        }

        try {
            DB::transaction(function () use ($response) {

                Dispositivos::create([
                    "instancia" => $response["instance"]["instanceName"],
                    "estado" => 'A',
                    "id_usuario" => Auth::id(),
                ]);

            });

            Cache::forget('dashboard:' . Auth::id());

            return redirect()
                ->back()
                ->with('message', 'Instancia creada correctamente');

        } catch (\Throwable $e) {

            return redirect()
                ->back()
                ->withErrors(['error' => 'No se pudo guardar el dispositivo' . $e->getMessage()]);
        }
    }

    public function update(Request $request, $id)
    {
        Cache::forget('dashboard:' . Auth::id());
        return redirect()->back()->with('message', 'Instancia actualizada correctamente');
    }

    public function destroy($instanceName)
    {
        // Solo el dueño puede eliminar su dispositivo.
        $dispositivo = Dispositivos::where('instancia', $instanceName)
            ->where('id_usuario', Auth::id())
            ->firstOrFail();

        $response = Http::withHeaders([
            "apiKey" => $this->apiKey,
        ])->delete("{$this->baseUrl}/delete/{$instanceName}");

        // 404 = la instancia ya no existe en la API: igual se limpia el registro local.
        if ($response->successful() || $response->status() === 404) {
            $dispositivo->delete();
            Cache::forget('dashboard:' . Auth::id());
            return redirect()->back()->with("message", "Instancia eliminada correctamente");
        }

        return redirect()->back()->withErrors(['error' => 'Error al eliminar la instancia']);
    }

    public function conectar($instanceName)
    {
        $qrData = $this->getQrCodeData($instanceName);

        return Inertia::render("Dispositivos/Pages/Conectar", [
            "instanceName" => $instanceName,
            "qr" => $qrData['base64'] ?? null,
            "error" => $qrData['error'] ?? null
        ]);
    }

    public function refreshQr($instanceName)
    {
        $qrData = $this->getQrCodeData($instanceName);

        return response()->json($qrData);
    }

    private function getQrCodeData($instanceName)
    {
        try {
            $response = Http::withHeaders([
                "apiKey" => $this->apiKey,
            ])->get("{$this->baseUrl}/connect/{$instanceName}");

            $data = $response->json();

            // La API suele devolver { "base64": "..." } o similar
            return [
                "base64" => $data['base64'] ?? $data['code'] ?? null,
                "success" => $response->successful()
            ];
        } catch (\Exception $e) {
            return [
                "success" => false,
                "error" => $e->getMessage()
            ];
        }
    }

    public function desconectar($instanceName)
    {
        $response = Http::withHeaders([
            "apiKey" => $this->apiKey,
        ])->delete("{$this->baseUrl}/logout/{$instanceName}");

        if ($response->successful()) {
            Cache::forget('dashboard:' . Auth::id());
            return redirect()->back()->with("message", "Instancia desconectada correctamente");
        }

        return redirect()->back()->withErrors(['error' => 'Error al desconectar la instancia']);
    }
}
