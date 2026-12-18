<?php

namespace App\Services;

use App\Models\Caso;
use App\Models\Integracion;
use App\Models\Reunion;
use App\Models\User;
use App\Support\ChatEquipo;
use App\Support\ChatMensaje;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use RuntimeException;

/**
 * Reuniones de Google Meet (Integraciones → Google): crearlas en el calendario de la cuenta y enviar el enlace
 * por WhatsApp. Las usan el chat y el CRM (etapas con "agendar reunión").
 */
class Reuniones
{
    public const ZONA = 'America/Lima';

    public function __construct(private Google $google, private EvolutionApi $api) {}

    /** Fecha y hora elegidas (hora de Lima). Lanza si ya pasaron. */
    public static function inicio(string $fecha, string $hora): Carbon
    {
        $inicio = Carbon::createFromFormat('Y-m-d H:i', "{$fecha} {$hora}", self::ZONA);
        if ($inicio->lt(now()->subMinutes(5))) {
            throw new RuntimeException('Elige una fecha y hora que no haya pasado.');
        }

        return $inicio;
    }

    /**
     * Crea la reunión en Google Calendar (con Meet) y la registra. Deja el evento en la línea de tiempo del chat
     * (si hay chat) y en el historial del caso (si hay caso).
     */
    public function crear(int $cuentaId, User $autor, string $titulo, CarbonInterface $inicio, int $minutos, ?string $instancia = null, ?string $jid = null, ?Caso $caso = null, ?string $invitado = null, ?string $descripcion = null): Reunion
    {
        $integracion = Integracion::google($cuentaId);
        if (! $integracion) {
            throw new RuntimeException('La cuenta no tiene Google conectado. El administrador puede conectarlo en Integraciones.');
        }

        $fin = $inicio->copy()->addMinutes($minutos);
        $evento = $this->google->crearReunion($integracion, $titulo, $inicio, $fin, $descripcion, array_filter([$invitado]), self::ZONA);

        $reunion = Reunion::create([
            'id_cuenta' => $cuentaId,
            'id_usuario' => $autor->id,
            'id_caso' => $caso?->id,
            'instancia' => $instancia,
            'jid' => $jid,
            'titulo' => $titulo,
            // La base guarda en la zona de la app (UTC): sin convertir, 15:00 de Lima quedaría como 15:00 UTC.
            'inicio' => $inicio->copy()->setTimezone(config('app.timezone')),
            'fin' => $fin->copy()->setTimezone(config('app.timezone')),
            'enlace' => $evento['enlace'],
            'enlace_calendario' => $evento['enlaceCalendario'],
            'evento_id' => $evento['id'],
        ])->load('usuario');

        $texto = "Reunión «{$titulo}» el ".self::fechaLarga($inicio).($reunion->enlace ? "\n{$reunion->enlace}" : '');
        if ($instancia && $jid) {
            // La nota de la línea de tiempo del chat va como relación, para que el chat la muestre al instante.
            $reunion->setRelation('notaChat', ChatEquipo::evento($instancia, $jid, $autor, 'reunion', $texto));
        }
        if ($caso) {
            app(Crm::class)->evento($caso, $autor, 'reunion', $texto, ['reunion' => $reunion->id]);
        }

        return $reunion;
    }

    public const MENSAJE_CAMBIO = "Hola {nombre}, cambiamos la fecha de nuestra reunión: ahora es el {fecha} a las {hora}. El enlace es el mismo:\n{enlace}";

