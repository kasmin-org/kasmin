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
        'simple' => 'Einnahme oder Ausgabe', 'lines' => 'Buchung mit mehreren Zeilen', 'supplier_invoice' => 'Eingangsrechnung', 'expense' => 'Auslage', 'asset' => 'Anlage',
    ],
    'print' => 'Drucken',
];
