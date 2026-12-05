<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * P41 (package 09): families are not stored since 0.34, so the sign-up form no longer speaks of a "family account". A sign-up
 * form that still has exactly the title it was installed with gets the new one in the same language; a title somebody chose
 * stays. Upgrade-only.
 */
return new class extends Migration
{
    private const array TITLES = [
        'Familienkonto anlegen' => 'Als erziehungsberechtigte Person registrieren',
        'Create a family account' => 'Sign up as a legal guardian',
    ];

    public function up(): void
    {
        if (! Schema::hasTable('public_forms')) {
            return;
        }
        foreach (DB::table('public_forms')->where('kind', 'signup')->orderBy('id')->get(['id', 'title']) as $form) {
            $title = is_string($form->title) ? json_decode($form->title, true) : null;
            if (is_string($title) && isset(self::TITLES[$title])) {
                DB::table('public_forms')->where('id', $form->id)->update(['title' => json_encode(self::TITLES[$title], JSON_UNESCAPED_UNICODE)]);
            }
        }
    }
};
