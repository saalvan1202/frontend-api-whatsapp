<?php

namespace App\Http\Controllers;

use App\Models\Dispositivos;
use App\Services\EstadisticasWhatsapp;
use App\Services\EvolutionApi;
use DB;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;

class DispositivoController extends Controller
{
    private $apiKey;
    private $apiUrl;
    private $baseUrl;

    public function __construct()
    {
        $this->apiKey = config('services.whatsapp.key');
        $this->apiUrl = rtrim(config('services.whatsapp.url'), '/');
        $this->baseUrl = $this->apiUrl . "/instance";
    }

    public function index()
    {
        $dispositivosApp = Dispositivos::where("id_usuario", Auth::id())->get();

        try {
            $response = Http::withHeaders([
                "apiKey" => $this->apiKey,
            ])->get("{$this->baseUrl}/fetchInstances");
            $apiOk = $response->successful();
        } catch (\Throwable $e) {
            $apiOk = false;
        }

        $collection = $apiOk ? collect($response->json())->keyBy('name') : collect();

        // Si la API respondió, las instancias que ya no existen en ella no se muestran.
        if ($apiOk) {
            $dispositivosApp = $dispositivosApp->filter(fn ($d) => $collection->has($d->instancia))->values();
        }

        // Mensajes desde la vinculación de cada número (no el historial del celular ni su libreta de contactos).
        $estadisticas = app(EstadisticasWhatsapp::class);
        $uso = EstadisticasWhatsapp::filas(EstadisticasWhatsapp::desdePorInstancia($dispositivosApp))->groupBy('instancia');

        foreach ($dispositivosApp as $dispositivo) {
            $remote = $collection->get($dispositivo->instancia);

            // Siempre se envían todos los campos. Sin API se usa lo último que guardó el webhook.
            $dispositivo->name = $dispositivo->instancia;
            $dispositivo->profileName = $remote['profileName'] ?? $dispositivo->nombre_perfil;
            $dispositivo->ownerJid = isset($remote['ownerJid']) ? explode('@', $remote['ownerJid'])[0] : $dispositivo->numero;
            $dispositivo->connectionStatus = $remote ? ($remote['connectionStatus'] ?? 'close') : 'unknown';
            $dispositivo->profilePicUrl = $remote['profilePicUrl'] ?? $dispositivo->foto;
            $filas = $uso->get($dispositivo->instancia, collect());
            $dispositivo->contadores = [
                'enviados' => $filas->sum('enviados'),
                'recibidos' => $filas->sum('recibidos'),
                'chats' => $remote ? $estadisticas->chats($dispositivo) : null,
            ];
        }

        return Inertia::render("Dispositivos", [
            "dispositivos" => $dispositivosApp,
            // Super admin: un solo número (el del negocio).
            "limite" => Auth::user()->esSuperAdmin() ? 1 : null,
        ]);
    }

