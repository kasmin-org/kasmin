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
    // Rollen über Gruppen (V17)
    'group_hint' => 'Alle, die Mitglied dieser Gruppe sind, haben die Rolle, solange sie Mitglied sind. Die Rolle Administrator:in wird nie einer Gruppe gegeben.',
    'group_description' => 'Alle in dieser Gruppe haben diese Rollen, solange sie Mitglied sind; wer die Gruppe verlässt, verliert sie sofort. Nur Administrator:innen vergeben und entziehen sie, und nur sie nehmen Mitglieder auf oder entfernen sie.',
    'group_no_administrator' => 'Die Rolle Administrator:in lässt sich keiner Gruppe geben: Administrator:innen werden immer der Person zugewiesen.',
    'group_manual_only' => 'Rollen lassen sich nur Gruppen geben, die von Hand gepflegt werden – nicht Gruppen nach Regeln oder aus einer Veranstaltung.',
    'group_no_waitlist' => 'Eine Gruppe mit Warteliste kann keine Rollen haben: Wer einen Platz annimmt, bekäme die Rolle ohne Entscheidung einer Administratorin oder eines Administrators.',
    'group_event_own_only' => 'Eine Veranstaltung lässt sich nur bei Rollen wählen, die für die eigenen Veranstaltungen gelten.',
    'group_role_exists' => 'Die Gruppe hat diese Rolle schon.', 'group_role_missing' => 'Rolle oder Gruppe nicht gefunden.',
    'group_keeps_manual' => 'Diese Gruppe hat Rollen und bleibt deshalb von Hand gepflegt. Um die Art zu ändern, zuerst ihre Rollen entfernen.',
    'group_keeps_no_waitlist' => 'Diese Gruppe hat Rollen und kann deshalb keine Warteliste haben.',
    'group_members_protected' => 'Diese Gruppe gibt ihren Mitgliedern Rollen: Nur Administrator:innen können Mitglieder aufnehmen oder entfernen.',
    'via_groups' => 'Über Gruppen: :roles', 'group_role' => 'Rolle der Gruppe', 'group_roles' => 'Rollen der Gruppe',
];
