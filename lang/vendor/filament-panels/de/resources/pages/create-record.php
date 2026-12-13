<?php

// G19 / B7: "… anlegen" instead of "Erstellen" (title, breadcrumb and buttons of the page that creates a record).
return [
    'title' => ':label anlegen',
    'breadcrumb' => 'Anlegen',
    'form' => [
        'actions' => [
            'create' => ['label' => 'Anlegen'],
            'create_another' => ['label' => 'Anlegen & weiteren Eintrag anlegen'],
        ],
    ],
    'notifications' => [
        'created' => ['title' => 'Angelegt'],
    ],
];
