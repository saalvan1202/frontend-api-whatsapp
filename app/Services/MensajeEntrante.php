<?php

namespace App\Services;

use App\Models\ChatLectura;
use App\Models\Dispositivos;
use App\Support\ChatEquipo;
use App\Support\ChatEventos;
use App\Support\ChatMensaje;
use App\Support\Contactos;
use App\Support\MensajesIa;
use App\Support\UsoWhatsapp;
use Illuminate\Support\Facades\Cache;

/**
 * Lo que pasa con cada mensaje nuevo de un chat (recibido o enviado), venga de WhatsApp (webhook de Evolution) o de
 * Instagram (webhook de Meta, ya convertido a la forma de Evolution): evento para el chat en vivo, no leídos, uso,
 * CRM (cola de entrada, avance de etapa, automatizaciones), agente de IA y reapertura de chats resueltos.
 */
class MensajeEntrante
{
    public function procesar(Dispositivos $dispositivo, array $raw): void
    {
        $instancia = $dispositivo->instancia;

        // La API cambia el jid "@lid" por el número: se devuelve al jid de la lista de chats y se guarda el contacto.
        $mensaje = ChatMensaje::desde(Contactos::normalizarMensaje($dispositivo, $raw));
        if (! $mensaje) {
            return;
        }

        ChatEventos::agregar($instancia, ['tipo' => 'mensaje', 'mensaje' => MensajesIa::marcarEnVivo($instancia, $mensaje)]);
        UsoWhatsapp::registrar($instancia, $mensaje, $dispositivo->vinculado_en);
        $this->contarSinVer($instancia, $mensaje);
        // CRM: con el caso ya en un embudo, la IA sigue la conversación (cliente y respuestas) para moverlo de etapa.
        app(AvanceIa::class)->alMensaje($dispositivo, $mensaje);
        // Agente de IA del número: programa la respuesta al cliente, o se aparta si escribió una persona del equipo.
        app(AgenteIa::class)->alMensaje($dispositivo, $mensaje);

        // Si el cliente vuelve a escribir en un chat resuelto, se reabre con la misma persona.
        if (! $mensaje['deMi'] && $mensaje['tipo'] !== 'reaccion' && $mensaje['jid'] && $mensaje['jid'] !== 'status@broadcast') {
            ChatEquipo::reabrirSiResuelto($instancia, $mensaje['jid']);
            // CRM: etapas que pasan a otra cuando el cliente responde.
            app(AvanceAutomatico::class)->alResponder($dispositivo, $mensaje);
            // CRM: conversación nueva → cola de entrada; se clasifica en segundo plano.
            app(EntradaCrm::class)->alRecibir($dispositivo, $mensaje);
        }
    }

    /**
     * Mensajes sin ver (los cuenta Hilead; el número de la API no baja al leer en el celular): uno recibido suma 1 y
     * una respuesta nuestra (desde Hilead o el celular) lo deja en 0. El webhook puede repetir un mensaje.
     */
    private function contarSinVer(string $instancia, array $m): void
    {
        $jid = $m['jid'] ?? null;
        if (! $jid || $jid === 'status@broadcast' || empty($m['id']) || ($m['tipo'] ?? null) === 'reaccion') {
            return;
        }
        if (! Cache::add("lectura:visto:{$instancia}:{$m['id']}", 1, now()->addHours(6))) {
            return;
        }
        if (! empty($m['deMi'])) {
            ChatLectura::respondido($instancia, $jid);

            return;
        }
        // Mensajes viejos que la API reenvía al sincronizar no cuentan.
        if (! empty($m['hora']) && $m['hora'] < now()->subHours(6)->timestamp) {
            return;
        }
        ChatLectura::recibido($instancia, $jid);
    }
}
