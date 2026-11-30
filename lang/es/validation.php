<?php

return [
    'email' => 'El campo :attribute debe ser una dirección de correo válida.',
    'min' => [
        'string' => 'El campo :attribute debe tener al menos :min caracteres.',
    ],
    'password' => [
        'letters' => 'El campo :attribute debe contener al menos una letra.',
        'mixed' => 'El campo :attribute debe contener al menos una letra mayúscula y una minúscula.',
        'numbers' => 'El campo :attribute debe contener al menos un número.',
        'symbols' => 'El campo :attribute debe contener al menos un símbolo.',
        'uncompromised' => 'La :attribute proporcionada aparece en una filtración de datos. Elija una diferente.',
    ],
    'required' => 'El campo :attribute es obligatorio.',
    'required_with' => 'El campo :attribute es obligatorio cuando :values está presente.',
    'same' => 'El campo :attribute debe coincidir con :other.',
    'unique' => 'El valor del campo :attribute ya está en uso.',

    'custom' => [
        'password' => [
            'min' => 'La contraseña debe tener al menos 8 caracteres.',
        ],
    ],

    'attributes' => [
        'name' => 'Nombre completo',
        'email' => 'Correo electrónico',
        'role' => 'Rol',
        'password' => 'Contraseña inicial',
        'password_confirmation' => 'Confirmar contraseña',
    ],
];
