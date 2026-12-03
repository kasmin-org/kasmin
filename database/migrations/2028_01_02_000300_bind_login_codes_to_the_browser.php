<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * 02b (e): the login code stands in the subject of the mail (visible on a locked phone), so it only works in the browser
 * that asked for the mail. The token keeps the SHA-256 hash of a secret of that browser (App\Support\Auth\LoginLinks).
 * Codes issued before the upgrade have none and work for their last minutes as before. The login mail itself is a view
 * with texts of the language files, not a stored mail template: there is nothing in the database to update.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('login_tokens') || Schema::hasColumn('login_tokens', 'browser_hash')) {
            return;
        }
        Schema::table('login_tokens', function (Blueprint $table) {
            $table->string('browser_hash', 64)->nullable();
        });
    }
};
