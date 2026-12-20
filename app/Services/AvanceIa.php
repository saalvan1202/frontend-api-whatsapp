<?php

namespace App\Services;

use App\Exceptions\IaOcupada;
use App\Jobs\EvaluarEtapa;
use App\Models\Caso;
use App\Models\Contacto;
use App\Models\CrmAjuste;
use App\Models\Dispositivos;
use App\Models\Etapa;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Seguimiento de los casos abiertos con IA: con cada mensaje (del cliente y, si el embudo lo pide, del negocio)
 * se guarda la conversación y, tras un rato de silencio, la IA decide si el caso pasa a otra etapa.
 *  - Modo "sugerir": la tarjeta muestra la sugerencia y una persona la acepta.
 *  - Modo "automatico": lo mueve sola (con historial y opción de deshacer). Los cierres solo los sugiere, salvo que el embudo lo permita.
 * Cuidados: confianza mínima, no pisa un movimiento manual reciente, ignora "ok"/"gracias"/emojis y tiene tope diario por caso.
 */
class AvanceIa
{
    public const ESPERA_SEGUNDOS = 60;

    public const CONFIANZA_MINIMA = 0.7;

    public const CONFIANZA_CIERRE = 0.85;

    public const MAX_CONSULTAS_DIA = 10;

    public const MINUTOS_RESPETO_MANUAL = 30;

    private const MENSAJES_GUARDADOS = 12;

    public function __construct(private Crm $crm, private Gemini $gemini) {}

    /** Llamado por el webhook con cada mensaje ya normalizado (ChatMensaje). Nunca lanza excepciones. */
    public function alMensaje(Dispositivos $dispositivo, array $mensaje): void
    {
        $jid = (string) ($mensaje['jid'] ?? '');
        $texto = trim((string) ($mensaje['texto'] ?? ''));
        if ($texto === '' || ! AgenteIa::esChatDeCliente($jid) || $mensaje['tipo'] === 'reaccion') {
            return;
        }
        // Los mensajes automáticos del CRM no se evalúan (evita que la IA reaccione a lo que mandó ella misma).
        if ($mensaje['deMi'] && Cache::has(self::claveAutomatico($dispositivo->instancia, $texto))) {
            return;
        }

        try {
            $contacto = Contacto::where('id_cuenta', $dispositivo->id_usuario)->where('jid', $jid)->first();
            if (! $contacto) {
                return;
            }
            $caso = Caso::where('id_contacto', $contacto->id)->where('estado', 'abierto')->with('embudo')->latest('id')->first();
            $modo = $caso?->embudo?->avanceIa();
            if (! $caso || $modo['modo'] === 'apagado' || ($mensaje['deMi'] && ! $modo['respuestas'])) {
                return;
            }

            Cache::lock("crm:avance:{$caso->id}", 10)->block(5, function () use ($caso, $mensaje, $texto) {
                $caso->refresh();
                $a = $caso->avance ?? [];
                // Primera vez: se parte de lo que escribió en la cola (por qué entró al embudo).
                $a['mensajes'] ??= array_map(fn ($t) => ['de' => 'cliente', 'texto' => $t, 'en' => null], $caso->clasificacion['mensajes'] ?? []);
                $a['mensajes'] = array_slice([...($a['mensajes'] ?? []), ['de' => $mensaje['deMi'] ? 'negocio' : 'cliente', 'texto' => mb_substr($texto, 0, 500), 'en' => now()->toIso8601String()]], -self::MENSAJES_GUARDADOS);
                if (self::esRelleno($texto)) {
                    $caso->update(['avance' => $a]); // "ok", "gracias", emojis: se guardan pero no gastan IA

                    return;
                }
                $a['token'] = Str::random(10);
                $caso->update(['avance' => $a]);
                EvaluarEtapa::dispatch($caso->id, $a['token'])->delay(now()->addSeconds(self::ESPERA_SEGUNDOS));
            });
        } catch (\Throwable $e) {
            Log::warning('Avance con IA: '.$e->getMessage());
        }
    }