    /**
     * Cambia la fecha/hora (y duración) de una reunión: mueve el evento en Google Calendar, lo registra en el chat y
     * en el caso y, si se pide, avisa al cliente por WhatsApp. Devuelve un aviso si el mensaje no salió.
     */
    public function reprogramar(Reunion $reunion, User $autor, CarbonInterface $inicio, int $minutos, bool $avisar, ?string $mensaje = null): ?string
    {
        $integracion = Integracion::google($reunion->id_cuenta);
        if (! $integracion) {
            throw new RuntimeException('La cuenta no tiene Google conectado. El administrador puede conectarlo en Integraciones.');
        }
        if (! $reunion->evento_id) {
            throw new RuntimeException('Esta reunión no tiene evento en Google Calendar.');
        }

        $fin = $inicio->copy()->addMinutes($minutos);
        $this->google->moverReunion($integracion, $reunion->evento_id, $inicio, $fin, self::ZONA);

        $antes = self::fechaLarga($reunion->inicio);
        $reunion->update([
            'inicio' => $inicio->copy()->setTimezone(config('app.timezone')),
            'fin' => $fin->copy()->setTimezone(config('app.timezone')),
        ]);

        $texto = "Reunión «{$reunion->titulo}» cambiada: del {$antes} al ".self::fechaLarga($inicio);
        if ($reunion->instancia && $reunion->jid) {
            $reunion->setRelation('notaChat', ChatEquipo::evento($reunion->instancia, $reunion->jid, $autor, 'reunion', $texto));
        }
        $caso = $reunion->id_caso ? Caso::with(['contacto', 'etapa', 'embudo', 'asignado'])->find($reunion->id_caso) : null;
        if ($caso) {
            app(Crm::class)->evento($caso, $autor, 'reunion', $texto, ['reunion' => $reunion->id]);
        }

        if (! $avisar || ! $reunion->instancia || ! $reunion->jid) {
            return null;
        }
        try {
            $this->enviar($reunion, self::componer(trim((string) $mensaje) !== '' ? $mensaje : self::MENSAJE_CAMBIO, $reunion, $caso, $this->nombreDe($reunion, $caso)));
        } catch (\Throwable $e) {
            return 'La fecha se cambió, pero no se pudo avisar al cliente: '.$e->getMessage();
        }

        return null;
    }

    /** Nombre del contacto del chat (para {nombre} cuando la reunión no es de un caso). */
    private function nombreDe(Reunion $reunion, ?Caso $caso): ?string
    {
        if ($caso) {
            return null; // lo pone EnviarMensajeEtapa::componer
        }

        return \App\Models\Contacto::where('id_cuenta', $reunion->id_cuenta)->where('jid', $reunion->jid)->value('nombre');
    }

    /** Envía el texto (con el enlace) al chat de la reunión y la marca como enviada. Devuelve el mensaje normalizado. */
    public function enviar(Reunion $reunion, string $texto): ?array
    {
        if (! $reunion->instancia || ! $reunion->jid) {
            throw new RuntimeException('La reunión no tiene un chat al que enviar el enlace.');
        }

        $respuesta = $this->api->send($reunion->instancia, 'sendText', ['number' => $reunion->jid, 'text' => $texto]);
        $reunion->update(['enviado_en' => now()]);

        return ChatMensaje::desde($respuesta);
    }

    /** Mensaje de una etapa con las variables del caso y de la reunión: {fecha} {hora} {enlace} {titulo}. */
    public static function componer(string $plantilla, Reunion $reunion, ?Caso $caso = null, ?string $nombre = null): string
    {
        $inicio = $reunion->inicio->copy()->setTimezone(self::ZONA)->locale('es');
        $primerNombre = trim((string) $nombre) !== '' ? explode(' ', trim($nombre))[0] : '';
        // Sin caso, {nombre} es el del contacto del chat (o nada: "Hola , …" se limpia abajo).
        $plantilla = $caso ? $plantilla : str_replace(['Hola {nombre},', '{nombre}'], [$primerNombre !== '' ? "Hola {$primerNombre}," : 'Hola,', $primerNombre], $plantilla);
        $texto = strtr($plantilla, [
            '{fecha}' => $inicio->isoFormat('dddd D [de] MMMM'),
            '{hora}' => $inicio->isoFormat('h:mm a'),
            '{enlace}' => (string) $reunion->enlace,
            '{titulo}' => $reunion->titulo,
        ]);

        return $caso ? \App\Jobs\EnviarMensajeEtapa::componer($texto, $caso) : trim($texto);
    }

    public static function fechaLarga(CarbonInterface $inicio): string
    {
        return $inicio->copy()->setTimezone(self::ZONA)->locale('es')->isoFormat('dddd D [de] MMMM, h:mm a');
    }
}
