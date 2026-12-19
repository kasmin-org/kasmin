<?php

namespace App\Support\Install;

use App\Models\PersonField;
use App\Models\PublicForm;
use App\Support\Accounting\AccountingDefaults;
use App\Support\Documents\DocumentTemplates;
use App\Support\Mail\Newsletter;
use App\Support\People\CoreFields;
use App\Support\Settings;

/**
 * What every installation has from the start, whatever standard content was chosen (also none) – in the language in use:
 *
 * - the chart of accounts with its groups, the default fund and the default cost centre,
 * - the standard templates of invoices and letters,
 * - the fixed fields of a person (CoreFields),
 * - the sign-up form for legal guardians, switched off (B16),
 * - the automations about invoices and membership fees,
 * - the newsletter, switched off.
 *
 * The migrations only create tables (N11, 51). Safe to call again: what is there stays as it is. The tests seed their database
 * with it (DatabaseSeeder).
 */
final class BaseContent
{
    /** Automations of every installation, also without standard content. */
    public const array AUTOMATIONS = ['payment_reminders', 'payment_followup', 'invoice_corrections', 'membership_invoices',
        'membership_period_invoices', 'joining_fee_invoices', 'membership_nonpayment'];

    public static function install(): void
    {
        AccountingDefaults::install();
        DocumentTemplates::installStandard();
        self::coreFields();
        self::signUpForm();
        foreach (self::AUTOMATIONS as $key) {
            AutomationDefaults::create($key);
        }
        if (Settings::get(Newsletter::ENABLED) === null) {
            Settings::set(Newsletter::ENABLED, '0');
        }
    }

    private static function coreFields(): void
    {
        foreach (CoreFields::KEYS as $i => $key) {
            if (PersonField::query()->withoutGlobalScope(PersonField::CUSTOM)->where('key', CoreFields::PREFIX.$key)->doesntExist()) {
                CoreFields::defaultRow($key, $i)->saveQuietly();
            }
        }
        CoreFields::flush();
    }

    private static function signUpForm(): void
    {
        if (PublicForm::query()->where('kind', 'signup')->exists()) {
            return;
        }
        $slug = PublicForm::slugFrom(__('public.signup_slug'));
        PublicForm::query()->create(['kind' => 'signup', 'slug' => $slug !== '' && ! PublicForm::slugTaken($slug) ? $slug : 'sign-up', 'title' => __('public.signup_title'),
            'active' => false, 'needs_approval' => false, 'ask_newsletter' => true]);
    }
}
