<?php

namespace App\Services;

use App\Jobs\ClasificarCaso;
use App\Models\Caso;
use App\Models\Contacto;
use App\Models\CrmAjuste;
use App\Models\Dispositivos;
use App\Models\Embudo;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Cola de entrada del CRM.
 *
 * 1. Un cliente escribe y no tiene caso abierto → se crea un caso en cola ("sin identificar").
 * 2. Con cada mensaje se guarda el texto y, unos segundos después (por si escribe varios seguidos), se clasifica:
 *    a) palabras clave de cada embudo (gratis); b) si solo saluda, se espera el siguiente mensaje;
 *    c) IA (Gemini), como máximo MAX_INTENTOS_IA veces por caso.
 * 3. Si se identifica, el caso pasa a la primera etapa del embudo. Si no, sigue en cola para que una persona lo ubique.
 * 4. Si la IA ve que es una charla personal (y la cuenta lo permite), el caso pasa a "Descartadas" y queda ahí hasta que
 *    una persona lo cambie; si la cuenta activó reevaluar_descartadas, vuelve a la cola cuando el contacto escribe otra vez.
 */
class EntradaCrm
{
    public const ESPERA_SEGUNDOS = 8;

    public const MAX_INTENTOS_IA = 3;

    public const CONFIANZA_MINIMA = 0.6;

    private const MENSAJES_GUARDADOS = 6;

    // "Gracias", "ok"… justo después de cerrar un caso no abren otro.
    private const MINUTOS_TRAS_CIERRE = 30;

    public function __construct(private Crm $crm, private Gemini $gemini, private DerivacionCrm $derivacion) {}

    /** Llamado por el webhook con cada mensaje ya normalizado (ChatMensaje). Nunca lanza excepciones. */
    public function alRecibir(Dispositivos $dispositivo, array $mensaje): void
    {
        $jid = (string) ($mensaje['jid'] ?? '');
        if ($mensaje['deMi'] || $jid === '' || ! (str_ends_with($jid, '@lid') || str_ends_with($jid, '@s.whatsapp.net')) || $mensaje['tipo'] === 'reaccion') {
            return;
        }

        try {
            if (! CrmAjuste::where('id_cuenta', $dispositivo->id_usuario)->where('cola_activa', true)->exists()) {
                return;
            }
            $contacto = Contacto::where('id_cuenta', $dispositivo->id_usuario)->where('jid', $jid)->first();
            if (! $contacto) {
                return;
            }

            Cache::lock("crm:entrada:{$contacto->id}", 10)->block(5, fn () => $this->registrar($dispositivo, $contacto, $mensaje));
        } catch (\Throwable $e) {
            Log::warning('Cola de entrada del CRM: '.$e->getMessage());
        }
    }

    private function registrar(Dispositivos $dispositivo, Contacto $contacto, array $mensaje): void
    {
        $caso = Caso::where('id_contacto', $contacto->id)->whereIn('estado', ['abierto', 'cola', 'descartado'])->latest('id')->first();
        if ($caso?->estado === 'abierto') {
            return; // ya lo atiende un embudo
        }
        $texto = trim((string) ($mensaje['texto'] ?? ''));

        if ($caso?->estado === 'descartado') {
            if (! CrmAjuste::de($dispositivo->id_usuario)->reevaluar_descartadas) {
                // Sigue descartado: solo se guarda lo que escribió, por si alguien lo revisa.
                if ($texto !== '') {
                    $c = $caso->clasificacion ?? [];
                    $c['mensajes'] = array_slice([...($c['mensajes'] ?? []), mb_substr($texto, 0, 500)], -self::MENSAJES_GUARDADOS);
                    $c['ultimo'] = now()->toIso8601String();
                    $caso->update(['clasificacion' => $c]);
                }

                return;
            }
            $this->crm->restaurar($caso, null, 'Volvió a escribir.');
            $caso->refresh();
            $this->derivacion->alEntrar($caso, $texto);
        }

        if (! $caso) {
            $recienCerrado = Caso::where('id_contacto', $contacto->id)->where('cerrado_en', '>=', now()->subMinutes(self::MINUTOS_TRAS_CIERRE))->exists();
            if ($recienCerrado) {
                return;
            }
            $caso = $this->crm->crearEnCola($dispositivo->id_usuario, $contacto, $dispositivo->instancia);
            // Coordinador de entrada: se le asigna y se le avisa (campanita + push).
            $this->derivacion->alEntrar($caso, $texto);
            $caso->refresh();
        }

        $c = $caso->clasificacion ?? [];
        if ($texto !== '') {
            $c['mensajes'] = array_slice([...($c['mensajes'] ?? []), mb_substr($texto, 0, 500)], -self::MENSAJES_GUARDADOS);
        }
        $c['ultimo'] = now()->toIso8601String();
        $c['token'] = Str::random(10);
        $caso->update(['clasificacion' => $c]);

        if ($texto !== '') {
            ClasificarCaso::dispatch($caso->id, $c['token'])->delay(now()->addSeconds(self::ESPERA_SEGUNDOS));
        }
    }

