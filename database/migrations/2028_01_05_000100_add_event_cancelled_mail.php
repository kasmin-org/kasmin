<?php

use App\Support\Install\AfterMigrations;
use App\Support\Install\MailTemplateDefaults;
use Illuminate\Database\Migrations\Migration;

/*
 * Feedback round 02e: the mail template "Event cancelled" that cancelling an event sends to the people registered. Only
 * installations with the standard texts get it (AfterMigrations); an existing template of that key stays as it is.
 */
return new class extends Migration
{
    public function up(): void
    {
        AfterMigrations::request(MailTemplateDefaults::class);
    }
};
