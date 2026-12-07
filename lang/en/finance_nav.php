<?php

// Package 19b: the menu of the accounting (ten sections with tabs) and the booking period at the top of the sidebar.
return [
    'sections' => [
        'overview' => 'Overview', 'chart' => 'Chart of accounts', 'budget' => 'Budget', 'journal' => 'Bookings', 'invoices' => 'Invoices',
        'bank' => 'Bank', 'expenses' => 'Expense claims & advances', 'reports' => 'Reports', 'periods' => 'Periods', 'settings' => 'Settings',
    ],
    'tabs' => [
        'overview' => 'Overview', 'opening' => 'Opening balance sheet', 'chart' => 'Chart of accounts', 'budget' => 'Budget',
        'journal' => 'Bookings', 'supplier_invoices' => 'Supplier invoices', 'assets' => 'Fixed assets', 'deposits' => 'Deposits',
        'invoices' => 'Invoices', 'refunds' => 'Refunds', 'archive' => 'Archive', 'organisations' => 'Suppliers & organisations',
        'incoming' => 'Incoming payments', 'outgoing' => 'Outgoing payments',
        'expense_claims' => 'Expense claims', 'advances' => 'Advances', 'reports' => 'Reports', 'periods' => 'Periods',
        'invoice_settings' => 'Invoices', 'document_templates' => 'Templates', 'accounting_settings' => 'Accounting', 'cost_centers' => 'Cost centres', 'funds' => 'Funds',
    ],
    'tabs_label' => 'Pages of :section',
    'overview_title' => 'Overview',
    'period' => [
        'label' => 'Booking period',
        'switch' => 'switch',
        'current' => 'current', 'closed' => 'closed',
        'switched' => 'Booking period :name chosen: the overview, the reports and the bookings open with it.',
        'past' => 'This period is over (until :date). The overview, the reports and the bookings show it; a booking always goes into the period of its date.',
        'back' => 'To the current period :name',
        'no_current' => 'There is no period for today yet: documents of today are booked once it is created.',
        'none' => 'There is no booking period yet. Nothing is booked without a period.',
        'create' => 'Create period',
    ],
];
