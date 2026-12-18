<?php

namespace App\Support;

/**
 * Permisos que se pueden dar a un área. El administrador de la cuenta los tiene todos.
 * Ver y responder un chat derivado, y dejar notas internas, no requieren permiso.
 * Tampoco el CRM de los casos propios: todo miembro ve el pipeline con los casos a su cargo y los trabaja
 * (mover de etapa, editar datos, notas). Por eso "crm.ver" es base y no se elige en el área.
 */
class Permisos
{
    public const BASE = ['crm.ver'];

    // Los tiene el coordinador de entrada (crm_ajustes.id_coordinador) además de los de su área.
    public const COORDINADOR = ['crm.todos', 'crm.gestionar'];

    public const LISTA = [
        'chats.todos' => ['Ver todos los chats', 'Ve todos los chats de sus números, no solo los que le derivan.'],
        'chats.responder' => ['Responder mensajes', 'Puede enviar mensajes. Sin este permiso solo lee.'],
        'chats.derivar' => ['Derivar chats', 'Puede pasar un chat a otra persona del equipo.'],
        'chats.resolver' => ['Resolver chats', 'Puede marcar como resueltos los chats que atiende.'],
        'contactos.ver' => ['Ver contactos', 'Ve el módulo Contactos (los de sus casos y chats si no ve todos los casos) y la lista para iniciar chats nuevos.'],
        'estados.ver' => ['Ver estados', 'Ve los estados que publican los contactos.'],
        'crm.todos' => ['Ver todos los casos', 'Ve los casos de todo el equipo y la cola de entrada, no solo los suyos.'],
        'crm.gestionar' => ['Gestionar casos', 'Crea casos, cambia el responsable y el embudo, trabaja la cola y mueve o edita casos que no son suyos. Sus propios casos los trabaja siempre.'],
        'embudos.configurar' => ['Configurar embudos', 'Crea y edita embudos, etapas y campos.'],
    ];

    public static function claves(): array
    {
        return array_keys(self::LISTA);
    }

    /** Para el frontend: [{ clave, nombre, descripcion }]. */
    public static function catalogo(): array
    {
        return collect(self::LISTA)
            ->map(fn ($p, $clave) => ['clave' => $clave, 'nombre' => $p[0], 'descripcion' => $p[1]])
            ->values()
            ->all();
    }
}
