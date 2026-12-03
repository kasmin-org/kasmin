<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Review after 0.43.0: MariaDB and MySQL index every foreign key by themselves, SQLite (the default of the Docker image)
 * does not. Without the index on journal_lines.journal_entry_id the bank reconciliation read every line of the journal for
 * each booking it looked at (matching 635 outgoing lines: 330 s instead of 11 s). The columns Kasmin looks rows up by get
 * the index MariaDB and MySQL already have; there nothing changes.
 */
return new class extends Migration
{
    private const array COLUMNS = [
        'journal_lines' => ['journal_entry_id', 'person_id'],
        'transfer_batch_entries' => ['journal_entry_id'],
        'outgoing_payments' => ['account_id'],
        'invoice_lines' => ['invoice_id', 'participation_id', 'person_id'],
        'payments' => ['invoice_id', 'parent_id', 'payer_id', 'bank_import_id'],
        'refunds' => ['payment_id'],
        'supplier_payments' => ['supplier_invoice_id'],
        'participations' => ['person_id'],
        'expense_claims' => ['person_id', 'event_id'],
        'group_memberships' => ['person_id'],
        'outgoing_mails' => ['person_id', 'mailing_id'],
        'memberships' => ['participation_id'],
    ];

    public function up(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            return; // MariaDB and MySQL have these indexes with their foreign keys
        }
        foreach (self::COLUMNS as $table => $columns) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            foreach ($columns as $column) {
                if (Schema::hasColumn($table, $column) && ! Schema::hasIndex($table, [$column])) {
                    Schema::table($table, fn (Blueprint $t) => $t->index($column));
                }
            }
        }
    }
};
