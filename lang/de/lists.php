<?php

return [
    'title' => 'Listen', 'list' => 'Liste', 'no' => 'Nr.', 'name' => 'Name', 'phone' => 'Telefon', 'email' => 'E-Mail', 'date' => 'Datum', 'turns' => 'Wird',
    'form' => 'Formular', 'field' => 'Feld', 'new_value' => 'Neuer Wert', 'outward' => 'Hinfahrt', 'return' => 'Rückfahrt', 'empty' => 'Keine Einträge.',
    'confidential' => 'Vertraulich', 'confidential_hint' => 'Vertraulich – Ansicht und Export werden protokolliert.', 'changed' => 'Seit der letzten Veranstaltung geändert', 'folder' => 'Lagermappe',
    'views' => 'Ansichten', 'view' => 'Ansicht', 'save_view' => 'Diese Ansicht speichern', 'share_view' => 'Für alle mit Zugriff auf diese Seite sichtbar', 'delete_view' => 'Ansicht löschen', 'view_saved' => 'Ansicht gespeichert.', 'export' => 'Export', 'too_many' => ':count Einträge sind für diesen Export zu viele (höchstens :limit). Bitte zuerst filtern.', 'age_at' => 'Alter am', 'event_status' => 'Status bei einer Veranstaltung',
    'titles' => [
        'groups' => 'Gruppen, Zimmer, Dienste', 'cars' => 'Anreise mit dem Auto', 'figures' => 'Kennzahlen für die Teambesprechung', 'participants' => 'Teilnehmende', 'attendance' => 'Anwesenheitsliste (zum Unterschreiben)', 'contacts' => 'Kontakte', 'bus' => 'Busliste', 'birthdays' => 'Geburtstage während der Veranstaltung', 'answers' => 'Antworten (z. B. T-Shirt-Größen)',
        'missing' => 'Fehlende Sicherheitsblätter', 'emergency' => 'Notfallkontakte', 'kitchen' => 'Küche', 'medical' => 'Medizinisches', 'medication' => 'Medikamente',
        'insurance' => 'Versicherung', 'swimmers' => 'Schwimmen', 'consents' => 'Einwilligungen', 'changes' => 'Änderungen seit der letzten Veranstaltung',
        'event_members' => 'Mitglieder für die Dauer der Veranstaltung', // V3: who became a member for the duration and who consented when
    ],
    'remind' => 'Erinnerung senden', 'remind_families' => 'Ausgewählte Familien erinnern', 'remind_confirm' => 'Den ausgewählten Familien eine Erinnerung senden?', 'reminded' => ':sent Erinnerungen gesendet, :skipped übersprungen (heute schon erinnert oder keine E-Mail-Adresse).',
    'total' => 'Gesamt', 'returning' => 'Schon dabei gewesen', 'new' => 'Neu',
    'custom_fields' => 'Stammdatenfelder als Spalten',
    // 0.48: the camp folder needs 256 MB (review 0.45 / 5)
    'folder_unavailable' => 'Nicht verfügbar: das PHP-Speicherlimit (memory_limit) ist :mb MB, nötig sind :needed MB',
    'folder_docs' => 'Warum?',
];
