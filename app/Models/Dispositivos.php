<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Dispositivos extends Model
{
    use HasFactory;


    protected $fillable = [
        "instancia",
        "id_usuario",
        "estado",
        "estado_conexion",
        "numero",
        "nombre_perfil",
        "foto",
        "conectado_en",
        "vinculado_en",
        "updated_at",
        "created_at",
    ];

    protected $casts = [
        "conectado_en" => "datetime",
        "vinculado_en" => "datetime",
    ];
}
