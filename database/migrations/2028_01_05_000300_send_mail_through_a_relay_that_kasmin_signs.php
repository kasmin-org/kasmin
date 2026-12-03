<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Feedback round 02e: the mail account says how mails leave Kasmin – the mail server of the provider (smtp, the provider
 * signs with DKIM), an SMTP relay without signature (relay, Kasmin signs) or direct delivery (direct, Kasmin signs).
 * Kasmin used to sign every account with a DKIM key; an SMTP account with a key of its own was therefore one Kasmin
 * signs for and becomes "relay". Every other SMTP account stays "smtp": a selector entered for the provider stays stored,
 * but is no longer shown or checked. The column (string, 8) already holds the new value. Upgrade-only, safe to run again.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('mail_accounts') || ! Schema::hasColumn('mail_accounts', 'delivery') || ! Schema::hasColumn('mail_accounts', 'dkim_private_key')) {
            return;
        }
        $ids = DB::table('mail_accounts')->where('delivery', 'smtp')->whereNotNull('dkim_private_key')->where('dkim_private_key', '!=', '')->orderBy('id')->pluck('id');
        if ($ids->isNotEmpty()) {
            DB::table('mail_accounts')->whereIn('id', $ids)->update(['delivery' => 'relay']);
        }
    }
};
