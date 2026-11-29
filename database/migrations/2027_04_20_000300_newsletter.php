<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * The newsletter (0.34, R26): the kind of public form "stay informed" is called "newsletter"; a mailing is marked as
 * newsletter and then goes only to the people subscribed to it. Mailings with a template of the category newsletter become
 * newsletters. An installation that already has an active newsletter form gets the newsletter switched on with that form as
 * its sign-up; otherwise it stays off until it is switched on in the settings. Upgrade-only.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('public_forms')) {
            DB::table('public_forms')->where('kind', 'interest')->update(['kind' => 'newsletter', 'updated_at' => now()]);
        }
        if (Schema::hasTable('mailings') && ! Schema::hasColumn('mailings', 'is_newsletter')) {
            Schema::table('mailings', function (Blueprint $table) {
                $table->boolean('is_newsletter')->default(false);
            });
            $templates = DB::table('mail_templates')->where('category', 'newsletter')->pluck('id');
            DB::table('mailings')->whereIn('mail_template_id', $templates)->update(['is_newsletter' => true]);
        }
        if (Schema::hasTable('system_meta') && DB::table('system_meta')->where('key', 'newsletter_enabled')->doesntExist()) {
            $form = Schema::hasTable('public_forms') ? DB::table('public_forms')->where('kind', 'newsletter')->where('active', true)->orderBy('id')->value('id') : null;
            DB::table('system_meta')->insert(['key' => 'newsletter_enabled', 'value' => $form !== null ? '1' : '0', 'created_at' => now(), 'updated_at' => now()]);
            DB::table('system_meta')->updateOrInsert(['key' => 'newsletter_form_id'], ['value' => $form !== null ? (string) $form : null, 'created_at' => now(), 'updated_at' => now()]);
        }
    }
};
