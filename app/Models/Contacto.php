<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Contacto extends Model
{
    protected $table = 'contactos';

    protected $fillable = ['id_cuenta', 'jid', 'telefono', 'nombre', 'correo', 'ultimo_mensaje_en', 'nombre_editado_en', 'recordatorios_baja_en'];

    protected $casts = ['ultimo_mensaje_en' => 'datetime', 'nombre_editado_en' => 'datetime', 'recordatorios_baja_en' => 'datetime'];

    public function casos(): HasMany
    {
        return $this->hasMany(Caso::class, 'id_contacto');
    }

    /** Nombre para mostrar: nombre, o el teléfono, o el jid. */
    public function etiqueta(): string
    {
        return $this->nombre ?: ($this->telefono ? '+'.$this->telefono : explode('@', $this->jid)[0]);
    }
}
