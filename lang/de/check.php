<?php

// Was an einem Feld steht, sobald man es verlässt oder während man tippt (resources/js/field-check.js, field-check-admin.js, code-field.js, password-fields.js).
return [
    'phone' => 'Bitte nur Ziffern, Leerzeichen und die Zeichen / ( ) - . verwenden, höchstens 40; ein + nur ganz am Anfang. Beispiel: +43 664 123 45 67',
    'iban' => 'Diese IBAN kann nicht stimmen. Bitte vergleichen Sie sie Zeichen für Zeichen mit der Karte oder dem Kontoauszug.',
    'bic' => 'Ein BIC hat 8 oder 11 Zeichen, z. B. GIBAATWWXXX.',
    'url' => 'Bitte die ganze Webadresse angeben, mit https:// am Anfang, z. B. https://www.example.org.',
    'not_below' => 'Dieser Wert darf nicht kleiner sein als „:first“.',
    'not_before' => 'Dieser Tag darf nicht vor „:first“ liegen.',
    'time' => 'Bitte eine Uhrzeit angeben, z. B. 07:30.',
    'times' => 'Bitte eine oder mehrere Uhrzeiten angeben, durch Kommas getrennt, z. B. 07:00, 18:30.',
    'days' => 'Bitte eine oder mehrere Zahlen angeben, durch Kommas getrennt, z. B. 7, 21.',
    'postal_code' => 'Eine Postleitzahl hat nur Buchstaben, Ziffern, Leerzeichen und Bindestriche.',
    'port' => 'Der Port ist eine Zahl von 1 bis 65535, z. B. 587.',
    'format' => 'Das hat nicht die erwartete Form.',
    'code' => [
        'incomplete' => 'Der Code hat sechs Zeichen, z. B. K7M-2QX.',
        'not_found' => 'Im eingefügten Text steht kein eindeutiger Code. Kopieren Sie nur die sechs Zeichen, z. B. K7M-2QX.',
        'hint' => 'Sechs Zeichen, z. B. K7M-2QX. Großschreibung und Bindestrich sind egal.',
    ],
    'password' => [
        'missing' => 'noch :count Zeichen', 'missing_one' => 'noch 1 Zeichen',
        'long_enough' => 'Lang genug',
        'too_short' => 'Das Passwort ist zu kurz:',
        'too_long' => 'Das Passwort ist zu lang: höchstens :max Zeichen.',
        'needed' => 'Bitte geben Sie ein Passwort ein.',
        'same' => 'Beide Passwörter sind gleich',
        'different' => 'Die beiden Passwörter sind nicht gleich.',
        'repeat' => 'Bitte wiederholen Sie das Passwort.',
    ],
];
