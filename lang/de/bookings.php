<?php

// Paket 19b: die Liste der Buchungen – Herkunft, Soll und Haben, „Buchung erfassen“.
return [
    'origin' => 'Herkunft',
    'origins' => [
        'manual' => 'Eingegeben', 'invoice' => 'Rechnung', 'payment' => 'Zahlung', 'refund' => 'Rückzahlung', 'expense' => 'Auslage',
        'supplier_invoice' => 'Eingangsrechnung', 'bank' => 'Bank', 'asset' => 'Anlage',
        'deferral' => 'Abgrenzung', 'opening' => 'Eröffnung', 'closing' => 'Abschluss',
    ],
    'open_document' => ':what öffnen',
    'open_document_named' => ':what „:name“ öffnen',
    'amount' => 'Betrag',
    'debit_accounts' => 'Soll', 'credit_accounts' => 'Haben',
    'several' => 'mehrere (:count)',
    'several_hint' => 'Zeilen anzeigen',
    'ledger_of' => 'Kontoblatt von :account',
    'capture' => 'Buchung erfassen',
    'capture_items' => [
        'simple' => 'Einnahme oder Ausgabe', 'lines' => 'Weitere Buchungsarten …', 'supplier_invoice' => 'Eingangsrechnung', 'expense' => 'Auslage', 'asset' => 'Anlage',
    ],
    'lines_heading' => 'Buchung mit mehreren Zeilen',
    'lines_hint' => 'Für alles, was weder Einnahme noch Ausgabe ist, z. B. ein Darlehen oder Geld, das der Verein nur weitergibt, und für einen Beleg, der auf mehrere Konten aufgeteilt wird. Jede Zeile mit Soll oder Haben; beide Seiten müssen gleich viel ergeben.',
    'print' => 'Drucken',
];
