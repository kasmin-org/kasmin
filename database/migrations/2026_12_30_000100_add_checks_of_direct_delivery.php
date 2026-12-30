<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Direct delivery: Kasmin signs with DKIM once the DNS has its key, keeps what the last checks found, and a new key next to the one it signs with.
 * Mails with a login or confirmation link that a mail server did not take at once wait for the next try.
 *
 * Each step can run again: MariaDB and MySQL keep what is done when an update is stopped in the middle.
 */
return new class extends Migration
{
    public function up(): void
    {
        $columns = [
            'dkim_state' => fn (Blueprint $table) => $table->string('dkim_state', 8)->nullable(), // off, waiting (the key is not in the DNS yet: unsigned) or active (signs)
            'dkim_next_selector' => fn (Blueprint $table) => $table->string('dkim_next_selector', 63)->nullable(), // a new key that is not in the DNS yet
            'dkim_next_key' => fn (Blueprint $table) => $table->text('dkim_next_key')->nullable(), // encrypted
            'direct_checks' => fn (Blueprint $table) => $table->json('direct_checks')->nullable(), // DirectReport::toArray()
        ];
        foreach ($columns as $name => $add) {
            if (! Schema::hasColumn('mail_accounts', $name)) {
                Schema::table('mail_accounts', function (Blueprint $table) use ($add): void {
                    $add($table);
                });
            }
        }
        // Who signs already goes on signing; the next check of the record decides from then on.
        $new = fn () => DB::table('mail_accounts')->whereNull('dkim_state');
        $new()->whereNotNull('dkim_private_key')->where('delivery', 'direct')->update(['dkim_state' => 'active']);
        $new()->whereNotNull('dkim_private_key')->update(['dkim_state' => 'waiting']);
        $new()->update(['dkim_state' => 'off']);
        Schema::table('mail_accounts', function (Blueprint $table) {
            $table->string('dkim_state', 8)->default('off')->change();
        });
        if (! Schema::hasTable('pending_mails')) {
            Schema::create('pending_mails', function (Blueprint $table) {
                $table->id();
                $table->string('key', 64)->unique(); // kind of mail and recipient, hashed: only the newest one waits
                $table->longText('mail'); // encrypted: recipient and link
                $table->unsignedSmallInteger('attempts');
                $table->dateTime('next_at')->index();
                $table->dateTime('until'); // the link is valid until then
                $table->dateTime('created_at')->useCurrent();
            });
        }
    }
};
