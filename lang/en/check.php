<?php

// What is said at a field once it is left, or while somebody types (resources/js/field-check.js, field-check-admin.js, code-field.js, password-fields.js).
return [
    'phone' => 'Please use only digits, spaces and the characters / ( ) - . , at most 40; a + only at the very beginning. Example: +43 664 123 45 67',
    'iban' => 'This IBAN cannot be right. Please compare it character by character with the card or the bank statement.',
    'bic' => 'A BIC has 8 or 11 characters, e.g. GIBAATWWXXX.',
    'url' => 'Please enter the whole web address, beginning with https://, e.g. https://www.example.org.',
    'not_below' => 'This value must not be smaller than “:first”.',
    'not_before' => 'This day must not be before “:first”.',
    'time' => 'Please enter a time, e.g. 07:30.',
    'times' => 'Please enter one or more times, separated by commas, e.g. 07:00, 18:30.',
    'days' => 'Please enter one or more numbers, separated by commas, e.g. 7, 21.',
    'postal_code' => 'A postal code has only letters, digits, spaces and hyphens.',
    'port' => 'The port is a number from 1 to 65535, e.g. 587.',
    'format' => 'This does not have the expected form.',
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
