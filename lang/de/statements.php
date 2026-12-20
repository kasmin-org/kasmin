<?php

/*
 * Die Abschlüsse einer kleinen Organisation (Einnahmen-Ausgaben-Rechnung, Vermögensübersicht), das Journal, das
 * Berichtspaket für die Rechnungsprüfung und der Export für die Steuerberatung.
 */
return [
    'cash' => [
        'title' => 'Einnahmen-Ausgaben-Rechnung :period',
        'income' => 'Einnahmen', 'expense' => 'Ausgaben', 'total_income' => 'Summe Einnahmen', 'total_expense' => 'Summe Ausgaben',
        'surplus' => 'Überschuss (+) oder Fehlbetrag (−)',
        'other' => 'Sonstige Ein- und Auszahlungen (keine Einnahmen oder Ausgaben)', 'total_other' => 'Summe sonstige Ein- und Auszahlungen',
        'before_start' => ':account aus der Zeit vor dem Start',
        'start' => 'Geldbestand am Anfang (:date)', 'end' => 'Geldbestand am Ende (:date)', 'total_start' => 'Summe am Anfang', 'total_end' => 'Summe am Ende',
        'check' => 'Kontrolle (muss 0 sein)',
    ],
    'assets' => [
        'title' => 'Vermögensübersicht am :date', 'compared' => 'im Vergleich mit :date', 'compare' => 'Vergleichen mit',
        'assets' => 'Vermögen', 'money' => 'Geld', 'total_money' => 'Summe Geld',
        'other' => 'Forderungen und sonstiges Vermögen', 'total_other' => 'Summe Forderungen und sonstiges Vermögen', 'total_assets' => 'Summe Vermögen',
        'debts' => 'Schulden', 'total_debts' => 'Summe Schulden', 'net' => 'Reinvermögen (Vermögen − Schulden)',
        'funds' => 'Fonds und Eigenkapital (wofür das Reinvermögen da ist)', 'total_funds' => 'Summe Fonds und Eigenkapital',
    ],
    'journal' => [
        'title' => 'Journal :from – :to', 'of_period' => 'Journal :period', 'total' => 'Summe', 'where' => 'Kostenstelle / Fonds',
        // 0.45: a long journal is printed in parts
        'part' => ':title, Teil :part von :parts (:from – :to)', 'no_part' => 'Das Journal hat :parts Teile: Wählen Sie einen davon.',
        'in_parts' => 'Das Journal dieser Periode ist lang: Es wird in :count Teilen nach Datum gedruckt, jeder als eigenes PDF (Berichte → Journal → PDF, Teil). Die Teile:',
        'part_label' => 'Teil :part: :from – :to',
        // review 0.45: sums of a journal in parts
        'brought_forward' => 'Übertrag aus den Teilen davor', 'part_total' => 'Summe dieses Teils', 'carried_forward' => 'Übertrag auf den nächsten Teil',
        // the journal on the reports page comes in pages
        'pages' => ['label' => 'Seiten des Journals', 'previous' => 'Zurück', 'next' => 'Weiter', 'page' => 'Seite', 'of' => 'von :pages',
            'brought' => 'Übertrag von den Seiten davor', 'carried' => 'Übertrag auf die nächste Seite',
            'hint' => 'Excel, CSV und PDF enthalten das ganze Journal.'],
    ],
    'pack' => [
        'action' => 'Berichtspaket (PDF)', 'heading' => 'Berichtspaket für die Rechnungsprüfung',
        'hint' => 'Ein PDF mit Deckblatt und allen Berichten der Periode: Einnahmen-Ausgaben-Rechnung, Vermögensübersicht, Bilanz, Erfolgsrechnung, Kostenstellen, Fondsspiegel, offene Posten und das Journal. Das Erstellen wird im Protokoll vermerkt.',
        'title' => 'Berichtspaket :period', 'organisation' => 'Organisation', 'period' => 'Periode', 'dates' => ':from – :to',
        'status' => 'Stand', 'open' => 'offen – die Zahlen sind vorläufig und können sich noch ändern', 'closed' => 'abgeschlossen am :date von :name', 'closed_unknown' => 'abgeschlossen am :date',
        'reopened' => 'Früher schon wiedereröffnet, Grund: :reason', 'created' => 'Erstellt', 'created_by' => 'Erstellt von', 'token' => 'API-Token „:name“ für :person',
        'contents' => 'Inhalt', 'figures' => 'Kennzahlen', 'checks' => 'Kontrollen', 'check_ok' => 'stimmt', 'check_wrong' => 'Differenz :amount',
        'figure' => [
            'income' => 'Einnahmen (nach Zahlung)', 'expense' => 'Ausgaben (nach Zahlung)', 'surplus' => 'Überschuss oder Fehlbetrag (nach Zahlung)',
            'result' => 'Ergebnis der Erfolgsrechnung', 'money_start' => 'Geldbestand am Anfang', 'money_end' => 'Geldbestand am Ende', 'net' => 'Reinvermögen am Ende',
            'bookings' => 'Buchungen in der Periode',
        ],
        'check' => [
            'cash' => 'Einnahmen-Ausgaben-Rechnung: Anfang + Überschuss + Sonstiges = Ende', 'assets' => 'Vermögensübersicht: Reinvermögen = Fonds und Eigenkapital',
            'balance' => 'Bilanz: Vermögen = Verbindlichkeiten + Eigenkapital', 'journal' => 'Journal: Soll = Haben',
        ],
        'confidential' => 'Vertraulich: enthält Namen von Personen (offene Posten, Journal).', 'page' => 'Seite',
        'not_closed' => 'Die Periode ist nicht abgeschlossen: Alle Zahlen sind vorläufig.',
    ],
    'export' => [
        'action' => 'Export für die Steuerberatung', 'heading' => 'Journal für die Steuerberatung exportieren',
        'hint' => 'Alle Buchungen der Periode als CSV-Datei. Jeder Export wird im Protokoll vermerkt.',
        'layout' => 'Aufbau', 'layouts' => [
            'kasmin' => 'Kasmin – eine Zeile je Buchungszeile, alle Spalten (dokumentiert, stabil)',
            'bmd_datev' => 'Buchhaltungsprogramm – eine Zeile je Konto und Gegenkonto (nahe an BMD und DATEV)',
        ],
        'names' => 'Mit Namen von Personen', 'names_hint' => 'Ohne: In der Spalte Person steht die öffentliche ID der Person, und die Notizen der Zeilen (z. B. Namen von Teilnehmenden auf Rechnungen) fehlen. Buchungstexte bleiben, wie sie gebucht wurden.',
        'no_number' => ':count Konten, die in dieser Periode vorkommen, haben keine Nummer: Der Aufbau für Buchhaltungsprogramme zeigt dann den Namen. Geben Sie ihnen die Nummern aus dem Kontenplan Ihrer Steuerberatung (Einstellungen → Kontenplan).',
        'no_number_switch' => ':count Konten, die in dieser Periode vorkommen, haben keine Nummer: Der Aufbau für Buchhaltungsprogramme zeigt dann den Namen. Schalten Sie in den Einstellungen der Buchhaltung „Kontonummern verwenden“ ein und geben Sie den Konten die Nummern aus dem Kontenplan Ihrer Steuerberatung (Kontenplan → Kontenplan bearbeiten).',
        'columns' => [
            'date' => 'Datum', 'number' => 'Buchungsnummer', 'receipt' => 'Beleg', 'account_number' => 'Kontonummer', 'account' => 'Konto',
            'counter_number' => 'Gegenkontonummer', 'counter' => 'Gegenkonto', 'debit' => 'Soll', 'credit' => 'Haben', 'cost_center' => 'Kostenstelle',
            'fund' => 'Fonds', 'person' => 'Person', 'text' => 'Text', 'line_text' => 'Notiz der Zeile', 'kind' => 'Art', 'reverses' => 'Storniert Buchung', 'event' => 'Veranstaltung',
        ],
        'file' => 'journal-:from-:to-:layout',
    ],
    'receipt' => [
        'show' => 'Beleg', 'gone' => 'Die Belegdatei gibt es nicht mehr (nach ihrer Aufbewahrungsfrist gelöscht).',
        'booked_by' => 'Gebucht am :date von :name', 'booked_on' => 'Gebucht am :date',
    ],
    'period' => [
        'details' => 'Details', 'status' => 'Stand', 'closed_at' => 'Abgeschlossen am', 'closed_by' => 'Abgeschlossen von', 'reopened' => 'Grund der letzten Wiedereröffnung',
        'active' => 'Aktive Kostenstellen', 'keys' => 'Umlageschlüssel', 'preview' => 'Wenn jetzt abgeschlossen würde',
        'rule' => ':target: :what',
    ],
];