    /** Lo ejecuta el job EvaluarEtapa. $token: solo evalúa si no llegaron mensajes después. */
    public function evaluar(int $casoId, string $token, bool $puedeReintentar = false): void
    {
        $caso = Caso::with(['embudo.etapas', 'etapa'])->find($casoId);
        if (! $caso || $caso->estado !== 'abierto' || ! $caso->embudo || ($caso->avance['token'] ?? null) !== $token) {
            return;
        }
        $modo = $caso->embudo->avanceIa();
        if ($modo['modo'] === 'apagado' || ! CrmAjuste::de($caso->id_cuenta)->ia_activa || ! $this->gemini->disponible()) {
            return;
        }

        $a = $caso->avance;
        // Una persona lo movió hace poco: se respeta su decisión mientras no se haya dicho nada nuevo después.
        // Si la conversación siguió (ej. se pactó una reunión tras moverlo), la IA sí la evalúa.
        if (! empty($a['manual_en']) && Carbon::parse($a['manual_en'])->gt(now()->subMinutes(self::MINUTOS_RESPETO_MANUAL))
            && ! collect($a['mensajes'] ?? [])->contains(fn ($m) => ! empty($m['en']) && Carbon::parse($m['en'])->gt(Carbon::parse($a['manual_en'])))) {
            return;
        }
        $hoy = now()->toDateString();
        $consultas = ($a['consultas']['dia'] ?? null) === $hoy ? (int) $a['consultas']['n'] : 0;
        if ($consultas >= self::MAX_CONSULTAS_DIA) {
            return;
        }

        $etapas = $caso->embudo->etapas;
        $r = $this->gemini->avanzar(
            $caso->embudo->nombre,
            $etapas->map(fn (Etapa $e) => ['id' => $e->id, 'nombre' => $e->nombre, 'tipo' => $e->tipo, 'criterio' => $e->criterio])->all(),
            (int) $caso->id_etapa,
            array_map(fn ($m) => ['de' => $m['de'], 'texto' => $m['texto']], $a['mensajes'] ?? []),
        );
        if (isset($r['error']) && ($r['temporal'] ?? false) && $puedeReintentar) {
            throw new IaOcupada($r['error']);
        }

        $a['consultas'] = ['dia' => $hoy, 'n' => $consultas + 1];
        $a['evaluado'] = ['en' => now()->toIso8601String(), 'resultado' => $r['error'] ?? ($r['motivo'] ?: null)];
        $caso->update(['avance' => $a]);

        $etapa = isset($r['etapa']) ? $etapas->firstWhere('id', $r['etapa']) : null;
        if (! $etapa || $r['confianza'] < self::CONFIANZA_MINIMA) {
            return;
        }

        // Cierres: solo si el embudo lo permite y con más seguridad; si no, quedan como sugerencia.
        $automatico = $modo['modo'] === 'automatico' && (! $etapa->esFinal() || ($modo['cerrar'] && $r['confianza'] >= self::CONFIANZA_CIERRE));
        $automatico
            ? $this->crm->moverPorIa($caso, $etapa, $r['motivo'], $r['confianza'])
            : $this->crm->sugerir($caso, $etapa, $r['motivo'], $r['confianza']);
    }

    /** Marca un mensaje enviado por una automatización para que la IA no lo evalúe. */
    public static function marcarAutomatico(string $instancia, string $texto): void
    {
        // Se marca antes de enviar: el webhook del envío puede llegar antes de que responda la API.
        Cache::put(self::claveAutomatico($instancia, $texto), true, now()->addMinutes(10));
    }

    /** ¿Este texto lo mandó una automatización del CRM? (el agente de IA no lo toma como respuesta de una persona). */
    public static function esAutomatico(string $instancia, string $texto): bool
    {
        return Cache::has(self::claveAutomatico($instancia, $texto));
    }

    private static function claveAutomatico(string $instancia, string $texto): string
    {
        return "crm:automatico:{$instancia}:".md5(trim($texto));
    }

    /** "ok", "gracias", "jaja", emojis… no dicen nada sobre la etapa. */
    public static function esRelleno(string $texto): bool
    {
        $t = trim(preg_replace('/[^a-z ]/', ' ', EntradaCrm::normalizar($texto)));

        return $t === '' || (bool) preg_match('/^((ok+|okay|oki|okey|vale|dale|listo|perfecto|genial|excelente|super|bien|muy bien|gracias|muchas gracias|mil gracias|grac|thanks|ja(ja)+|je(je)+|ji(ji)+|xd)\s*)+$/', $t);
    }
}
