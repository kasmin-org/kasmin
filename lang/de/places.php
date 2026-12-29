<?php

return [
    'use' => 'Postleitzahl und Ort vorschlagen',
    'use_hint' => 'Beim Eingeben einer Adresse ergänzt Kasmin den Ort zur Postleitzahl und umgekehrt – in Österreich, Deutschland, der Schweiz und Liechtenstein. Die Verzeichnisse liegen auf Ihrem Server; eingegebene Adressen gehen an niemanden.',
    'install_hint' => 'Kasmin ergänzt dann bei jeder Eingabe einer Adresse den Ort zur Postleitzahl und umgekehrt. Eingegebene Adressen gehen an niemanden.',
    'list' => 'Postleitzahlen und Orte',
    'count' => 'Vorschläge: :count. Mit den Pfeiltasten auswählen.',
    'filled' => 'Ort eingetragen: :city',
    'status' => [
        'label' => 'Verzeichnis der Postleitzahlen',
        'country' => ':country: Stand :date (:source).',
        'shipped' => ':country: Stand :date, kommt mit Kasmin-Updates (:source).',
        'failed' => 'Letzte Erneuerung am :time nicht möglich (:source): :error. Die vorhandenen Daten gelten weiter.',
    ],
];
