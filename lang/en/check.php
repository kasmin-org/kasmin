<?php

// What is said at a field while somebody types (resources/js/code-field.js, password-fields.js).
return [
    'code' => [
        'incomplete' => 'The code has six characters, e.g. K7M-2QX.',
        'not_found' => 'There is no clear code in the text you pasted. Please copy only the six characters, e.g. K7M-2QX.',
        'hint' => 'Six characters, e.g. K7M-2QX. Capitals and the hyphen do not matter.',
    ],
    'password' => [
        'missing' => ':count more characters', 'missing_one' => '1 more character',
        'long_enough' => 'Long enough',
        'too_short' => 'The password is too short:',
        'too_long' => 'The password is too long: at most :max characters.',
        'needed' => 'Please enter a password.',
        'same' => 'Both passwords are the same',
        'different' => 'The two passwords are not the same.',
        'repeat' => 'Please repeat the password.',
    ],
];
