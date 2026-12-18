<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Área de trabajo de una cuenta (Soporte, Ventas…) con sus permisos (ver App\Support\Permisos).
 */
class Rol extends Model
{
    use HasFactory;

    protected $table = 'roles';

    // La tabla roles no tiene created_at/updated_at.
    public $timestamps = false;

    protected $fillable = [
        'id_cuenta',
        'nombre',
        'descripcion',
        'slug',
        'permisos',
        'estado',
    ];

    protected $casts = [
        'permisos' => 'array',
    ];

    public function usuarios(): HasMany
    {
        return $this->hasMany(User::class, 'id_rol');
    }
}
