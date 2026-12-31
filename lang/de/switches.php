<?php

// Schalter, die sofort wirken, und Aktiv-Schalter in Tabellen.
return [
    'section' => 'Ein und aus',
    'section_hint' => 'Diese Schalter wirken sofort: beim Umlegen gespeichert, einige Sekunden lang mit „Rückgängig“.',
    'saved_on' => 'Eingeschaltet und gespeichert',
    'saved_off' => 'Ausgeschaltet und gespeichert',
    'undo' => 'Rückgängig',
    'undone' => 'Rückgängig gemacht',
    'changed_since' => 'Das wurde inzwischen noch einmal geändert und bleibt, wie es jetzt ist.',
    'menu_later' => 'Das Menü passt sich an, sobald Sie Ihre übrigen Änderungen auf dieser Seite gespeichert haben.',
    'refused' => 'Nicht geändert',
    'confirm_on' => 'Einschalten?',
    'confirm_off' => 'Ausschalten?',
    'switch_on' => 'Einschalten',
    'switch_off' => 'Ausschalten',
    'values_on' => 'Einschalten',
    'values_change' => 'Ändern',
    'save' => 'Speichern',
    'change' => 'ändern',
    'accounting' => [
        'on' => 'Kasmin führt dann die Buchhaltung: Perioden, Buchungen, Auslagen, Lieferant:innen, Anlagen, Berichte und die Einstellungen dazu erscheinen im Menü Finanzen. Gibt es schon Perioden, werden die Belege ab ihrem Beginn gebucht.',
        'off' => 'Kasmin stellt dann nur noch Rechnungen: Die Seiten der Buchhaltung verschwinden aus dem Menü und sind auch über die REST-API und MCP nicht mehr erreichbar. Ausschalten geht nur, solange nichts gebucht ist.',
    ],
    'cost_centers' => [
        'on' => 'Eine Kostenstelle gilt ab dem Tag, an dem sie gewählt wird: Was schon gebucht ist, bleibt auf der Standard-Kostenstelle. Am einfachsten schalten Sie zu Beginn einer Periode ein. Ältere Buchungen können Sie in der Liste der Buchungen ankreuzen und mit „Ändern“ auf eine andere Kostenstelle setzen.',
        'off' => 'Alles wird dann auf die Standard-Kostenstelle gebucht, die Seite Kostenstellen und das Feld Kostenstelle verschwinden. Geht nur mit einer einzigen Kostenstelle, die ihr Ergebnis trägt, und ohne Fonds.',
    ],
    'balance_sheet' => ['on' => 'Was in offenen Perioden schon für spätere Veranstaltungen gebucht ist, wird in der nächsten Nacht abgegrenzt: Es zählt dann erst in der Periode der Veranstaltung. Abgeschlossene Perioden bleiben, wie sie sind.'],
    'four_eyes' => [
        'off' => 'Auslagen kann dann wieder eine einzelne Person genehmigen, und eine Auszahlung aus der Kasse kann sie allein zurücknehmen.',
    ],
    'children' => [
        'on' => 'Kinder und Erziehungsberechtigte werden dann verwendet: Personen können Erziehungsberechtigte haben, das Portal zeigt die Kinder, die Einstellungen dazu erscheinen.',
        'off' => 'Jede Person meldet sich dann selbst an; die Seiten und Felder für Kinder und Erziehungsberechtigte verschwinden. Geht nur, solange niemand eine laufende erziehungsberechtigte Person hat.',
        'email' => 'Die E-Mail-Adresse ist dann keine Pflicht mehr, weil Kinder oft keine eigene haben.',
    ],
    'retention' => [
        'after_years' => '{1} nach :count Jahr|[2,*] nach :count Jahren',
        'after_days' => '{0} in der Nacht nach der Auszahlung|{1} spätestens nach :count Tag|[2,*] spätestens nach :count Tagen',
        'receipts_off' => 'Belegdateien werden dann unbegrenzt aufbewahrt. Gelöscht wird nichts.',
        'ibans_off' => 'IBAN-Kopien ausbezahlter Auslagen werden dann unbegrenzt aufbewahrt. Gelöscht wird nichts.',
        'invalid' => 'Bitte eine ganze Zahl im erlaubten Bereich eingeben.',
    ],
    'proxy' => [
        'off' => 'Kasmin vertraut dann keinen Kopfzeilen eines Proxys mehr und sieht als Adresse der Besucher:innen die des Proxys. Nur ausschalten, wenn Kasmin nicht (mehr) hinter einem Proxy läuft.',
    ],
    'newsletter' => [
        'form' => 'Anmeldeformular „:form“',
        'off' => 'Es gehen dann keine Newsletter mehr hinaus, und niemand wird mehr danach gefragt. Die Liste der Abonnent:innen bleibt.',
    ],
    'mail_test' => [
        'address' => 'alles an :address',
        'off' => 'Alle Mails gehen dann wieder an ihre Empfänger:innen – auch Anmeldelinks.',
    ],
    'off_api' => [
        'cost_centers' => 'Kostenstellen sind ausgeschaltet („Kostenstellen verwenden“ in den Einstellungen der Buchhaltung).',
        'funds' => 'Fonds sind ausgeschaltet („Fonds verwenden“ in den Einstellungen der Buchhaltung).',
        'children' => 'Kinder und Erziehungsberechtigte sind ausgeschaltet („Kinder und Erziehungsberechtigte verwenden“ in den Globalen Einstellungen, use_children in PATCH /settings).',
    ],
    'elsewhere' => ['title' => 'Weitere Funktionen', 'hint' => 'Was Sie auf anderen Seiten ein- und ausschalten. Ein Klick führt zum Schalter.'],
    'state' => ['on' => 'an', 'off' => 'aus'],
    'column' => [
        'on' => '„:name“ aktiviert',
        'off' => '„:name“ deaktiviert',
        'required_on' => '„:name“ ist jetzt ein Pflichtfeld',
        'required_off' => '„:name“ ist jetzt freiwillig',
    ],
    'public_form' => [
        'heading' => 'Öffentliches Formular deaktivieren?',
        'text' => '{1} „:name“ hat :count Einsendung. Deaktiviert ist es unter seiner Adresse nicht mehr erreichbar; wer einen Link darauf hat, sieht einen Hinweis. Die Einsendungen bleiben.|[2,*] „:name“ hat :count Einsendungen. Deaktiviert ist es unter seiner Adresse nicht mehr erreichbar; wer einen Link darauf hat, sieht einen Hinweis. Die Einsendungen bleiben.',
        'submit' => 'Deaktivieren',
    ],
];
