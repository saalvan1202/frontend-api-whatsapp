<?php

namespace App\Support;

/**
 * Plantillas para crear un embudo rápido. Después se editan libremente.
 * Etapa: [nombre, color, tipo]. Campo: [clave, nombre, tipo, opciones?].
 */
class PlantillasEmbudo
{
    public const COLORES = ['gris', 'azul', 'celeste', 'verde', 'amarillo', 'naranja', 'rojo', 'morado', 'rosa', 'vino'];

    public const TIPOS_CAMPO = ['texto', 'numero', 'fecha', 'opcion'];

    public const LISTA = [
        'ventas' => [
            'nombre' => 'Ventas',
            'descripcion' => 'Desde el primer mensaje hasta el cierre de la venta.',
            'ia' => 'El cliente quiere comprar, cotizar o pide información de productos, servicios, planes o precios.',
            'palabras' => ['precio', 'precios', 'cotizacion', 'cotizar', 'comprar', 'costo', 'cuanto cuesta', 'planes'],
            'color' => 'verde',
            'etapas' => [
                ['Nuevo contacto', 'gris', 'abierta'],
                ['En atención', 'azul', 'abierta'],
                ['Propuesta enviada', 'amarillo', 'abierta'],
                ['Reunión', 'morado', 'abierta'],
                ['Negociación', 'naranja', 'abierta'],
                ['Ganado', 'verde', 'ganada'],
                ['Perdido', 'rojo', 'perdida'],
            ],
            'campos' => [
                ['producto', 'Producto o servicio', 'texto'],
                ['origen', 'Cómo nos conoció', 'opcion', ['Recomendación', 'Redes sociales', 'Google', 'Publicidad', 'Otro']],
            ],
        ],
        'soporte' => [
            'nombre' => 'Soporte',
            'descripcion' => 'Consultas y problemas de clientes hasta resolverlos.',
            'ia' => 'El cliente ya es cliente y tiene una duda de uso, un problema técnico o algo que no le funciona.',
            'palabras' => ['no funciona', 'error', 'ayuda', 'soporte', 'falla'],
            'color' => 'azul',
            'etapas' => [
                ['Recibido', 'gris', 'abierta'],
                ['En revisión', 'azul', 'abierta'],
                ['Esperando al cliente', 'amarillo', 'abierta'],
                ['Resuelto', 'verde', 'cerrada'],
            ],
            'campos' => [
                ['categoria', 'Categoría', 'opcion', ['Consulta', 'Problema técnico', 'Facturación', 'Otro']],
            ],
        ],
        'tickets' => [
            'nombre' => 'Tickets',
            'descripcion' => 'Reclamos y solicitudes con prioridad y seguimiento.',
            'ia' => 'El cliente hace un reclamo, una queja, pide un reembolso o reporta un problema con un pedido.',
            'palabras' => ['reclamo', 'queja', 'reembolso', 'devolucion', 'libro de reclamaciones'],
            'color' => 'naranja',
            'etapas' => [
                ['Abierto', 'gris', 'abierta'],
                ['Asignado', 'azul', 'abierta'],
                ['En progreso', 'morado', 'abierta'],
                ['En espera', 'amarillo', 'abierta'],
                ['Cerrado', 'verde', 'cerrada'],
                ['Rechazado', 'rojo', 'perdida'],
            ],
            'campos' => [
                ['tipo', 'Tipo', 'opcion', ['Reclamo', 'Solicitud', 'Incidencia', 'Sugerencia']],
                ['pedido', 'N.º de pedido', 'texto'],
            ],
        ],
    ];

    /** Para el frontend: [{clave, nombre, descripcion, etapas: [nombre...]}]. */
    public static function catalogo(): array
    {
        return collect(self::LISTA)->map(fn ($p, $clave) => [
            'clave' => $clave,
            'nombre' => $p['nombre'],
            'descripcion' => $p['descripcion'],
            'etapas' => array_column($p['etapas'], 0),
        ])->values()->all();
    }

    public static function etapas(string $clave): array
    {
        return array_map(fn ($e) => ['nombre' => $e[0], 'color' => $e[1], 'tipo' => $e[2]], self::LISTA[$clave]['etapas'] ?? []);
    }

    public static function campos(string $clave): array
    {
        return array_map(fn ($c) => ['clave' => $c[0], 'nombre' => $c[1], 'tipo' => $c[2], 'opciones' => $c[3] ?? []], self::LISTA[$clave]['campos'] ?? []);
    }
}
