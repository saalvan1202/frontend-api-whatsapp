<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CasoEvento extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'caso_eventos';

    protected $fillable = ['id_caso', 'id_usuario', 'tipo', 'texto', 'datos'];

    protected $casts = ['datos' => 'array'];

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_usuario');
    }
}
