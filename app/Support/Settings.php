<?php

namespace App\Support;

use App\Support\Audit\Audit;
use App\Support\Input\EmailAddress;
use Illuminate\Support\Facades\DB;

/**
 * Global settings (S01) stored as key/value pairs in `system_meta`. Values are strings; helpers convert.
 */
class Settings
{
    /** The settings with an e-mail address: stored in one spelling (N6, App\Support\Input\EmailAddress). */
    public const array EMAILS = ['organisation_email', 'mail_test_address', 'mail_test_address_last', 'initial_admin_email'];

    /** Organisation and invoice settings with their defaults. */
    public const DEFAULTS = [
        'organisation_name' => null,
        'organisation_address' => '',
        'organisation_email' => '',
        'organisation_website' => '',
        'privacy_policy_url' => '',       // G38: the privacy policy, linked at the consent of the public forms
        'organisation_country' => '',     // G6: the country of the organisation, proposed for a new person (ISO code)
        'currency' => 'EUR',              // N11 (F37): the currency of every amount, EUR or CHF (Currency)
        'public_logo' => '',              // 247B: the public logo (path in its folder), head of the portal and the public forms
        'organisation_iban' => '',
        'organisation_bic' => '',
        'organisation_bank' => '',
        'organisation_legal_footer' => '',
        'invoice_number_format' => 'R{number}',
        'invoice_next_number' => '1',
        'invoice_number_per_year' => '0',
        'invoice_due_days' => '14',
        'invoice_attach_paid' => '1',
        'invoice_reminder_days_before' => '3',
        'invoice_overdue_days' => '7,21',
        'own_event_days' => '180',        // RO01: roles for the own events count this long after the end
        'use_children' => '1',             // V6 (0.34): off = no legal guardians, no children in the portal, no sibling discount
        'use_letters' => '0',              // N11 (34): letters by post for people without e-mail (Letters)
        'min_login_age' => '14',           // PE04
        'guardian_until_age' => '18',      // PE05
        'own_registrations' => 'hidden',   // PE05a: hidden, informed, visible
        'newsletter_ask' => '1',           // CO02
        'gender_note_female' => '',        // PE09: text below the choice of the gender of a child
        'gender_note_male' => '',
        'gender_note_diverse' => null,     // null = the text of the language files (in both languages)
        'retention_safety_years' => '7', // CO01
        'retention_invoice_years' => '7',
        'public_url' => '',
        'backup_keep' => '7',
        'backup_remote_url' => '',      // N07: WebDAV folder (https)
        'backup_remote_user' => '',
        'mail_logo' => '',
        'mail_color' => '#187f22',       // MT06; package 09: darker than the logo green, white text 5.1:1 (WCAG AA)
        'mail_footer' => '',
        'audit_ip_days' => '30',         // AU03; 0 = never shortened
        'retention_audit_years' => '10', // AU05; 0 = kept for good
        'retention_mail_years' => '0',   // ML05; 0 = as long as the person exists
        'auto_update' => '1',            // UP03
        'auto_update_days' => '10',
        'auto_update_time' => '05:00',  // 0.47.2: the check of GitHub runs a few minutes before
        'mail_test_address' => '',       // MS08: all mails go here
        'mail_test_address_last' => '',  // 46B: the address of the test mode last used, offered when it is switched on again
        'mailing_approval_above' => '50', // MM07; 0 = never
        'timezone' => null, // UTC; times are shown and entered in this time zone and stored in UTC (package 11): it can be changed at any time
        'digest_time' => null,
        'approval_days' => null,
        'approval_summary_time' => '07:00', // AT06: one mail with all open approvals at this time; several times with commas; empty = each request at once
        'ai_processing' => 'none', // none, non_confidential, all (MI12)
        'use_accounting' => '1', // 0.33: off = only invoicing (invoices, payments, refunds), no periods, bookings, expense claims, reports
        'use_account_numbers' => '0', // package 19: show the numbers of the accounts (the export for accounting software needs them)
        'use_budgets' => '0', // 0.39 (Q3b): budgets of the periods; the installer asks
        'use_expenses' => '0', // N11 (F33): expense claims of the team, in the portal and in the accounting
        'use_balance_sheet' => '0', // N11 (F39): fixed assets with depreciation, and amounts for later periods wait for them
        'expense_four_eyes' => '0', // E1d.3: a second person approves expense claims
        'retention_receipt_years' => '7', // R38: receipt files of expense claims and typed bookings; "never" = kept for good
        'retention_iban_days' => '60', // R38, Q17: IBAN copies of paid expense claims, deleted once the bank statement confirms the payout, at the latest these days after it; "never" = kept for good
        'proxy_enabled' => '0', // 02g: behind a reverse proxy or Cloudflare (App\Support\Proxy\Proxy)
        'proxy_type' => null, // cloudflare, nginx, apache, caddy, traefik, haproxy, other
        'proxy_addresses' => '', // the addresses of a proxy of the server (IP addresses and ranges)
    ];

    /** @var array<string, string|null> */
    private static array $cache = [];

    public static function get(string $key, ?string $default = null): ?string
    {
        if (! array_key_exists($key, self::$cache)) {
            try {
                self::$cache[$key] = DB::table('system_meta')->where('key', $key)->value('value');
            } catch (\Throwable) {
                return $default ?? self::DEFAULTS[$key] ?? null;
            }
        }

        return self::$cache[$key] ?? $default ?? self::DEFAULTS[$key] ?? null;
    }

    /**
     * PE09: the note shown below the gender of a child, per gender; an empty text shows nothing.
     *
     * @return array<string, string>
     */
    public static function genderNotes(): array
    {
        $notes = [];
        foreach (['female', 'male', 'diverse'] as $gender) {
            $text = trim((string) (self::get('gender_note_'.$gender) ?? ($gender === 'diverse' ? __('portal.gender_note_diverse') : '')));
            if ($text !== '') {
                $notes[$gender] = $text;
            }
        }

        return $notes;
    }

    public static function int(string $key): int
    {
        return (int) self::get($key);
    }

    public static function bool(string $key): bool
    {
        return in_array(self::get($key), ['1', 'true', 'yes'], true);
    }

    /** @return list<int> */
    public static function intList(string $key): array
    {
        return array_values(array_filter(array_map(intval(...), explode(',', (string) self::get($key))), fn (int $v) => $v > 0));
    }

    public static function set(string $key, ?string $value): void
    {
        if (in_array($key, self::EMAILS, true) && $value !== null) {
            $value = EmailAddress::normalise($value);
        }
        // In one statement: looking for the row first would miss one that somebody else has just added.
        DB::table('system_meta')->upsert([['key' => $key, 'value' => $value, 'created_at' => now(), 'updated_at' => now()]], ['key'], ['value', 'updated_at']);
        self::$cache[$key] = $value;
    }

    /**
     * Switches a setting that is on or off (N5: a switch that takes effect at once), with the old and the new value in the
     * audit log when it changes.
     */
    public static function setSwitch(string $key, bool $on, string $section): void
    {
        $before = self::bool($key);
        self::set($key, $on ? '1' : '0');
        if ($before !== $on) {
            Audit::record('settings.switch_changed', null, [$key => ['old' => $before, 'new' => $on]], ['section' => $section]);
        }
    }

    public static function flush(): void
    {
        self::$cache = [];
    }
}