    public function store(Request $request)
    {
        $request->validate([
            'instanceName' => 'required|string|max:255',
        ]);

        // El super admin tiene un solo número: el del negocio, que usa el sistema para escribir a los clientes.
        if (Auth::user()->esSuperAdmin() && Dispositivos::where('id_usuario', Auth::id())->exists()) {
            return back()->withErrors(['error' => 'El super admin solo puede tener un número: el del negocio. Elimina el actual para conectar otro.']);
        }

        $token = bin2hex(random_bytes(16));

        $response = Http::withHeaders([
            "apiKey" => $this->apiKey,
        ])->post("{$this->baseUrl}/create", [
                    "instanceName" => $token,
                    "profileName" => $request->instanceName,
                    "token" => $token,
                    "qrcode" => true,
                    "integration" => "WHATSAPP-BAILEYS",
                    "webhook" => EvolutionApi::webhookConfig(),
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
                    "estado_conexion" => 'close',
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
        $dispositivo = $this->propio($instanceName);

        try {
            $response = Http::withHeaders([
                "apiKey" => $this->apiKey,
            ])->timeout(20)->delete("{$this->baseUrl}/delete/{$instanceName}");
        } catch (\Throwable $e) {
            report($e);

            return redirect()->back()->withErrors(['error' => 'No se pudo conectar con la API de WhatsApp. Revisa WHATSAPP_API_URL y WHATSAPP_API_KEY.']);
        }

        if ($response->status() === 401) {
            return redirect()->back()->withErrors(['error' => 'La API de WhatsApp rechazó la clave (401). Revisa WHATSAPP_API_KEY.']);
        }

        // 404 = la instancia ya no existe en la API. Si la API respondió otro error,
        // se confirma con fetchInstances: si ya no está, igual se limpia el registro local.
        if ($response->successful() || $response->status() === 404 || !$this->existeEnApi($instanceName)) {
            $dispositivo->delete();
            Cache::forget('dashboard:' . Auth::id());
            Cache::forget(WhatsappWebhookController::qrKey($instanceName));
            return redirect()->back()->with("message", "Instancia eliminada correctamente");
        }

        return redirect()->back()->withErrors(['error' => 'Error al eliminar la instancia']);
    }

    public function conectar($instanceName)
    {
        $dispositivo = $this->propio($instanceName);

        // Las instancias creadas antes del webhook (o en otra versión de la API) lo reciben aquí.
        app(EvolutionApi::class)->setWebhook($instanceName);

        $qrData = $this->getQrCodeData($dispositivo);

        return Inertia::render("Dispositivos/Pages/Conectar", [
            "instanceName" => $instanceName,
            "qr" => $qrData['base64'] ?? null,
            "conectado" => $qrData['conectado'] ?? false,
            "error" => $qrData['error'] ?? null
        ]);
    }

    public function refreshQr($instanceName)
    {
        $qrData = $this->getQrCodeData($this->propio($instanceName));

        return response()->json($qrData);
    }

    /**
     * Estado que guardó el webhook y el último QR que mandó la API. La pantalla de conexión lo consulta cada pocos segundos.
     */
    public function estado($instanceName)
    {
        $dispositivo = $this->propio($instanceName);

        return response()->json([
            'estado' => $dispositivo->estado_conexion,
            'numero' => $dispositivo->numero,
            'nombre' => $dispositivo->nombre_perfil,
            'qr' => Cache::get(WhatsappWebhookController::qrKey($instanceName)),
        ]);
    }

    private function getQrCodeData(Dispositivos $dispositivo)
    {
        try {
            $response = Http::withHeaders([
                "apiKey" => $this->apiKey,
            ])->get("{$this->baseUrl}/connect/{$dispositivo->instancia}");

            $data = $response->json() ?? [];

            // Ya conectado: la API responde { instance: { instanceName, state: "open" } }.
            if (data_get($data, 'instance.state') === 'open') {
                $dispositivo->update(['estado_conexion' => 'open', 'vinculado_en' => $dispositivo->vinculado_en ?? now()]);
                return ["success" => true, "conectado" => true, "base64" => null];
            }

            // Sin conectar: { pairingCode, code, base64, count }. `code` es el texto del QR, no una imagen.
            $base64 = $data['base64'] ?? null;
            if ($base64) {
                $dispositivo->update(['estado_conexion' => 'connecting']);
            }

            return [
                "base64" => $base64,
                "conectado" => false,
                "success" => $response->successful() && (bool) $base64,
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
        $dispositivo = $this->propio($instanceName);

        $response = Http::withHeaders([
            "apiKey" => $this->apiKey,
        ])->delete("{$this->baseUrl}/logout/{$instanceName}");

        if ($response->successful()) {
            // La API cambia el estado un momento después de responder: se espera a que lo confirme (máx. ~4 s)
            // para que la lista no siga mostrando "Conectado".
            for ($i = 0; $i < 8; $i++) {
                try {
                    $estado = Http::withHeaders(['apiKey' => $this->apiKey])->timeout(3)
                        ->get("{$this->baseUrl}/connectionState/{$instanceName}")->json('instance.state');
                } catch (\Throwable $e) {
                    break;
                }
                if ($estado !== 'open') {
                    break;
                }
                usleep(500000);
            }
            $dispositivo->update(['estado_conexion' => 'close']);
            Cache::forget('dashboard:' . Auth::id());
            return redirect()->back()->with("message", "Instancia desconectada correctamente");
        }

        return redirect()->back()->withErrors(['error' => 'Error al desconectar la instancia']);
    }

    // Dispositivo del usuario actual (404 si no es suyo).
    private function propio(string $instanceName): Dispositivos
    {
        return Dispositivos::where('instancia', $instanceName)
            ->where('id_usuario', Auth::id())
            ->firstOrFail();
    }

    private function existeEnApi(string $instanceName): bool
    {
        try {
            $response = Http::withHeaders(["apiKey" => $this->apiKey])->get("{$this->baseUrl}/fetchInstances");
        } catch (\Throwable $e) {
            return true; // Sin respuesta no se puede confirmar: se conserva el registro.
        }

        return !$response->successful()
            || collect($response->json())->contains(fn ($i) => ($i['name'] ?? null) === $instanceName);
    }
}
