<?php

return [
    'timeline' => 'Verlauf', 'timeline_type' => 'Anzeigen', 'timeline_all' => 'Alles', 'timeline_types' => ['registration' => 'Anmeldungen', 'group' => 'Gruppen', 'mail' => 'Mails', 'finance' => 'Rechnungen und Zahlungen', 'form' => 'Formulare', 'login' => 'Zugänge', 'data' => 'Datenänderungen'], 'timeline_joined' => 'Zu :group hinzugefügt (:source)', 'timeline_left' => ':group verlassen', 'timeline_paid' => ':amount bezahlt für :number', 'login_link' => 'Anmeldelink senden', 'login_link_sent' => 'Anmeldelink gesendet.',
    'duplicates' => 'Doppelte Einträge', 'no_duplicates' => 'Keine wahrscheinlichen Doppelten.', 'merge' => 'Zusammenführen', 'different' => 'Verschiedene Personen', 'keep' => 'Diesen Eintrag behalten', 'merged' => 'Zusammengeführt.',
    'merge_hint' => 'Alles vom anderen Eintrag wechselt zum behaltenen: Erziehungsberechtigte und Kinder, Notfallkontakte, Anmeldungen, Rechnungen, Mails, Formulare. Das kann nicht rückgängig gemacht werden.',
    'merge_roles' => 'Der andere Eintrag hat Verwaltungsrollen. Bitte zuerst entfernen, damit ein Zusammenführen nie mehr Rechte gibt.', 'merge_invoiced' => 'Beide Einträge haben eine verrechnete Anmeldung zur selben Veranstaltung. Bitte zuerst eine stornieren.',
    'reasons' => ['name_birth' => 'Gleicher Name und gleiches Geburtsdatum', 'name' => 'Gleicher Name', 'sound_birth' => 'Ähnlicher Name, gleiches Geburtsdatum', 'mail' => 'Gleiche E-Mail-Adresse, ähnlicher Vorname'],
    'children_switch' => [
        'title' => 'Kinder und Erziehungsberechtigte', 'use' => 'Kinder und Erziehungsberechtigte verwenden',
        'intro' => 'Für Vereine mit Kindern: Erziehungsberechtigte melden ihre Kinder an, zahlen für sie und sehen sie im Portal; Geschwister bekommen den Geschwisterrabatt.',
        'use_hint' => 'Aus ist Kasmin eine normale Vereinsverwaltung: keine Erziehungsberechtigten und keine Kinder im Portal, kein Geschwisterrabatt, keine Einstellungen und Automationen für Kinder; Listen zeigen die Daten der Person selbst. Ausschalten geht nur, solange niemand Erziehungsberechtigte hat.',
        'has_links' => '{1} Eine Person hat noch eine erziehungsberechtigte Person. Beenden Sie diese Erziehungsberechtigung zuerst.|[2,*] Es gibt noch :count Verknüpfungen Kind – Erziehungsberechtigte. Beenden Sie sie zuerst (Personenseite oder REST/MCP).',
        'off' => 'Kinder und Erziehungsberechtigte werden nicht verwendet (globale Einstellungen).',
    ],
    'guardianship' => [
        'self' => 'Eine Person kann nicht ihre eigene erziehungsberechtigte Person sein.', 'too_old' => 'Die Person ist zu alt für Erziehungsberechtigte.',
        'circle' => 'Diese Person ist ein Kind der Person.', 'full' => 'Das Kind hat schon :max Erziehungsberechtigte, die Höchstzahl (Administration → Organisation).',
        'add' => 'Erziehungsberechtigte Person hinzufügen', 'add_child' => 'Kind hinzufügen', 'end' => 'Erziehungsberechtigung beenden', 'end_hint' => 'Endet heute. Beide bleiben als Personen erhalten; hat diese Person für das Kind gezahlt, zahlt die nächste.',
        'none' => 'Keine Erziehungsberechtigten.', 'no_children' => 'Keine Kinder.',
    ],
    'payer' => ['label' => 'Zahlt', 'make' => 'Zahlt ab jetzt', 'not_a_guardian' => 'Nur eine erziehungsberechtigte Person des Kindes kann für es zahlen.', 'credit_of' => 'Guthaben von'],
    'emergency' => ['add' => 'Notfallkontakt hinzufügen', 'none' => 'Keine weiteren Notfallkontakte.', 'hint' => 'Die Erziehungsberechtigten sind ohnehin Notfallkontakte ihrer Kinder. Weitere Kontakte gelten für die Person und für ihre Kinder.'],
    'revoke_links' => 'Links in Mails ungültig machen', 'revoke_links_hint' => 'Alle Links in bisherigen Mails an diese Person werden ungültig (z. B. wenn eine Mail weitergeleitet wurde). Die Person kann sich jederzeit neu anmelden.',
];
