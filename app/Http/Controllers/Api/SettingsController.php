<?php

namespace App\Http\Controllers\Api;

use App\Support\Accounting\Accounting;
use App\Support\Accounting\Chart;
use App\Support\Accounting\CostCenterSwitch;
use App\Support\Accounting\FourEyes;
use App\Support\Accounting\Retention;
use App\Support\Api\ApiContext;
use App\Support\Audit\Audit;
use App\Support\Countries;
use App\Support\Finance\Currency;
use App\Support\Mail\Letters;
use App\Support\Organisation\PublicLogo;
use App\Support\People\Children;
use App\Support\Settings;
use Dedoc\Scramble\Attributes\BodyParameter;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Settings, also "Use children and legal guardians" (V6), the switches of the accounting ("Use accounting", "Use cost centres", "Use funds", "Use budgets") and the four-eyes principle of
 * expense claims. Scope: settings:write. The settings in INTERFACE_ONLY are changed only in the admin interface: bank data, public address, mail test mode, time zone, reverse proxy (02g) and
 * AI settings could be misused to redirect payments, logins or data, and the retention periods let the nightly run delete data (Q42). The retention periods of receipt files and
 * IBAN copies are part of the answer (read only).
 */
class SettingsController extends ApiController
{
    private const array RULES = [
        'organisation_name' => ['required', 'string', 'max:70'], 'organisation_address' => ['nullable', 'string', 'max:500'], 'organisation_email' => ['nullable', 'email'],
        'organisation_website' => ['nullable', 'url'], 'privacy_policy_url' => ['nullable', 'url', 'max:500'], 'organisation_legal_footer' => ['nullable', 'string', 'max:1000'],
        'organisation_country' => ['nullable', 'string', 'max:2'], 'currency' => ['required', 'in:EUR,CHF'], 'public_logo' => ['nullable', 'string'],
        'invoice_due_days' => ['required', 'integer', 'min:0', 'max:365'], 'invoice_reminder_days_before' => ['required', 'integer', 'min:0', 'max:365'],
        'invoice_overdue_days' => ['required', 'regex:/^\d+(\s*,\s*\d+)*$/'], 'invoice_attach_paid' => ['required', 'boolean'],
        'use_children' => ['required', 'boolean'], 'use_letters' => ['required', 'boolean'], 'mailing_approval_above' => ['required', 'integer', 'min:0', 'max:100000'],
        'digest_time' => ['nullable', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'], 'approval_days' => ['nullable', 'integer', 'min:1', 'max:60'],
        'approval_summary_time' => ['nullable', 'regex:/^\s*(([01]\d|2[0-3]):[0-5]\d(\s*,\s*([01]\d|2[0-3]):[0-5]\d)*)?\s*$/'],
        'use_accounting' => ['required', 'boolean'], 'use_cost_centers' => ['required', 'boolean'], 'use_funds' => ['required', 'boolean'],
        'use_budgets' => ['required', 'boolean'], 'use_account_numbers' => ['required', 'boolean'],
        'use_expenses' => ['required', 'boolean'], 'use_balance_sheet' => ['required', 'boolean'],
        'expense_four_eyes' => ['required', 'boolean'],
    ];

    /**
     * Settings that are changed only in the admin interface (Q42), with the reason; PATCH answers 422 for them. The
     * retention periods and the other settings that let Kasmin delete something belong here, as do the settings that
     * could redirect payments, logins or data.
     */
    public const INTERFACE_ONLY = [
        'organisation_iban' => 'bank data', 'organisation_bic' => 'bank data', 'organisation_bank' => 'bank data',
        'public_url' => 'address of logins and links', 'mail_test_address' => 'all mails go there',
        'timezone' => 'time zone in which times are shown and entered', 'ai_processing' => 'AI setting',
        Retention::RECEIPT_YEARS => 'deletes receipt files', Retention::IBAN_DAYS => 'deletes IBAN copies',
        'retention_safety_years' => 'deletes health and safety data', 'retention_invoice_years' => 'deletes invoices and payments of anonymised people',
        'retention_audit_years' => 'deletes the audit log', 'audit_ip_days' => 'deletes IP addresses of the audit log', 'retention_mail_years' => 'deletes the mail log',
        'backup_keep' => 'deletes backups', 'backup_remote_url' => 'address of backups', 'backup_remote_user' => 'address of backups',
        // 02g: which headers give the address of the browser – a wrong value would let anybody claim any address (limits, audit log).
        'proxy_enabled' => 'trusted proxy headers', 'proxy_type' => 'trusted proxy headers', 'proxy_addresses' => 'trusted proxy headers',
    ];

    /** The retention periods of the accounting: read only, shown as numbers (null = kept for good). */
    private const array RETENTION = [Retention::RECEIPT_YEARS, Retention::IBAN_DAYS];

    /** Settings that decide whether an approval is needed; a token for AI assistants also needs approvals:decide (on REST as on MCP). */
    private const array APPROVALS = ['mailing_approval_above', 'expense_four_eyes'];

    /**
     * Settings that finance:write changes as well as settings:write, as treasurers do in the admin interface (Q47): the
     * switches of the page of the accounting settings – "Use accounting", "Use account numbers" (package 19) and, since N5,
     * "Use cost centres", "Use funds" and "Use budgets", since N11 "Use expense claims" and "Fixed assets and deferrals".
     */
    public const FINANCE = ['use_accounting', 'use_account_numbers', 'use_cost_centers', 'use_funds', Accounting::BUDGETS, Accounting::EXPENSES, Accounting::BALANCE_SHEET];

    /** The settings that can be changed with the API, and the retention periods of receipt files and IBAN copies (read only, Q42). */
    public function index(): JsonResponse
    {
        $this->scope('settings:write');

        return $this->current();
    }

    private function current(): JsonResponse
    {
        $data = array_map(fn (string $key) => Settings::get($key), array_combine(array_keys(self::RULES), array_keys(self::RULES)));
        $data[PublicLogo::SETTING] = PublicLogo::url(); // 247B: its public address (PATCH takes base64 data)

        return response()->json(['data' => [...$data, ...array_combine(self::RETENTION, [Retention::receiptYears(), Retention::ibanDays()])]]);
    }

    /**
     * Changes settings. For a token of AI assistants, mailing_approval_above (from how many recipients a mailing needs an
     * approval) and expense_four_eyes (expense claims approved by a second person) also need the scope approvals:decide.
     * The four-eyes principle is switched on only with at least two people who can approve. The settings that are
     * changed only in the admin interface (bank data, retention periods …, BREAKING 0.40 for the retention periods of
     * receipt files and IBAN copies) answer 422 with the list. A request that only changes the switches of the
     * accounting settings (use_accounting, use_account_numbers, use_cost_centers, use_funds, use_budgets, use_expenses, use_balance_sheet) needs settings:write
     * or finance:write (Q47, N5: as treasurers in the admin interface); its answer is the
     * settings as well.
     *
     * @throws AuthorizationException
     */
    #[BodyParameter('currency', 'The currency of every amount, EUR or CHF (N11): only until something is invoiced, paid or booked (422). Nothing is converted.', type: 'string')]
    #[BodyParameter('use_children', 'Use children and legal guardians (V6, 0.34): off only while nobody has a running legal guardian (422 with the number of links).', type: 'boolean')]
    #[BodyParameter('use_letters', 'Use letters by post for people without e-mail (N11): off only while no letter waits (422 with their number).', type: 'boolean')]
    #[BodyParameter('use_accounting', 'Use accounting (0.33): off, Kasmin only invoices. Off only while nothing is booked and no expense claim or supplier invoice is open.', type: 'boolean')]
    #[BodyParameter('use_cost_centers', 'Use cost centres. Switched on later while series have no cost centre or booking lines with an event would move (0.42): 422 – use POST /accounting/cost-centers/switch-on with its preview.', type: 'boolean')]
    #[BodyParameter('use_funds', 'Use funds (needs cost centres).', type: 'boolean')]
    #[BodyParameter('use_budgets', 'Use budgets (0.39): off, the budget endpoints and the report budget answer 409 and the report cost_centers has no budget columns; stored budgets stay.', type: 'boolean')]
    #[BodyParameter('use_expenses', 'Use expense claims (N11): off, the endpoints of the expense claims answer 409 and the portal has no page for them. Off only while no claim waits for a decision or its payout.', type: 'boolean')]
    #[BodyParameter('use_balance_sheet', 'Fixed assets and deferrals, for a balance sheet (N11): off, their endpoints answer 409 and amounts for events and membership fees of a later period count when they are booked. Off only while there is neither a fixed asset nor a deferred amount.', type: 'boolean')]
    #[BodyParameter('use_account_numbers', 'Use account numbers (package 19): off, the numbers of the accounts are kept but not shown; on for the export to accounting software (layout bmd_datev). Also with finance:write.', type: 'boolean')]
    #[BodyParameter('expense_four_eyes', 'A second person approves expense claims; on only while two people can approve. A token for AI assistants needs approvals:decide.', type: 'boolean')]
    public function update(Request $request): JsonResponse
    {
        $keys = array_keys($request->all());
        // Q47, N5: the switches of the accounting settings alone also with finance:write; everything else needs settings:write.
        if ($keys === [] || array_diff($keys, self::FINANCE) !== [] || ! ApiContext::allows('finance:write')) {
            $this->scope('settings:write');
        }
        // Q42: settings that delete something (retention periods) or redirect payments, logins or data: interface only.
        $interfaceOnly = array_values(array_intersect($keys, array_keys(self::INTERFACE_ONLY)));
        if ($interfaceOnly !== []) {
            return response()->json(['message' => (string) __('api.interface_only', ['keys' => implode(', ', $interfaceOnly)]), 'interface_only' => $interfaceOnly], 422);
        }
        $unknown = array_diff($keys, array_keys(self::RULES));
        abort_if($unknown !== [], 422, 'Not available: '.implode(', ', $unknown));
        $data = $request->validate(array_map(fn (array $rules) => ['sometimes', ...$rules], self::RULES));
        // An AI assistant must not switch an approval off (X05, MI12; see AutomationInput::protect).
        foreach (self::APPROVALS as $key) {
            // A switch is compared as a switch: false sent again is no change of the stored "0".
            $changed = array_key_exists($key, $data) && (in_array('boolean', self::RULES[$key], true)
                ? (bool) $data[$key] !== Settings::bool($key) : (string) $data[$key] !== (string) Settings::get($key));
            if ($changed) {
                ApiContext::requireApprovalRightForAi("change {$key}");
            }
        }
        $this->accountingSwitches($data);
        // G6: an ISO code of a country, as in the admin interface.
        if (array_key_exists('organisation_country', $data)) {
            $country = Countries::normalise($data['organisation_country']);
            if ($country !== null && ! Countries::valid($country)) {
                throw ValidationException::withMessages(['organisation_country' => [(string) __('people.country_invalid', ['code' => mb_substr($country, 0, 10)])]]);
            }
            $data['organisation_country'] = $country;
        }
        // N11 (F37): one currency for every amount, until the first one is there.
        if (array_key_exists(Currency::SETTING, $data) && $data[Currency::SETTING] !== Currency::code() && ($why = Currency::whyStays()) !== null) {
            throw ValidationException::withMessages([Currency::SETTING => [$why]]);
        }
        // 247B: the public logo as base64 (PNG, JPEG or WebP, at most 1 MB) or null to remove it; checked like an upload.
        if (array_key_exists(PublicLogo::SETTING, $data)) {
            PublicLogo::setFromBase64(is_string($data[PublicLogo::SETTING]) ? $data[PublicLogo::SETTING] : null);
            unset($data[PublicLogo::SETTING]);
        }
        // "Use children and legal guardians" (V6): switched off only while no person has a running legal guardian.
        if (array_key_exists(Children::SETTING, $data) && ! $data[Children::SETTING] && Children::used() && ($why = Children::whyStays()) !== null) {
            throw ValidationException::withMessages([Children::SETTING => [$why]]);
        }
        if (array_key_exists(Letters::SETTING, $data) && ! (bool) $data[Letters::SETTING] && Letters::used() && ($why = Letters::whyStays()) !== null) {
            throw ValidationException::withMessages([Letters::SETTING => [$why]]);
        }
        // The four-eyes principle of expense claims needs two people who can approve (R34).
        if (($data['expense_four_eyes'] ?? false) && ! FourEyes::on() && ($why = FourEyes::whyNot()) !== null) {
            throw ValidationException::withMessages(['expense_four_eyes' => [$why]]);
        }
        if (array_key_exists('use_accounting', $data)) {
            Accounting::set((bool) $data['use_accounting'], 'api'); // with the old and the new value in the audit log
        }
        if (array_key_exists(Currency::SETTING, $data)) {
            Currency::set(is_string($data[Currency::SETTING]) ? $data[Currency::SETTING] : '', 'api'); // with the old and the new value in the audit log
        }
        if (array_key_exists(Children::SETTING, $data)) {
            Children::set((bool) $data[Children::SETTING], 'api'); // with the old and the new value in the audit log
        }
        if (array_key_exists(Letters::SETTING, $data)) {
            Letters::set((bool) $data[Letters::SETTING], 'api'); // with the old and the new value in the audit log
        }
        if (array_key_exists(Accounting::BUDGETS, $data)) {
            Accounting::setBudgets((bool) $data[Accounting::BUDGETS], 'api'); // with the old and the new value in the audit log
        }
        if (array_key_exists(Accounting::EXPENSES, $data)) {
            Accounting::setExpenses((bool) $data[Accounting::EXPENSES], 'api');
        }
        if (array_key_exists(Accounting::BALANCE_SHEET, $data)) {
            Accounting::setBalanceSheet((bool) $data[Accounting::BALANCE_SHEET], 'api');
        }
        if (array_key_exists(Chart::NUMBERS, $data)) {
            Chart::setNumbers((bool) $data[Chart::NUMBERS], 'api'); // with the old and the new value in the audit log
        }
        foreach (array_diff_key($data, [FourEyes::SETTING => true, 'use_accounting' => true, Currency::SETTING => true, Children::SETTING => true, Letters::SETTING => true, Accounting::BUDGETS => true, Accounting::EXPENSES => true, Accounting::BALANCE_SHEET => true, Chart::NUMBERS => true]) as $key => $value) {
            Settings::set($key, is_bool($value) ? ($value ? '1' : '0') : ($value === null ? null : (string) $value));
        }
        if (array_key_exists(FourEyes::SETTING, $data)) {
            FourEyes::set((bool) $data[FourEyes::SETTING], 'api'); // with the old and the new value in the audit log
        }
        Audit::record('settings.updated', null, null, ['section' => 'api', 'keys' => array_keys($data)]);

        return $this->current();
    }

    /**
     * The switches of the accounting follow the rules of the global settings (E1e.5, E1f.1, E1h.2): cost centres can
     * be switched off only with one cost centre that carries its result and without funds; funds need cost centres
     * and can be switched off only with the general fund alone.
     *
     * @param  array<string, mixed>  $data
     */
    private function accountingSwitches(array $data): void
    {
        // "Use accounting" (0.33): switched off only while nothing is booked and no claim or supplier invoice is open.
        if (array_key_exists('use_accounting', $data) && ! $data['use_accounting'] && Accounting::used() && ($why = Accounting::whyAccountingStays()) !== null) {
            throw ValidationException::withMessages(['use_accounting' => [$why]]);
        }
        if (array_key_exists(Accounting::EXPENSES, $data) && ! (bool) $data[Accounting::EXPENSES] && Accounting::expenses() && ($why = Accounting::whyExpensesStay()) !== null) {
            throw ValidationException::withMessages([Accounting::EXPENSES => [$why]]);
        }
        if (array_key_exists(Accounting::BALANCE_SHEET, $data) && ! (bool) $data[Accounting::BALANCE_SHEET] && Accounting::balanceSheet() && ($why = Accounting::whyBalanceSheetStays()) !== null) {
            throw ValidationException::withMessages([Accounting::BALANCE_SHEET => [$why]]);
        }
        if (array_key_exists('use_cost_centers', $data) && ! $data['use_cost_centers'] && Accounting::costCenters() && ($why = Accounting::whyCostCentersStay()) !== null) {
            throw ValidationException::withMessages(['use_cost_centers' => [$why]]);
        }
        // Q38 (0.42): switched on later, cost centres are created for the series and booking lines moved – only with the preview
        // of POST /accounting/cost-centers/switch-on; here only when there is nothing to do.
        if (($data['use_cost_centers'] ?? false) && ! Accounting::costCenters() && Accounting::used() && app(CostCenterSwitch::class)->hasWork()) {
            throw ValidationException::withMessages(['use_cost_centers' => [(string) __('accounting.cost_center_switch.api_refused')]]);
        }
        if (! array_key_exists('use_funds', $data)) {
            return;
        }
        if ($data['use_funds'] && ! (bool) ($data['use_cost_centers'] ?? Accounting::costCenters())) {
            throw ValidationException::withMessages(['use_funds' => [(string) __('accounting.switch.cost_centers_first')]]);
        }
        if (! $data['use_funds'] && Accounting::funds() && ($why = Accounting::whyFundsStay()) !== null) {
            throw ValidationException::withMessages(['use_funds' => [$why]]);
        }
    }
}
