<?php

// G19 / B7 (glossary in docs/development/guidelines.md): "… anlegen" instead of "Erstellen", on the button and in the title.
// Only these texts of Filament's German file are replaced; the rest comes from the package.
return [
    'single' => [
        'label' => ':label anlegen',
        'modal' => [
            'heading' => ':label anlegen',
            'actions' => [
                'create' => ['label' => 'Anlegen'],
                'create_another' => ['label' => 'Anlegen & weiteren Eintrag anlegen'],
            ],
        ],
        'notifications' => [
            'created' => ['title' => 'Angelegt'],
        ],
    ],
];
