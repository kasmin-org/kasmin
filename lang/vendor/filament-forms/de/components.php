<?php

// Glossary: "Anlegen" instead of "Erstellen" also where a choice field creates a new option.
return [
    'select' => [
        'actions' => [
            'create_option' => [
                'label' => 'Anlegen',
                'modal' => [
                    'heading' => 'Anlegen',
                    'actions' => [
                        'create' => ['label' => 'Anlegen'],
                        'create_another' => ['label' => 'Anlegen & weiteren Eintrag anlegen'],
                    ],
                ],
            ],
        ],
    ],
];
