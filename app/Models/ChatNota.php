<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Nota interna o evento de un chat (nota | derivado | resuelto | reabierto | reunion). El cliente no la ve.
 */
class ChatNota extends Model
{
    protected $table = 'chat_notas';

    protected $fillable = ['instancia', 'jid', 'id_usuario', 'tipo', 'texto'];

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_usuario');
    }

    /** Mismo formato que los mensajes para mezclarla en la conversación (tipo "nota"). */
    public function resumen(): array
    {
        return [
            'id' => 'nota-' . $this->id,
            'jid' => $this->jid,
            'tipo' => 'nota',
            'evento' => $this->tipo,
            'texto' => $this->texto,
            'autor' => $this->usuario?->nombreCompleto() ?? 'Sistema',
            'hora' => $this->created_at?->timestamp,
            'deMi' => false,
        ];
    }
}
