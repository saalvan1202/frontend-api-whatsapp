<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Una persona inscrita a un evento en una fecha. origen: bot | manual | admin. */
class AgenteInscripcion extends Model
{
    protected $table = 'agente_inscripciones';

    protected $fillable = ['id_evento', 'fecha', 'id_contacto', 'nombre', 'telefono', 'origen'];

    protected $casts = ['fecha' => 'date:Y-m-d'];

    public function evento(): BelongsTo
    {
        return $this->belongsTo(AgenteEvento::class, 'id_evento');
    }

    public function contacto(): BelongsTo
    {
        return $this->belongsTo(Contacto::class, 'id_contacto');
    }

    public function resumen(): array
    {
        return [
            'id' => $this->id,
            'fecha' => $this->fecha?->toDateString(),
            'nombre' => $this->nombre,
            'telefono' => $this->telefono,
            'origen' => $this->origen,
            'creado' => $this->created_at?->toIso8601String(),
        ];
    }
}
