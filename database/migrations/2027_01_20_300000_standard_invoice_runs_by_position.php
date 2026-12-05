<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * The standard automations "Deposit invoices" and "Balance invoices" of installations from before 0.31 still choose
 * the instalment by its old key ("deposit", "balance"); instalments made since then have keys made from their name, so
 * such a setting finds nothing in new payment plans (B8, R13). Where the setting is still that default, it becomes the
 * position in the payment plan, as in a new installation: the 1st and the last instalment. A setting chosen by hand
 * and own automations stay as they are.
 */
return new class extends Migration
{
    /** key of the standard automation => [old default, position] */
    private const array DEFAULTS = ['deposit_invoices' => ['deposit', 'pos:1'], 'balance_invoices' => ['balance', 'pos:last']];

    public function up(): void
    {
        if (! Schema::hasTable('automations')) {
            return;
        }
        foreach (self::DEFAULTS as $key => [$old, $position]) {
            $automation = DB::table('automations')->where('key', $key)->where('is_standard', true)->where('action', 'invoice_run')->first();
            if ($automation === null) {
                continue;
            }
            // Compared in PHP: MariaDB and MySQL compare text without case, and JSON columns differ between databases.
            $config = json_decode((string) $automation->config, true);
            if (! is_array($config) || ($config['installment'] ?? null) !== $old) {
                continue;
            }
            $config['installment'] = $position;
            DB::table('automations')->where('id', $automation->id)->update(['config' => json_encode($config), 'updated_at' => now()]);
        }
    }
};
