<?php

// Package 19b: the list of the bookings – origin, debit and credit, "Record a booking".
return [
    'origin' => 'Origin',
    'origins' => [
        'manual' => 'Typed in', 'invoice' => 'Invoice', 'payment' => 'Payment', 'refund' => 'Refund', 'expense' => 'Expense claim',
        'advance' => 'Advance', 'supplier_invoice' => 'Supplier invoice', 'bank' => 'Bank', 'asset' => 'Fixed asset',
        'deferral' => 'Deferral', 'opening' => 'Opening', 'closing' => 'Closing',
    ],
    'open_document' => 'Open :what',
    'open_document_named' => 'Open :what “:name”',
    'amount' => 'Amount',
    'debit_accounts' => 'Debit', 'credit_accounts' => 'Credit',
    'several' => 'several (:count)',
    'several_hint' => 'Show the lines',
    'ledger_of' => 'Ledger of :account',
    'capture' => 'Record a booking',
    'capture_items' => [
        'simple' => 'Simple booking', 'supplier_invoice' => 'Supplier invoice', 'expense' => 'Expense claim', 'advance' => 'Advance', 'asset' => 'Fixed asset',
    ],
    'print' => 'Print',
];
