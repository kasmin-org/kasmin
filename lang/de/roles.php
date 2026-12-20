<?php

return [
    'role' => 'Rolle', 'roles' => 'Rollen', 'assign' => 'Rolle zuweisen', 'from' => 'Von', 'until' => 'Bis', 'is_admin' => 'Zugang zur Verwaltung', 'admin_short' => 'Verwaltung', 'permissions' => 'Rechte', 'none' => 'Kein Zugriff', 'everything' => 'Alles',
    'levels' => ['view' => 'Ansehen', 'edit' => 'Bearbeiten'],
    'areas' => ['people' => 'Personen und Gruppen', 'events' => 'Veranstaltungen und Teilnehmende', 'forms' => 'Formulare', 'finance' => 'Finanzen', 'mailings' => 'Aussendungen und Mailprotokoll', 'mail_settings' => 'Mailkonten und Absender', 'automations' => 'Automatisierungen', 'settings' => 'Einstellungen', 'privacy' => 'Datenschutz und Einwilligungen', 'health' => 'Gesundheitsdaten', 'audit' => 'Protokoll'],
    'audit_scope' => 'Protokoll: Kategorien', 'audit_scopes' => ['all' => 'Alle Kategorien', 'selected' => 'Ausgewählte Kategorien'],
    'audit_categories' => 'Kategorien des Protokolls', 'audit_scope_hint' => 'Einträge der anderen Kategorien sieht die Rolle nicht – weder im Protokoll noch in seinen Exporten oder über REST/MCP. Administrator:innen sehen immer alle.',
    'contact_protected' => 'Nur Administratorinnen und Administratoren können die E-Mail-Adresse einer Person mit Verwaltungsrolle ändern.', 'only_administrators' => 'Nur Administratorinnen und Administratoren können Rollen zuweisen.', 'last_administrator' => 'Die letzte Administration kann nicht entfernt werden.',
    'one_administrator' => 'Es gibt nur eine Administratorin oder einen Administrator. Bitte eine zweite Person ernennen, damit die Organisation nicht von einer Person abhängt.',
    'scope' => 'Gilt für', 'scopes' => ['all' => 'Alles', 'own' => 'Nur eigene Veranstaltungen'], 'scope_hint' => 'Eigene Veranstaltungen: an denen die Person im Team teilnimmt (vom Team bestätigt) oder denen sie zugeordnet wurde, noch einige Zeit nach dem Ende: die Zahl der Tage steht unter Administration → Organisation (Vorgabe 180). Alle anderen Bereiche sind gesperrt.', 'event_hint' => 'Leer = Veranstaltungen, an denen die Person im Team teilnimmt.',
];
