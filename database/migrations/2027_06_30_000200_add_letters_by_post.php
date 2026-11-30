<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Letters for people without e-mail (V10, 0.35):
 * - people.postal_mail: the person gets letters instead of mails ("by post"). Existing people keep getting what they got;
 *   the list of people finds those without an e-mail address, and a bulk action switches it on.
 * - outgoing_mails.channel: "mail" (as before) or "post". A letter is an entry of the mail log with the status "print"
 *   (waiting on the page "To print") and then "printed" (printed_at, printed_by_id); the queue never sends it.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('people') && ! Schema::hasColumn('people', 'postal_mail')) {
            Schema::table('people', function (Blueprint $table) {
                $table->boolean('postal_mail')->default(false);
            });
        }
        if (Schema::hasTable('outgoing_mails') && ! Schema::hasColumn('outgoing_mails', 'channel')) {
            Schema::table('outgoing_mails', function (Blueprint $table) {
                $table->string('channel', 8)->default('mail');
                $table->timestamp('printed_at')->nullable();
                $table->foreignId('printed_by_id')->nullable()->constrained('people')->nullOnDelete();
                $table->index(['channel', 'status']);
            });
        }
    }
};
