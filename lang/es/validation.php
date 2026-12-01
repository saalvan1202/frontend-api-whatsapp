<?php

// Mensajes de validación en español. Las reglas que no estén aquí usan el texto en inglés (fallback_locale).

return [
    'array' => 'El campo :attribute debe ser una lista.',
    'between' => [
        'numeric' => 'El campo :attribute debe estar entre :min y :max.',
        'string' => 'El campo :attribute debe tener entre :min y :max caracteres.',
        'array' => 'El campo :attribute debe tener entre :min y :max elementos.',
    ],
    'boolean' => 'El campo :attribute debe ser verdadero o falso.',
    'confirmed' => 'La confirmación de :attribute no coincide.',
    'exists' => 'El valor elegido en :attribute no es válido.',
    'file' => 'El campo :attribute debe ser un archivo.',
    'in' => 'El valor elegido en :attribute no es válido.',
    'integer' => 'El campo :attribute debe ser un número entero.',
    'mimes' => 'El campo :attribute debe ser un archivo de tipo: :values.',
    'regex' => 'El formato de :attribute no es válido.',
    'url' => 'El campo :attribute debe ser una URL válida.',
    'current_password' => 'La contraseña es incorrecta.',
    'email' => 'El campo :attribute debe ser un correo electrónico válido.',
    'lowercase' => 'El campo :attribute debe estar en minúsculas.',
    'max' => [
        'numeric' => 'El campo :attribute no debe ser mayor que :max.',
        'string' => 'El campo :attribute no debe tener más de :max caracteres.',
    ],
    'min' => [
        'numeric' => 'El campo :attribute debe ser al menos :min.',
        'string' => 'El campo :attribute debe tener al menos :min caracteres.',
    ],
    'password' => [
        'letters' => 'El campo :attribute debe contener al menos una letra.',
        'mixed' => 'El campo :attribute debe contener al menos una mayúscula y una minúscula.',
        'numbers' => 'El campo :attribute debe contener al menos un número.',
        'symbols' => 'El campo :attribute debe contener al menos un símbolo.',
        'uncompromised' => 'La :attribute indicada apareció en una filtración de datos. Elige otra.',
    ],
    'required' => 'El campo :attribute es obligatorio.',
    'string' => 'El campo :attribute debe ser texto.',
    'unique' => 'Este :attribute ya está en uso.',

    'attributes' => [
        'name' => 'nombre',
        'email' => 'correo electrónico',
        'apellido_paterno' => 'apellido paterno',
        'apellido_materno' => 'apellido materno',
        'password' => 'contraseña',
        'current_password' => 'contraseña actual',
        'password_confirmation' => 'confirmación de contraseña',
        'instanceName' => 'nombre de la instancia',
        'fuente' => 'fuente',
        'archivo' => 'archivo',
        'destinatarios' => 'números',
    ],
];
