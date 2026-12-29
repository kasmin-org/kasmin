<?php

// The list of the bookings – origin, debit and credit, "Record a booking".
return [
    'origin' => 'Origin',
    'origins' => [
        'manual' => 'Typed in', 'invoice' => 'Invoice', 'payment' => 'Payment', 'refund' => 'Refund', 'expense' => 'Expense claim',
        'supplier_invoice' => 'Supplier invoice', 'bank' => 'Bank', 'asset' => 'Fixed asset',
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
        'simple' => 'Income or expense', 'lines' => 'Other kinds of booking …', 'supplier_invoice' => 'Supplier invoice', 'expense' => 'Expense claim', 'asset' => 'Fixed asset',
    ],
    'lines_heading' => 'Booking with several lines',
    'lines_hint' => 'For whatever is neither income nor expense, e.g. a loan or money the organisation only passes on, and for a receipt split over several accounts. Each line with debit or credit; both sides must add up to the same.',
    'print' => 'Print',
];
