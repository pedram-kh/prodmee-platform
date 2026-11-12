<?php

/*
| Validation messages for the rules our form requests use (P1-03, D9; closes TD-018). Laravel
| merges these over its own English file; other rules keep the framework's text. Every key here
| has a Spanish twin in lang/es/validation.php (TranslationsTest, ValidationMessagesTest).
*/

return [
    'email' => 'The :attribute field must be a valid email address.',
    'in' => 'The selected :attribute is invalid.',
    'integer' => 'The :attribute field must be an integer.',
    'max' => [
        'array' => 'The :attribute field must not have more than :max items.',
        'file' => 'The :attribute field must not be greater than :max kilobytes.',
        'numeric' => 'The :attribute field must not be greater than :max.',
        'string' => 'The :attribute field must not be greater than :max characters.',
    ],
    'min' => [
        'array' => 'The :attribute field must have at least :min items.',
        'file' => 'The :attribute field must be at least :min kilobytes.',
        'numeric' => 'The :attribute field must be at least :min.',
        'string' => 'The :attribute field must be at least :min characters.',
    ],
    'prohibited' => 'The :attribute field is prohibited.',
    'regex' => 'The :attribute field format is invalid.',
    'required' => 'The :attribute field is required.',
    'string' => 'The :attribute field must be a string.',

    'attributes' => [
        'email' => 'email',
        'code' => 'code',
        'name' => 'name',
        'locale' => 'language',
        'role' => 'role',
        'status' => 'status',
        'platformRole' => 'platform role',
        'platform_role' => 'platform role',
        'defaultLocale' => 'default language',
        'defaultCurrency' => 'default currency',
        'token' => 'invitation token',
        'cursor' => 'cursor',
        'limit' => 'limit',
    ],
];
