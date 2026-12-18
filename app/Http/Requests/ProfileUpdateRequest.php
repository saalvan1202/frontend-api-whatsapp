<?php

namespace App\Http\Requests;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProfileUpdateRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\Rule|array|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'apellido_paterno' => ['nullable', 'string', 'max:255'],
            'apellido_materno' => ['nullable', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', Rule::unique(User::class)->ignore($this->user()->id)],
            // Avisos por WhatsApp (asignaciones). Los admins lo dieron al registrarse.
            'telefono' => ['nullable', 'string', 'max:25', function ($attr, $valor, $fail) {
                if (! \App\Services\WhatsappSistema::normalizar($valor)) {
                    $fail('Escribe un celular válido con código de país (ej: 51 999 999 999).');
                }
            }],
        ];
    }
}
