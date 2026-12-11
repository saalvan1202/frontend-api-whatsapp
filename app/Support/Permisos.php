<?php

namespace App\Support;

/**
 * Permisos que se pueden dar a un área. El administrador de la cuenta los tiene todos.
 * Ver y responder un chat derivado, y dejar notas internas, no requieren permiso.
 */
class Permisos
{
    public const LISTA = [
        'chats.todos' => ['Ver todos los chats', 'Ve todos los chats de sus números, no solo los que le derivan.'],
        'chats.responder' => ['Responder mensajes', 'Puede enviar mensajes. Sin este permiso solo lee.'],
        'chats.derivar' => ['Derivar chats', 'Puede pasar un chat a otra persona del equipo.'],
        'chats.resolver' => ['Resolver chats', 'Puede marcar como resueltos los chats que atiende.'],
        'contactos.ver' => ['Ver contactos', 'Ve la lista de contactos y puede iniciar chats nuevos.'],
        'estados.ver' => ['Ver estados', 'Ve los estados que publican los contactos.'],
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
