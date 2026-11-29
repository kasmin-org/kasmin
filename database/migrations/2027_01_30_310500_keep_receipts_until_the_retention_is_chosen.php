<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Retention of receipt files and IBAN copies (R38) on installations that already have them: nothing is deleted before
 * somebody has chosen the periods. Both are switched off (kept for good) and the administrators are asked to choose
 * them; a new installation starts with the defaults (receipt files 7 years, IBAN copies the night after the payout).
 */
return new class extends Migration
{
    public function up(): void
    {
        $keys = ['retention_receipt_years', 'retention_iban_days'];
        if (! Schema::hasTable('expense_claims') || DB::table('system_meta')->whereIn('key', $keys)->exists()) {
            return; // chosen already
        }
        $claims = DB::table('expense_claims')->where(fn ($query) => $query->whereNotNull('receipt_path')->orWhereNotNull('iban')->orWhere('status', 'paid'))->exists();
        $bookings = Schema::hasTable('journal_entries') && DB::table('journal_entries')->whereNotNull('receipt_path')->exists();
        if (! $claims && ! $bookings) {
            return;
        }
        foreach ($keys as $key) {
            DB::table('system_meta')->insert(['key' => $key, 'value' => 'never', 'created_at' => now(), 'updated_at' => now()]);
        }
        if (Schema::hasTable('system_notifications')) {
            DB::table('system_notifications')->insertOrIgnore([
                'key' => 'retention_choose', 'level' => 'warning', 'url' => '/admin/settings/accounting',
                'title' => json_encode(['de' => 'Aufbewahrung von Belegen und IBAN-Kopien festlegen', 'en' => 'Choose the retention of receipts and IBAN copies'], JSON_UNESCAPED_UNICODE),
                'message' => json_encode([
                    'de' => 'Kasmin kann Belegdateien und IBAN-Kopien der Buchhaltung nach einer Frist löschen (Vorschlag: Belegdateien 7 Jahre, IBAN-Kopien in der Nacht nach der Auszahlung). Damit ohne Ihre Entscheidung nichts gelöscht wird, sind beide Fristen auf dieser Installation ausgeschaltet – alles bleibt. Legen Sie sie in Buchhaltung → Einstellungen → Buchhaltungseinstellungen fest.',
                    'en' => 'Kasmin can delete receipt files and IBAN copies of the accounting after a period (suggested: receipt files 7 years, IBAN copies in the night after the payout). So that nothing is deleted without your decision, both periods are switched off on this installation – everything is kept. Choose them in Accounting → Settings → Accounting settings.',
                ], JSON_UNESCAPED_UNICODE),
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }
};
