<?php

return [
    'timeline' => 'Verlauf', 'timeline_type' => 'Anzeigen', 'timeline_all' => 'Alles', 'timeline_types' => ['registration' => 'Anmeldungen', 'group' => 'Gruppen', 'mail' => 'Mails', 'finance' => 'Rechnungen und Zahlungen', 'form' => 'Formulare', 'login' => 'Zugänge', 'data' => 'Datenänderungen'], 'timeline_joined' => 'Zu :group hinzugefügt (:source)', 'timeline_left' => ':group verlassen', 'timeline_paid' => ':amount bezahlt für :number', 'login_link' => 'Anmeldelink senden', 'login_link_sent' => 'Anmeldelink gesendet.',
    'duplicates' => 'Doppelte Einträge', 'no_duplicates' => 'Keine wahrscheinlichen Doppelten.', 'merge' => 'Zusammenführen', 'different' => 'Verschiedene Personen', 'keep' => 'Diesen Eintrag behalten', 'merged' => 'Zusammengeführt.',
    'merge_hint' => 'Alles vom anderen Eintrag wechselt zum behaltenen: die erziehungsberechtigte Person und Kinder, Notfallkontakte, Anmeldungen, Rechnungen, Mails, Formulare. Das kann nicht rückgängig gemacht werden.', 'merge_hint_without_children' => 'Alles vom anderen Eintrag wechselt zum behaltenen: Notfallkontakte, Anmeldungen, Rechnungen, Mails, Formulare. Das kann nicht rückgängig gemacht werden.',
    'merge_guardians' => 'Beide Einträge haben eine unterschiedliche erziehungsberechtigte Person. Jedes Kind hat genau eine: bitte zuerst bei einem Eintrag die Erziehungsberechtigung beenden oder wechseln.',
    'merge_roles' => 'Der andere Eintrag hat Verwaltungsrollen. Bitte zuerst entfernen, damit ein Zusammenführen nie mehr Rechte gibt.', 'merge_invoiced' => 'Beide Einträge haben eine verrechnete Anmeldung zur selben Veranstaltung. Bitte zuerst eine stornieren.',
    'reasons' => ['name_birth' => 'Gleicher Name und gleiches Geburtsdatum', 'name' => 'Gleicher Name', 'sound_birth' => 'Ähnlicher Name, gleiches Geburtsdatum', 'mail' => 'Gleiche E-Mail-Adresse'],
    'children_switch' => [
        'use' => 'Kinder und Erziehungsberechtigte verwenden',
        'use_hint' => 'Aus ist Kasmin eine normale Vereinsverwaltung: keine Erziehungsberechtigten und keine Kinder im Portal, kein Geschwisterrabatt, keine Einstellungen und Automationen für Kinder; Listen zeigen die Daten der Person selbst. Ausschalten geht nur, solange niemand Erziehungsberechtigte hat.',
        'has_links' => '{1} Eine Person hat noch eine erziehungsberechtigte Person. Beenden Sie diese Erziehungsberechtigung zuerst.|[2,*] Es gibt noch :count Verknüpfungen Kind – Erziehungsberechtigte. Beenden Sie sie zuerst (Personenseite oder REST/MCP).',
        'off' => 'Kinder und Erziehungsberechtigte werden nicht verwendet (globale Einstellungen).',
    ],
    // N10 (18), N11 (S20): Inhalte nachträglich anlegen (dasselbe wie „Verein mit Kindern“ und „Ferienlager“ in der Installation).
    'children_content' => [
        'action' => 'Kinder-Inhalte anlegen',
        'confirm' => 'Für Vereine mit Kindern. Legt an, was davon noch fehlt: das Sicherheitsblatt (Krankenversicherung, Ernährung, Allergien, Medikamente, Fotos) mit seinen Mailvorlagen, die Listen Küche, Medizinisches, Medikamente und Einwilligungen, die Mitgliedsart „Kind“ und die Veranstaltungsvorlage „Veranstaltung für Kinder“. Was schon da ist, bleibt unverändert.',
    ],
    'camp_content' => [
        'action' => 'Ferienlager-Inhalte anlegen',
        'confirm' => 'Für Ferienlager. Legt an, was davon noch fehlt: die Kinder-Inhalte, im Sicherheitsblatt die Fragen nach Impfungen, Mitversicherung und Schwimmen mit ihren Listen, die Mitgliedsart „Nachwuchs-Betreuung“ und die Veranstaltungsvorlage „Ferienlager“ mit Rollen nach Alter, Anzahlung und Geschwisterrabatt. Was schon da ist, bleibt unverändert, auch alle Antworten.',
    ],
    'content' => [
        'submit' => 'Anlegen', 'done' => 'Angelegt', 'nothing' => 'Es ist schon alles da; nichts wurde angelegt.',
        'created' => [
            'forms' => '{1} ein Formular|[2,*] :count Formulare', 'form_fields' => '{1} eine Frage im Sicherheitsblatt|[2,*] :count Fragen im Sicherheitsblatt',
            'mail_templates' => '{1} eine Mailvorlage|[2,*] :count Mailvorlagen', 'membership_types' => '{1} eine Mitgliedsart|[2,*] :count Mitgliedsarten',
            'event_templates' => '{1} eine Veranstaltungsvorlage|[2,*] :count Veranstaltungsvorlagen', 'lists' => '{1} eine Liste|[2,*] :count Listen',
        ],
    ],
    'guardianship' => [
        'title' => 'Erziehungsberechtigte Person', 'since' => 'seit',
        'self' => 'Eine Person kann nicht ihre eigene erziehungsberechtigte Person sein.', 'not_yourself' => 'Nur Administrator:innen können sich selbst zur erziehungsberechtigten Person eines Kindes machen.', 'too_old' => 'Die Person ist zu alt für eine erziehungsberechtigte Person.',
        'circle' => 'Diese Person ist ein Kind der Person.',
        'taken' => 'Das Kind hat schon eine erziehungsberechtigte Person (:name). Jedes Kind hat genau eine; wechseln kann sie nur die Verwaltung auf der Seite des Kindes.',
        'add' => 'Erziehungsberechtigte Person festlegen', 'add_child' => 'Kind hinzufügen', 'end' => 'Erziehungsberechtigung beenden',
        'end_hint' => 'Endet heute. Beide bleiben als Personen erhalten; das Kind zahlt dann selbst, bis es wieder eine erziehungsberechtigte Person bekommt.',
        'change' => 'Erziehungsberechtigte Person wechseln',
        'change_hint' => 'Die bisherige Erziehungsberechtigung endet gestern, die neue gilt ab heute. Das Kind und seine künftigen Rechnungen gehen an die neue Person; bereits ausgestellte Rechnungen bleiben bei der bisherigen. Der Wechsel steht im Audit-Protokoll. Die andere erziehungsberechtigte Person tragen Sie als Notfallkontakt des Kindes ein.',
        'none' => 'Keine erziehungsberechtigte Person.', 'no_children' => 'Keine Kinder.',
    ],
    'payer' => ['credit_of' => 'Guthaben von'],
    'emergency' => ['singular' => 'Notfallkontakt', 'plural' => 'Notfallkontakte', 'add' => 'Notfallkontakt hinzufügen', 'none' => 'Keine weiteren Notfallkontakte.', 'hint' => 'Die erziehungsberechtigte Person ist ohnehin Notfallkontakt ihrer Kinder. Weitere Kontakte (z. B. die andere erziehungsberechtigte Person) gelten für die Person und für ihre Kinder.'],
    'revoke_links' => 'Links in Mails ungültig machen', 'revoke_links_hint' => 'Alle Links in bisherigen Mails an diese Person werden ungültig (z. B. wenn eine Mail weitergeleitet wurde). Die Person kann sich jederzeit neu anmelden.',
    // Die Anmeldung einer Person (0.34): wer sich anmelden darf, die Notfall-Sperre (V17), Kinder vor dem Mindestalter (R26).
    'login' => [
        'status' => [
            'allowed' => 'Darf sich anmelden', 'anonymised' => 'Keine Anmeldung: die Person ist anonymisiert', 'locked' => 'Keine Anmeldung: von Administrator:innen gesperrt',
            'no_address' => 'Keine Anmeldung: keine E-Mail-Adresse mit der Verwendung „Anmeldung“', 'too_young' => 'Noch keine Anmeldung: jünger als das Mindestalter für einen eigenen Zugang',
        ],
        'confirmed' => 'bestätigt', 'not_confirmed' => 'noch nicht bestätigt (mit der ersten Anmeldung)',
        'admin_address_by_token' => 'Anmelde-Adressen von Personen mit einer Rolle für die Verwaltung werden nur in der Verwaltungsoberfläche vergeben, nicht mit einem Token.',
        'address_taken' => 'Mit :address meldet sich schon eine andere Person an. Eine Adresse kann nur die Anmeldung einer Person sein: Verwendung „Anmeldung“ hier oder bei der anderen Person entfernen.',
        'lock' => 'Anmeldung vorübergehend sperren', 'lock_submit' => 'Jetzt sperren', 'lock_reason' => 'Begründung (im Protokoll)',
        'lock_hint' => 'Notfall-Aktion, z. B. wenn jemand Fremdes Zugriff auf das Postfach der Person hat oder ein Zugang missbraucht wird. Die Person wird sofort überall abgemeldet; Links in Mails, Login-Codes, Freigabe-Links und API-Token werden ungültig. Bis die Sperre aufgehoben ist, kann sich die Person nicht anmelden. Datenauskunft und Löschung gehen weiter per Mail oder Brief.',
        'lock_reason_required' => 'Eine Begründung ist nötig.', 'lock_self' => 'Die eigene Anmeldung kann nicht gesperrt werden.', 'lock_last_administrator' => 'Das ist die letzte Administrator:in, die sich anmelden kann: Die Anmeldung kann nicht gesperrt werden.',
        'already_locked' => 'Die Anmeldung ist schon gesperrt.', 'not_locked' => 'Die Anmeldung ist nicht gesperrt.', 'not_allowed' => 'Sie dürfen das nicht ändern.',
        'locked' => 'Die Anmeldung von :name ist gesperrt; alle Sitzungen, Links und Token sind beendet.', 'locked_since' => 'Gesperrt seit :date',
        'unlock' => 'Sperre aufheben', 'unlock_hint' => 'Die Person kann sich mit einem neuen Login-Link oder Code wieder anmelden. Links und Token, die mit der Sperre geendet haben, bleiben ungültig.', 'unlock_note' => 'Notiz (im Protokoll, freiwillig)',
        'unlocked' => 'Die Sperre von :name ist aufgehoben.',
        'allow_early' => 'Anmeldung vor dem Mindestalter erlauben',
        'allow_early_warning' => 'Die Person ist :age; die Einstellungen erlauben einen eigenen Zugang erst ab :minimum. Das weicht von der globalen Einstellung ab – nur bewusst erlauben. Die Person meldet sich mit ihrer eigenen Anmelde-Adresse an; die erziehungsberechtigte Person sieht weiterhin alles.',
        'early_allowed' => 'Die Person darf sich vor dem Mindestalter anmelden.', 'early_not_needed' => 'Die Person hat das Mindestalter (:minimum) schon erreicht.',
        'withdraw_early' => 'Frühe Anmeldung zurücknehmen', 'withdraw_early_hint' => 'Bis zum Mindestalter kann sich die Person nicht mehr anmelden und wird überall abgemeldet.',
        'early_withdrawn' => 'Die frühe Anmeldung ist zurückgenommen.', 'early_since' => 'Darf sich vor dem Mindestalter anmelden (seit :date)',
    ],
    'country_invalid' => '„:code“ ist kein gültiger Ländercode (ISO 3166-1, zwei Buchstaben, z. B. AT – Österreich).',
    'contacts_moved' => [
        'note' => 'Beim Update auf eine E-Mail-Adresse und eine Mobilnummer je Person (:date) entfernt:',
        'email' => 'E-Mail', 'mobile' => 'Telefon',
        'merged' => 'Beim Zusammenführen mit #:id nicht übernommen (:date):',
    ],
    'merge_contacts_hint' => 'Es bleibt je eine E-Mail-Adresse und Mobilnummer (Auswahl unten); was nicht bleibt, steht danach in den Notizen der Person. Eine Adresse des anderen Eintrags kommt nur mit, wenn sie unten gewählt ist.',
    'merge_email_hint' => 'Die Adresse ist die Anmeldung. Ohne Auswahl behält der behaltene Eintrag seine eigene; die andere kommt in die Notizen.',
    'merge_confirmed_address' => 'Die Adresse :address des behaltenen Eintrags ist bestätigt; nur die Person selbst ändert sie (im Portal). Bitte diese Adresse behalten.',
];
