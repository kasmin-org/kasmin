<?php

/*
 * The statements of a small organisation (income and expenditure account, statement of assets), the journal, the report
 * pack for the audit and the export for the tax adviser.
 */
return [
    'cash' => [
        'title' => 'Income and expenditure account :period',
        'income' => 'Income', 'expense' => 'Expenditure', 'total_income' => 'Total income', 'total_expense' => 'Total expenditure',
        'surplus' => 'Surplus (+) or deficit (−)',
        'other' => 'Other receipts and payments (no income or expenditure)', 'total_other' => 'Total other receipts and payments',
        'before_start' => ':account from before the start',
        'start' => 'Money at the start (:date)', 'end' => 'Money at the end (:date)', 'total_start' => 'Total at the start', 'total_end' => 'Total at the end',
        'check' => 'Check (must be 0)',
    ],
    'assets' => [
        'title' => 'Statement of assets on :date', 'compared' => 'compared with :date', 'compare' => 'Compare with',
        'assets' => 'Assets', 'money' => 'Money', 'total_money' => 'Total money',
        'other' => 'Receivables and other assets', 'total_other' => 'Total receivables and other assets', 'total_assets' => 'Total assets',
        'debts' => 'Debts', 'total_debts' => 'Total debts', 'net' => 'Net assets (assets − debts)',
        'funds' => 'Funds and equity (what the net assets are for)', 'total_funds' => 'Total funds and equity',
    ],
    'journal' => [
        'title' => 'Journal :from – :to', 'of_period' => 'Journal :period', 'total' => 'Total', 'where' => 'Cost centre / fund',
        // 0.45: a long journal is printed in parts
        'part' => ':title, part :part of :parts (:from – :to)', 'no_part' => 'The journal has :parts parts: choose one of them.',
        'in_parts' => 'The journal of this period is long: it is printed in :count parts by date, each as its own PDF (Reports → Journal → PDF, part). The parts:',
        'part_label' => 'Part :part: :from – :to',
        // review 0.45: sums of a journal in parts
        'brought_forward' => 'Brought forward from the parts before', 'part_total' => 'Total of this part', 'carried_forward' => 'Carried forward to the next part',
        // the journal on the reports page comes in pages
        'pages' => ['label' => 'Pages of the journal', 'previous' => 'Back', 'next' => 'Next', 'page' => 'Page', 'of' => 'of :pages',
            'brought' => 'Brought forward from the pages before', 'carried' => 'Carried forward to the next page',
            'hint' => 'Excel, CSV and PDF contain the whole journal.'],
    ],
    'pack' => [
        'action' => 'Report pack (PDF)', 'heading' => 'Report pack for the audit',
        'hint' => 'One PDF with a cover page and every report of the period: income and expenditure account, statement of assets, balance sheet, income statement, cost centres, statement of funds, open items and the journal. Creating it is recorded in the audit log.',
        'title' => 'Report pack :period', 'organisation' => 'Organisation', 'period' => 'Period', 'dates' => ':from – :to',
        'status' => 'Status', 'open' => 'open – the figures are provisional and can still change', 'closed' => 'closed on :date by :name', 'closed_unknown' => 'closed on :date',
        'reopened' => 'Reopened before, reason: :reason', 'created' => 'Created', 'created_by' => 'Created by', 'token' => 'API token “:name” for :person',
        'contents' => 'Contents', 'figures' => 'Key figures', 'checks' => 'Checks', 'check_ok' => 'adds up', 'check_wrong' => 'difference :amount',
        'figure' => [
            'income' => 'Income (cash basis)', 'expense' => 'Expenditure (cash basis)', 'surplus' => 'Surplus or deficit (cash basis)',
            'result' => 'Result of the income statement', 'money_start' => 'Money at the start', 'money_end' => 'Money at the end', 'net' => 'Net assets at the end',
            'bookings' => 'Bookings in the period',
        ],
        'check' => [
            'cash' => 'Income and expenditure account: start + surplus + other = end', 'assets' => 'Statement of assets: net assets = funds and equity',
            'balance' => 'Balance sheet: assets = liabilities + equity', 'journal' => 'Journal: debit = credit',
        ],
        'confidential' => 'Confidential: contains names of persons (open items, journal).', 'page' => 'Page',
        'not_closed' => 'The period is not closed: every figure is provisional.',
    ],
    'export' => [
        'action' => 'Export for the tax adviser', 'heading' => 'Export the journal for the tax adviser',
        'hint' => 'All bookings of the period as a CSV file. Every export is recorded in the audit log.',
        'layout' => 'Layout', 'layouts' => [
            'kasmin' => 'Kasmin – one row per line, all columns (documented, stable)',
            'bmd_datev' => 'Accounting software – one row per account and counter account (close to BMD and DATEV)',
        ],
        'names' => 'With names of persons', 'names_hint' => 'Without: the person column has the public id of the person and the notes of the lines (e.g. names of participants on invoices) are left out. Booking texts stay as they were booked.',
        'no_number' => ':count accounts used in this period have no number: the layout for accounting software then shows the name. Give them the numbers of the chart of accounts of your tax adviser (Settings → Chart of accounts).',
        'no_number_switch' => ':count accounts used in this period have no number: the layout for accounting software then shows the name. Switch on “Use account numbers” in the accounting settings and give the accounts the numbers of the chart of accounts of your tax adviser (Chart of accounts → Edit chart of accounts).',
        'columns' => [
            'date' => 'Date', 'number' => 'Booking number', 'receipt' => 'Receipt', 'account_number' => 'Account number', 'account' => 'Account',
            'counter_number' => 'Counter account number', 'counter' => 'Counter account', 'debit' => 'Debit', 'credit' => 'Credit', 'cost_center' => 'Cost centre',
            'fund' => 'Fund', 'person' => 'Person', 'text' => 'Text', 'line_text' => 'Note of the line', 'kind' => 'Kind', 'reverses' => 'Reverses booking', 'event' => 'Event',
        ],
        'file' => 'journal-:from-:to-:layout',
    ],
    'receipt' => [
        'show' => 'Receipt', 'gone' => 'The receipt file is no longer there (deleted after its retention period).',
        'booked_by' => 'Booked on :date by :name', 'booked_on' => 'Booked on :date',
    ],
    'period' => [
        'details' => 'Details', 'status' => 'Status', 'closed_at' => 'Closed on', 'closed_by' => 'Closed by', 'reopened' => 'Reason of the last reopening',
        'active' => 'Active cost centres', 'keys' => 'Allocation keys', 'preview' => 'If it were closed now',
        'rule' => ':target: :what',
    ],
];
