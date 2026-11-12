<?php

/*
| Mensajes de validación de las reglas que usan nuestros form requests (P1-03, D9; cierra
| TD-018). Mismas claves que lang/en/validation.php.
*/

return [
    'email' => 'El campo :attribute debe ser una dirección de correo válida.',
    'in' => 'El valor seleccionado en :attribute no es válido.',
    'integer' => 'El campo :attribute debe ser un número entero.',
    'max' => [
        'array' => 'El campo :attribute no debe tener más de :max elementos.',
        'file' => 'El campo :attribute no debe superar los :max kilobytes.',
        'numeric' => 'El campo :attribute no debe ser mayor que :max.',
        'string' => 'El campo :attribute no debe tener más de :max caracteres.',
    ],
    'min' => [
        'array' => 'El campo :attribute debe tener al menos :min elementos.',
        'file' => 'El campo :attribute debe tener al menos :min kilobytes.',
        'numeric' => 'El campo :attribute debe ser al menos :min.',
        'string' => 'El campo :attribute debe tener al menos :min caracteres.',
    ],
    'prohibited' => 'El campo :attribute no está permitido.',
    'regex' => 'El formato del campo :attribute no es válido.',
    'required' => 'El campo :attribute es obligatorio.',
    'string' => 'El campo :attribute debe ser texto.',

    'attributes' => [
        'email' => 'correo electrónico',
        'code' => 'código',
        'name' => 'nombre',
        'locale' => 'idioma',
        'role' => 'rol',
        'status' => 'estado',
        'platformRole' => 'rol de plataforma',
        'platform_role' => 'rol de plataforma',
        'defaultLocale' => 'idioma predeterminado',
        'defaultCurrency' => 'moneda predeterminada',
        'token' => 'token de invitación',
        'cursor' => 'cursor',
        'limit' => 'límite',
    ],
];
