<?php

return [
    'role' => 'Rolle', 'roles' => 'Rollen', 'assign' => 'Rolle zuweisen', 'from' => 'Von', 'until' => 'Bis', 'ends' => 'Gilt bis', 'no_end' => 'Die Rolle gilt, bis Sie sie entfernen oder ein Ende eintragen.', 'is_admin' => 'Zugang zur Verwaltung', 'admin_short' => 'Verwaltung', 'permissions' => 'Rechte', 'none' => 'Kein Zugriff', 'everything' => 'Alles',
    'levels' => ['view' => 'Ansehen', 'edit' => 'Bearbeiten'],
    'areas' => ['people' => 'Personen und Gruppen', 'events' => 'Veranstaltungen und Teilnehmende', 'forms' => 'Formulare', 'finance' => 'Finanzen', 'mailings' => 'Aussendungen und Mailprotokoll', 'automations' => 'Automatisierungen', 'settings' => 'Einstellungen', 'privacy' => 'Datenschutz und Einwilligungen', 'health' => 'Gesundheitsdaten', 'audit' => 'Protokoll'],
    'audit_hint' => 'Die Rolle sieht die Einträge der Bereiche, die sie sehen darf: Wer Finanzen sieht, sieht deren Protokoll; „Anmeldung und Sicherheit“ sowie „Einstellungen und System“ gehören zu den Einstellungen. Eine Rolle nur für eigene Veranstaltungen sieht die Änderungen der Anmeldungen zu ihren Veranstaltungen. Administrator:innen sehen alles.',
    'contact_protected' => 'Nur Administratorinnen und Administratoren können die E-Mail-Adresse einer Person mit Verwaltungsrolle ändern.', 'only_administrators' => 'Nur Administratorinnen und Administratoren können Rollen zuweisen.', 'last_administrator' => 'Die letzte Administration kann nicht entfernt werden.',
    'one_administrator' => 'Es gibt nur eine Administratorin oder einen Administrator. Bitte eine zweite Person ernennen, damit die Organisation nicht von einer Person abhängt.',
    'scope' => 'Gilt für', 'scopes' => ['all' => 'Alles', 'own' => 'Nur eigene Veranstaltungen'], 'scope_hint' => 'Eigene Veranstaltungen: an denen die Person im Team teilnimmt (vom Team bestätigt) oder denen sie zugeordnet wurde, noch einige Zeit nach dem Ende: die Zahl der Tage steht unter Administration → Organisation (Vorgabe 180). Alle anderen Bereiche sind gesperrt.', 'event_hint' => 'Leer = Veranstaltungen, an denen die Person im Team teilnimmt.',
];