    /** Lo ejecuta el job ClasificarCaso. $token evita clasificar con mensajes viejos si llegaron otros después. */
    public function clasificar(int $casoId, string $token, bool $puedeReintentar = false): void
    {
        $caso = Caso::find($casoId);
        if (! $caso || $caso->estado !== 'cola' || ($caso->clasificacion['token'] ?? null) !== $token) {
            return;
        }

        $embudos = Embudo::where('id_cuenta', $caso->id_cuenta)->where('activo', true)->orderBy('orden')->get();
        $mensajes = $caso->clasificacion['mensajes'] ?? [];
        if ($embudos->isEmpty()) {
            $this->sinIdentificar($caso, 'No hay embudos activos.');

            return;
        }

        // a) Palabras clave.
        $texto = ' '.self::normalizar(implode(' ', $mensajes)).' ';
        foreach ($embudos as $embudo) {
            foreach ($embudo->palabrasClave() as $palabra) {
                $p = self::normalizar($palabra);
                if ($p !== '' && preg_match('/(?<![\p{L}\p{N}])'.preg_quote($p, '/').'(?![\p{L}\p{N}])/u', $texto)) {
                    // Sin IA: el asunto es lo que escribió el cliente (sin los saludos).
                    $pedido = collect($mensajes)->reject(fn ($m) => self::esSaludo($m))->implode(' · ');
                    $this->describir($caso, mb_substr($pedido, 0, 80).(mb_strlen($pedido) > 80 ? '…' : ''), "El cliente escribió: «{$pedido}».");
                    $this->crm->ubicar($caso, $embudo, null, null, 'palabra', "mencionó «{$palabra}»");
                    $this->derivacion->alClasificar($caso->fresh(), $embudo);

                    return;
                }
            }
        }

        // b) Solo saludos: se espera el siguiente mensaje (sin gastar IA).
        if ($mensajes && collect($mensajes)->every(fn ($m) => self::esSaludo($m))) {
            $this->sinIdentificar($caso, 'Solo saludó; se clasificará con su siguiente mensaje.');

            return;
        }

        // c) IA.
        if (! CrmAjuste::de($caso->id_cuenta)->ia_activa || ! $this->gemini->disponible()) {
            $this->sinIdentificar($caso, 'Ninguna palabra clave coincide.');

            return;
        }
        $intentos = (int) ($caso->clasificacion['intentos'] ?? 0);
        if ($intentos >= self::MAX_INTENTOS_IA) {
            $this->sinIdentificar($caso, 'La IA no pudo identificarlo en '.self::MAX_INTENTOS_IA.' intentos: ubícalo a mano.');

            return;
        }

        $r = $this->gemini->clasificar(
            $embudos->map(fn (Embudo $e) => ['id' => $e->id, 'nombre' => $e->nombre, 'descripcion' => $e->descripcionIa()])->all(),
            $mensajes,
        );
        // IA saturada: el job lo reintenta más tarde sin gastar un intento del caso.
        if (isset($r['error']) && ($r['temporal'] ?? false) && $puedeReintentar) {
            $this->sinIdentificar($caso, 'La IA está ocupada; se reintentará en unos segundos.');
            throw new \App\Exceptions\IaOcupada($r['error']);
        }

        $c = $caso->clasificacion;
        $c['intentos'] = $intentos + 1;
        $caso->clasificacion = $c;

        if (isset($r['error'])) {
            $this->sinIdentificar($caso, 'IA: '.$r['error']);

            return;
        }

        // Aunque no se identifique el embudo, el asunto y el resumen dicen qué pide el cliente.
        $this->describir($caso, $r['asunto'], $r['resumen']);

        // Charla personal: a Descartadas (si la cuenta lo permite y la IA está segura).
        if ($r['personal'] && $r['confianza'] >= self::CONFIANZA_MINIMA && CrmAjuste::de($caso->id_cuenta)->descartar_personales) {
            $caso->save();
            $this->crm->descartar($caso, null, 'ia', $r['motivo'] ?: 'Conversación personal.');

            return;
        }

        $embudo = $r['embudo'] ? $embudos->firstWhere('id', $r['embudo']) : null;
        if ($embudo && $r['confianza'] >= self::CONFIANZA_MINIMA) {
            $caso->save();
            $this->crm->ubicar($caso, $embudo, null, null, 'ia', $r['motivo'] ?: null);
            $this->derivacion->alClasificar($caso->fresh(), $embudo);

            return;
        }

        $this->sinIdentificar($caso, ($r['motivo'] ?: 'La IA no identificó el tipo de caso.').($embudo ? ' (poca seguridad: '.round($r['confianza'] * 100).' %)' : ''));
    }

    /** Título y descripción del caso. No pisa un título que ya editó una persona. */
    private function describir(Caso $caso, ?string $asunto, ?string $resumen): void
    {
        $generico = str_starts_with($caso->titulo, 'Conversación con ') || ($caso->clasificacion['titulo_auto'] ?? false);
        if ($asunto && $generico) {
            $caso->titulo = mb_substr($asunto, 0, 150);
            $c = $caso->clasificacion ?? [];
            $c['titulo_auto'] = true;
            $caso->clasificacion = $c;
        }
        if ($resumen && (! $caso->descripcion || ($caso->clasificacion['descripcion_auto'] ?? false))) {
            $caso->descripcion = $resumen;
            $c = $caso->clasificacion ?? [];
            $c['descripcion_auto'] = true;
            $caso->clasificacion = $c;
        }
        $caso->save();
    }

    private function sinIdentificar(Caso $caso, string $motivo): void
    {
        $c = $caso->clasificacion ?? [];
        $caso->clasificacion = array_merge($c, ['estado' => 'sin_identificar', 'motivo' => $motivo]);
        $caso->save();
    }

    public static function normalizar(string $texto): string
    {
        return trim(preg_replace('/\s+/u', ' ', mb_strtolower(Str::ascii($texto))));
    }

    private static function esSaludo(string $m): bool
    {
        $t = trim(preg_replace('/[^a-z ]/', ' ', self::normalizar($m)));

        return $t === '' || (bool) preg_match('/^((hola+|ola|holi|buenas|buen dia|buenos dias|buenas tardes|buenas noches|hey|hi|hello|alo|saludos|que tal|como esta[sn]?|q tal)\s*)+$/', $t);
    }
}
