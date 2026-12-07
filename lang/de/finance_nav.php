<?php

// Paket 19b: das Menü der Buchhaltung (zehn Abschnitte mit Tabs) und die Buchungsperiode oben in der Seitenleiste.
return [
    'sections' => [
        'overview' => 'Übersicht', 'chart' => 'Kontenplan', 'budget' => 'Budget', 'journal' => 'Buchungen', 'invoices' => 'Rechnungen',
        'bank' => 'Bank', 'expenses' => 'Auslagen & Vorschüsse', 'reports' => 'Berichte', 'periods' => 'Perioden', 'settings' => 'Einstellungen',
    ],
    'tabs' => [
        'overview' => 'Übersicht', 'opening' => 'Eröffnungsbilanz', 'chart' => 'Kontenplan', 'budget' => 'Budget',
        'journal' => 'Buchungen', 'supplier_invoices' => 'Eingangsrechnungen', 'assets' => 'Anlagen', 'deposits' => 'Anzahlungen',
        'invoices' => 'Rechnungen', 'refunds' => 'Rückzahlungen', 'archive' => 'Archiv', 'organisations' => 'Lieferant:innen & Organisationen',
        'incoming' => 'Zahlungseingänge', 'outgoing' => 'Zahlungsausgänge',
        'expense_claims' => 'Auslagen', 'advances' => 'Vorschüsse', 'reports' => 'Berichte', 'periods' => 'Perioden',
        'invoice_settings' => 'Rechnungen', 'document_templates' => 'Vorlagen', 'accounting_settings' => 'Buchhaltung', 'cost_centers' => 'Kostenstellen', 'funds' => 'Fonds',
    ],
    'tabs_label' => 'Seiten von :section',
    'overview_title' => 'Übersicht',
    'period' => [
        'label' => 'Buchungsperiode',
        'switch' => 'wechseln',
        'current' => 'aktuell', 'closed' => 'abgeschlossen',
        'switched' => 'Buchungsperiode :name gewählt: Übersicht, Berichte und Buchungen öffnen mit ihr.',
        'past' => 'Diese Periode ist vorbei (bis :date). Übersicht, Berichte und Buchungen zeigen sie; gebucht wird immer in der Periode des Buchungsdatums.',
        'back' => 'Zur aktuellen Periode :name',
        'no_current' => 'Für heute gibt es noch keine Periode: Belege von heute werden erst gebucht, wenn sie angelegt ist.',
        'none' => 'Es gibt noch keine Buchungsperiode. Ohne Periode wird nichts gebucht.',
        'create' => 'Periode anlegen',
    ],
];
