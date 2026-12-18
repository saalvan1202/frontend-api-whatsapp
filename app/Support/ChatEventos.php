<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;

/**
 * Cola corta de eventos de chat por instancia, guardada en caché.
 * El webhook agrega eventos (mensaje nuevo, cambio de estado de entrega) y el navegador
 * los pide cada pocos segundos con el último `seq` que ya tiene.
 */
class ChatEventos
{
    private const MAX = 300;          // Eventos que se conservan por instancia.

    private const TTL = 60 * 60 * 6;  // 6 horas.

    public static function agregar(string $instancia, array $evento): void
    {
        Cache::lock("chat:lock:{$instancia}", 5)->block(3, function () use ($instancia, $evento) {
            $seq = (int) Cache::get(self::seqKey($instancia), 0) + 1;
            $eventos = Cache::get(self::key($instancia), []);
            $eventos[] = ['seq' => $seq] + $evento;

            Cache::put(self::key($instancia), array_slice($eventos, -self::MAX), self::TTL);
            Cache::put(self::seqKey($instancia), $seq, self::TTL);
        });
    }

    /**
     * Eventos posteriores a `$desde`. Si el navegador se quedó muy atrás (se perdieron eventos),
     * `reiniciar` le indica que vuelva a cargar la lista.
     *
     * @return array{seq: int, eventos: array, reiniciar: bool}
     */
    public static function desde(string $instancia, int $desde): array
    {
        $seq = self::seq($instancia);
        $eventos = Cache::get(self::key($instancia), []);
        $primero = $eventos[0]['seq'] ?? ($seq + 1);

        return [
            'seq' => $seq,
            'eventos' => array_values(array_filter($eventos, fn ($e) => $e['seq'] > $desde)),
            'reiniciar' => $desde > 0 && ($desde > $seq || $desde < $primero - 1),
        ];
    }

    public static function seq(string $instancia): int
    {
        return (int) Cache::get(self::seqKey($instancia), 0);
    }

    private static function key(string $instancia): string
    {
        return "chat:eventos:{$instancia}";
    }

    private static function seqKey(string $instancia): string
    {
        return "chat:seq:{$instancia}";
    }
}
