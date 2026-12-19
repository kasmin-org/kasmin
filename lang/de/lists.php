<?php

return [
    'title' => 'Listen', 'list' => 'Liste', 'no' => 'Nr.', 'name' => 'Name', 'phone' => 'Telefon', 'email' => 'E-Mail', 'date' => 'Datum', 'turns' => 'Wird',
    'form' => 'Formular', 'field' => 'Feld', 'new_value' => 'Neuer Wert', 'outward' => 'Hinfahrt', 'return' => 'Rückfahrt', 'empty' => 'Keine Einträge.',
    'none' => 'Für diese Veranstaltung gibt es keine Liste, die Sie sehen dürfen.',
    'confidential' => 'Vertraulich', 'confidential_hint' => 'Vertraulich – Ansicht und Export werden protokolliert.', 'changed' => 'Seit der letzten Veranstaltung geändert', 'folder' => 'Mappe der Veranstaltung',
    // Teilnahmen in der Personenliste (N11)
    'past_events' => [
        'label' => 'Teilnahmen', 'series' => 'Reihe', 'all_series' => 'alle Reihen', 'kind' => 'Teilgenommen als', 'all_kinds' => 'Teilnahme oder Team', 'kinds' => ['participant' => 'Teilnahme', 'team' => 'Team'],
        'as' => ['participant' => 'als Teilnahme', 'team' => 'im Team'], 'min' => 'Teilnahmen mindestens', 'max' => 'Teilnahmen höchstens', 'at_least' => 'mindestens :count', 'at_most' => 'höchstens :count',
        'counted' => 'Gezählt werden vergangene Veranstaltungen:',
    ],
    'views' => 'Ansichten', 'view' => 'Ansicht', 'save_view' => 'Diese Ansicht speichern', 'share_view' => 'Für alle mit Zugriff auf diese Seite sichtbar', 'delete_view' => 'Ansicht löschen', 'view_saved' => 'Ansicht gespeichert.', 'export' => 'Export', 'too_many' => ':count Einträge sind für diesen Export zu viele (höchstens :limit). Bitte zuerst filtern.', 'age_at' => 'Alter am (leer: heute)', 'age_from' => 'Alter von', 'age_to' => 'Alter bis', 'age_on' => 'Alter am :date', 'event_status' => 'Status bei einer Veranstaltung',
    // N11: a list that is empty only because of its search or filters (ListTable)
    'nothing_fits' => 'Kein Eintrag passt zu Suche und Filtern', 'show_all' => 'Suche und Filter zurücksetzen',
    // N9c (G18): the button of the bulk actions names the selection; :count is filled in by the browser.
    'bulk_actions_for' => 'Aktionen für 1 :one|Aktionen für :count :many', 'bulk_record' => 'Eintrag', 'bulk_records' => 'Einträge', 'registration' => 'Anmeldung', 'registrations' => 'Anmeldungen',
    'titles' => [
        'groups' => 'Gruppen, Zimmer, Dienste', 'figures' => 'Kennzahlen für die Teambesprechung', 'participants' => 'Teilnehmende', 'attendance' => 'Anwesenheitsliste (zum Unterschreiben)', 'contacts' => 'Kontakte', 'bus' => 'Busliste', 'not_on_bus' => 'Nicht im Bus', 'birthdays' => 'Geburtstage während der Veranstaltung', 'answers' => 'Antworten (z. B. Anreise)',
        'missing' => 'Fehlende Formulare', 'emergency' => 'Notfallkontakte', 'kitchen' => 'Küche', 'medical' => 'Medizinisches', 'medication' => 'Medikamente',
        'insurance' => 'Versicherung', 'swimmers' => 'Schwimmen', 'consents' => 'Einwilligungen', 'changes' => 'Änderungen seit der letzten Veranstaltung',
        'event_members' => 'Mitglieder für die Dauer der Veranstaltung', // V3: who became a member for the duration and who consented when
    ],
    // N11 (S1): lists an organisation puts together itself, for every event
    'own' => [
        'create' => 'Eigene Liste anlegen', 'edit' => 'Liste bearbeiten', 'edit_heading' => '„:name“ bearbeiten', 'delete' => 'Liste löschen', 'delete_heading' => '„:name“ löschen',
        'delete_hint' => 'Die Liste verschwindet bei allen Veranstaltungen. Felder und Antworten bleiben.',
        'intro' => 'Die Liste gibt es danach bei jeder Veranstaltung, jeweils mit deren Teilnehmenden.',
        'name' => 'Name der Liste', 'name_example' => 'z. B. Führerschein, Instrumente, Küche',
        'columns' => 'Spalten', 'columns_hint' => 'In dieser Reihenfolge; ziehen Sie eine Spalte an ihren Platz. Fragen einer Anmeldung erscheinen nur bei Veranstaltungen, die sie stellen.',
        'column' => 'Spalte', 'choose_column' => 'Spalte wählen', 'add_column' => 'Spalte hinzufügen', 'unknown' => 'Die Spalte „:column“ gibt es nicht (mehr).',
        'guardian_phone' => 'Telefon der erziehungsberechtigten Person',
        'groups' => ['person' => 'Person', 'registration' => 'Teilnahme', 'fields' => 'Stammdatenfelder', 'form_person' => 'Formular „:form“', 'form_registration' => 'Fragen der Anmeldung „:form“', 'off' => 'Derzeit ausgeschaltet'],
        'kind' => 'Wer auf der Liste steht', 'kinds' => ['all' => 'Alle, die teilnehmen', 'participant' => 'Nur Teilnehmende', 'team' => 'Nur das Team'],
        'only_filled' => 'Nur Personen mit Angabe', 'only_filled_hint' => 'Wer nichts zu melden hat, fehlt auf der Liste. Wer noch nicht geantwortet hat, bleibt mit „Fehlt noch“ darauf.',
        'confidential' => 'Vertraulich', 'confidential_hint' => 'Nur wer Gesundheitsdaten sehen darf, sieht die Liste; jede Ansicht und jeder Export steht im Protokoll.',
        'confidential_because' => 'Automatisch vertraulich, wegen: :columns.',
        'must_be_confidential' => 'Antworten aus einem Formular mit Gesundheitsdaten sieht nur, wer Gesundheitsdaten sehen darf. Haken Sie „Vertraulich“ an.',
        'created' => 'Die Liste „:name“ ist angelegt.', 'not_for_you' => 'Sie ist vertraulich: Sie sehen sie nur mit dem Recht auf Gesundheitsdaten.', 'deleted' => 'Die Liste „:name“ ist gelöscht.',
        'nothing_asked' => 'Nach nichts davon wird bei dieser Veranstaltung gefragt.', 'nothing_to_report' => 'Niemand hat etwas zu melden.',
        'open' => '{1} Eine Person hat noch nicht alles angegeben („Fehlt noch“).|[2,*] :count Personen haben noch nicht alles angegeben („Fehlt noch“).',
        'not_asked' => '{1} Eine Person steht nicht auf der Liste: Keine dieser Fragen gilt für sie.|[2,*] :count Personen stehen nicht auf der Liste: Keine dieser Fragen gilt für sie.',
    ],
    // N11: a list without a basis in the event, and one without rows, say why.
    'not_here' => ['bus' => 'Für diese Veranstaltung ist kein Bus gebucht.', 'groups' => 'Diese Veranstaltung ist nicht in Gruppen, Zimmer oder Dienste eingeteilt.', 'answers' => 'Niemand wird etwas gefragt: Die Anmeldung hat keine Fragen, und es gibt kein Formular ohne Gesundheitsdaten.', 'missing' => 'Für Veranstaltungen wird kein Formular verlangt.', 'emergency' => 'Niemand wird nach Notfallkontakten gefragt, und niemand hat welche.', 'changes' => 'Niemand war schon bei einer früheren Veranstaltung dabei, oder es gibt kein Formular mit Gesundheitsdaten.', 'event_members' => 'Keine Rolle dieser Veranstaltung macht jemanden für die Dauer zum Mitglied.'],
    'nothing' => ['bus' => 'Niemand fährt mit dem Bus.', 'not_on_bus' => 'Alle fahren mit dem Bus.', 'groups' => 'Noch ist niemand eingeteilt.', 'birthdays' => 'Niemand hat während der Veranstaltung Geburtstag, soweit das Geburtsdatum bekannt ist.', 'missing' => 'Kein Formular fehlt.', 'changes' => 'Keine Antwort hat sich seit der letzten Veranstaltung geändert.', 'event_members' => 'Niemand nimmt in so einer Rolle teil.'],
    'nobody' => 'Noch nimmt niemand teil. Angeführt wird, wer angemeldet oder bestätigt ist oder teilgenommen hat.', 'nobody_in_role' => 'In dieser Rolle nimmt niemand teil.',
    'remind' => 'Erinnerung senden', 'remind_families' => 'Ausgewählte erinnern (bzw. ihre Erziehungsberechtigten)', 'remind_families_without_children' => 'Ausgewählte erinnern',
    'remind_confirm' => 'Den Ausgewählten bzw. ihren Erziehungsberechtigten eine Erinnerung senden?', 'remind_confirm_without_children' => 'Den Ausgewählten eine Erinnerung senden?', 'reminded' => ':sent Erinnerungen gesendet, :skipped übersprungen (heute schon erinnert oder keine E-Mail-Adresse).',
    'total' => 'Gesamt', 'returning' => 'Schon dabei gewesen', 'new' => 'Neu',
    'custom_fields' => 'Stammdatenfelder als Spalten',
    // 0.49: the camp folder of a larger camp in the background (review 0.48 / 1A)
    'folder_jobs' => [
        'start' => 'Mappe der Veranstaltung erstellen',
        'start_again' => 'Neu erstellen',
        'hint' => 'Mehr als :max Teilnehmende: Die Mappe der Veranstaltung wird im Hintergrund in Blöcken zu :max erstellt und zu einer Datei zusammengefügt. Diese Seite zeigt, wie weit sie ist; die Glocke oben meldet, wenn sie fertig ist – auch auf einer anderen Seite.',
        'started' => 'Die Mappe der Veranstaltung mit :count Teilnehmenden wird im Hintergrund erstellt (:blocks Blöcke).',
        'started_hint' => 'Lassen Sie diese Seite offen, dann ist sie schneller fertig; sonst macht der Cronjob weiter. Die Glocke oben meldet, wenn Sie sie herunterladen können.',
        'running' => 'Mappe der Veranstaltung wird erstellt … (Block :block von :blocks)',
        'done' => 'Fertig: :count Seiten von :people Teilnehmenden. Die Datei wird am :until gelöscht.',
        'without_sheet' => '{1} (1 teilnehmende Person ohne Sicherheitsblatt hat keine Seite)|[2,*] (:count Teilnehmende ohne Sicherheitsblatt haben keine Seite)',
        'failed' => 'Die Mappe der Veranstaltung konnte nicht erstellt werden.',
        'download' => 'Mappe der Veranstaltung herunterladen',
        'expired' => 'Die Datei wurde nach einem Tag gelöscht – erstellen Sie die Mappe der Veranstaltung neu.',
        'too_large' => 'Mehr als :max Teilnehmende: Die Mappe der Veranstaltung wird unter „Listen“ der Veranstaltung im Hintergrund erstellt.',
        'none' => 'An dieser Veranstaltung nimmt niemand teil: Es gibt keine Mappe der Veranstaltung.',
        'no_sheets' => 'Keine teilnehmende Person hat ein Sicherheitsblatt: Die Mappe der Veranstaltung hat keine Seite.',
        'notify_done' => 'Mappe der Veranstaltung fertig: :event, :count Seiten – herunterladen',
        'notify_failed' => 'Die Mappe der Veranstaltung :event ist gescheitert – siehe „Listen“',
        'errors' => [
            'event' => 'Die Veranstaltung dieser Mappe der Veranstaltung wurde gelöscht.',
            'token_scope' => 'Das API-Token, das diese Mappe der Veranstaltung gestartet hat, darf keine Gesundheitsdaten mehr lesen.',
            'starter' => 'Die Person, die diese Mappe der Veranstaltung gestartet hat, darf die Sicherheitsdaten der Veranstaltung nicht mehr sehen.',
            'anonymised' => 'Eine Person dieser Mappe der Veranstaltung wurde anonymisiert; erstellen Sie die Mappe der Veranstaltung neu.',
        ],
    ],
];
