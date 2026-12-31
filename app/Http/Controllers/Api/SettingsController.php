<?php

namespace App\Http\Controllers\Api;

use App\Models\DocumentTemplate;
use App\Support\Accounting\Accounting;
use App\Support\Accounting\FourEyes;
use App\Support\Accounting\Retention;
use App\Support\Api\ApiContext;
use App\Support\Audit\Audit;
use App\Support\Automations\Approvals;
use App\Support\Backup\RemoteBackup;
use App\Support\Countries;
use App\Support\Documents\DocumentTemplates;
use App\Support\Finance\Currency;
use App\Support\Finance\Invoices;
use App\Support\Input\EmailWithDomain;
use App\Support\Mail\Letters;
use App\Support\Mail\Newsletter;
use App\Support\Organisation\Logo;
use App\Support\People\Children;
use App\Support\Places\Places;
use App\Support\Settings;
use App\Support\Webhooks\Webhooks;
use Dedoc\Scramble\Attributes\BodyParameter;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Settings, also "Use children and legal guardians", the switches of the accounting ("Use accounting", "Use cost centres", "Use funds", "Use budgets") and the four-eyes principle of
 * expense claims, the colour of the mails, and the settings of the invoices (number format and next number, which template prints what). Scope: settings:write; the
 * switches of the accounting and the settings of the invoices also finance:write, as treasurers change them in the admin interface. The settings in INTERFACE_ONLY are
 * changed only in the admin interface: bank data, public address, mail test mode, time zone, reverse proxy and AI settings could be misused to redirect payments, logins
 * or data, the retention periods let the nightly run delete data, and the age of the own login, the rights of the own events, the updates and the secrets of the backups
 * stay with the pages of the interface. The retention periods of receipt files and IBAN copies are part of the answer (read only).
 */
class SettingsController extends ApiController
{
    private const array RULES = [
        'organisation_name' => ['required', 'string', 'max:70'], 'organisation_address' => ['nullable', 'string', 'max:500'], 'organisation_email' => ['nullable', 'email'],
        'organisation_website' => ['nullable', 'url'], 'privacy_policy_url' => ['nullable', 'url', 'max:500'], 'organisation_footer' => ['nullable', 'string', 'max:1000'],
        'organisation_country' => ['nullable', 'string', 'max:2'], 'currency' => ['required', 'in:EUR,CHF'], 'logo' => ['nullable', 'string'],
        'mail_color' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
        'invoice_number_format' => ['required', 'string', 'max:100'], 'invoice_next_number' => ['required', 'integer', 'min:1', 'max:999999999'],
        'invoice_due_days' => ['required', 'integer', 'min:0', 'max:365'], 'invoice_reminder_days_before' => ['nullable', 'integer', 'min:0', 'max:365'],
        'invoice_overdue_days' => ['nullable', 'regex:/^\d+(\s*,\s*\d+)*$/'], 'invoice_attach_paid' => ['required', 'boolean'],
        'use_children' => ['required', 'boolean'], 'use_letters' => ['required', 'boolean'], Places::SETTING => ['required', 'boolean'],
        Webhooks::SETTING => ['required', 'boolean'],
        'digest_time' => ['nullable', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'], 'approval_days' => ['nullable', 'integer', 'min:1', 'max:60'],
        'approval_summary_time' => ['nullable', 'regex:/^\s*(([01]\d|2[0-3]):[0-5]\d(\s*,\s*([01]\d|2[0-3]):[0-5]\d)*)?\s*$/'],
        'use_accounting' => ['required', 'boolean'], 'use_cost_centers' => ['required', 'boolean'], 'use_funds' => ['required', 'boolean'],
        'use_budgets' => ['required', 'boolean'],
        'use_expenses' => ['required', 'boolean'], 'use_balance_sheet' => ['required', 'boolean'],
        'expense_four_eyes' => ['required', 'boolean'],
    ];

    /** What is stored when one of these settings is emptied: no summary of approvals, no reminders. */
    private const array OFF = ['approval_summary_time' => '', 'invoice_reminder_days_before' => '0', 'invoice_overdue_days' => ''];

    /**
     * Settings that are changed only in the admin interface, with the reason; PATCH answers 422 for them. The
     * retention periods and the other settings that let Kasmin delete something belong here, as do the settings that
     * could redirect payments, logins or data.
     */
    public const INTERFACE_ONLY = [
        'organisation_iban' => 'bank data', 'organisation_bic' => 'bank data', 'organisation_bank' => 'bank data',
        'public_url' => 'address of logins and links', 'mail_test_address' => 'all mails go there',
        'timezone' => 'time zone in which times are shown and entered', 'ai_processing' => 'AI setting',
        Retention::RECEIPT_YEARS => 'deletes receipt files', Retention::IBAN_DAYS => 'deletes IBAN copies',
        'retention_health_years' => 'deletes health data', 'retention_invoice_years' => 'deletes invoices and payments of anonymised people',
        'retention_audit_years' => 'deletes the audit log', 'audit_ip_days' => 'deletes IP addresses of the audit log', 'retention_mail_years' => 'deletes the mail log',
        'backup_keep' => 'deletes backups', RemoteBackup::ENABLED => 'whether backups leave the server', 'backup_remote_url' => 'address of backups', 'backup_remote_user' => 'address of backups',
        // Which headers give the address of the browser – a wrong value would let anybody claim any address (limits, audit log).
        'proxy_enabled' => 'trusted proxy headers', 'proxy_type' => 'trusted proxy headers', 'proxy_addresses' => 'trusted proxy headers',
        // Who logs in (the age: administrators only, on the page of the global settings) and how long rights last: only in the admin interface.
        'min_login_age' => 'age from which children log in themselves', 'own_event_days' => 'how long a role for the own events keeps its rights',
        // The program itself and the secrets of the backups, as on the page of the global settings (administrators).
        'auto_update' => 'updates of the program', 'auto_update_days' => 'updates of the program', 'auto_update_time' => 'updates of the program',
        'default_locale' => 'language of the installation', 'backup_passphrase' => 'secret of the backups', 'backup_remote_password' => 'secret of the backups',
    ];

    /** Settings that have an endpoint of their own: PATCH /settings answers 422 and names it. */
    public const array ELSEWHERE = [
        'newsletter_ask' => 'PATCH /newsletter (ask)', Newsletter::ENABLED => 'PATCH /newsletter (enabled)', Newsletter::FORM => 'PATCH /newsletter (form)',
    ];

    /** The retention periods of the accounting: read only, shown as numbers (null = kept for good). */
    private const array RETENTION = [Retention::RECEIPT_YEARS, Retention::IBAN_DAYS];

    /**
     * Settings that finance:write changes as well as settings:write, as treasurers do in the admin interface: the
     * switches of the page of the accounting settings – "Use accounting", "Use cost centres", "Use funds", "Use budgets", "Use expense claims" and "Fixed assets and deferrals".
     */
    public const FINANCE = ['use_accounting', 'use_cost_centers', 'use_funds', Accounting::BUDGETS, Accounting::EXPENSES, Accounting::BALANCE_SHEET];

    /**
     * The settings of the invoices, which treasurers change in the admin interface as well (finance:write or settings:write): number
     * format and next number, due days, reminders, the paid invoice attached, and which template prints what.
     *
     * @return list<string>
     */
    public static function invoiceKeys(): array
    {
        return ['invoice_number_format', 'invoice_next_number', 'invoice_due_days', 'invoice_reminder_days_before', 'invoice_overdue_days', 'invoice_attach_paid',
            ...self::templateKeys()];
    }

    /** @return list<string> the settings of the templates by purpose (document_template_invoice …): the id of a template, or null */
    private static function templateKeys(): array
    {
        return array_map(DocumentTemplates::setting(...), array_keys(DocumentTemplates::PURPOSES));
    }

    /** @return array<string, list<mixed>> */
    private static function rules(): array
    {
        $rules = self::RULES;
        $rules['organisation_email'][] = new EmailWithDomain(Settings::get('organisation_email'));
        foreach (array_keys(DocumentTemplates::PURPOSES) as $purpose) {
            // The template of the invoices and of the letters is always set, as on the page; the others fall back to it.
            $rules[DocumentTemplates::setting($purpose)] = [in_array($purpose, ['invoice', 'letter'], true) ? 'required' : 'nullable', 'integer'];
        }

        return $rules;
    }

    /** The settings that can be changed with the API, and the retention periods of receipt files and IBAN copies (read only). */
    public function index(): JsonResponse
    {
        $this->scope('settings:write');

        return $this->current();
    }

    private function current(): JsonResponse
    {
        $keys = array_keys(self::rules());
        $data = array_map(fn (string $key) => Settings::get($key), array_combine($keys, $keys));
        $data[Logo::SETTING] = Logo::url(); // Its public address (PATCH takes base64 data)
        $data['invoice_next_number'] = Invoices::nextNumber(); // of the current year when the numbers start anew every year
        foreach (self::templateKeys() as $key) {
            $data[$key] = is_numeric($data[$key]) && (int) $data[$key] > 0 ? (int) $data[$key] : null;
        }
        // Invoices and letters always print with a template: the one in use, so that GET can be sent back as it is.
        foreach (['invoice', 'letter'] as $purpose) {
            $data[DocumentTemplates::setting($purpose)] ??= DocumentTemplates::for($purpose)->id;
        }

        return response()->json(['data' => [...$data, ...array_combine(self::RETENTION, [Retention::receiptYears(), Retention::ibanDays()])]]);
    }

    /**
     * Changes settings. For a token of AI assistants, expense_four_eyes (expense claims approved by a second person) also needs the scope approvals:decide.
     * The four-eyes principle is switched on only with at least two people who can approve. The settings that are
     * changed only in the admin interface (bank data, retention periods, the age of the own login, the rights of the own
     * events …) answer 422 with the list and the reason of each; those of the newsletter name PATCH /newsletter. A request that only
     * changes the switches of the accounting settings (use_accounting, use_cost_centers, use_funds, use_budgets, use_expenses,
     * use_balance_sheet) and the settings of the invoices needs settings:write or finance:write (as treasurers in the admin
     * interface); its answer is the settings as well.
     *
     * @throws AuthorizationException
     */
    #[BodyParameter('currency', 'The currency of every amount, EUR or CHF: only until something is invoiced, paid or booked (422). Nothing is converted.', type: 'string')]
    #[BodyParameter('use_children', 'Use children and legal guardians (0.34): off only while nobody has a running legal guardian (422 with the number of links).', type: 'boolean')]
    #[BodyParameter('use_letters', 'Use letters by post for people without e-mail: off only while no letter waits (422 with their number).', type: 'boolean')]
    #[BodyParameter('use_place_directory', 'Suggest the town for a postal code and the postal codes for a town wherever an address is typed (see GET /places).', type: 'boolean')]
    #[BodyParameter('use_webhooks', 'Use webhooks (off by default): off, their endpoints answer 409, nothing is sent and no automation calls one; what is stored stays. Off only while no active automation has a step that calls a webhook (422 with their names).', type: 'boolean')]
    #[BodyParameter('use_accounting', 'Use accounting (0.33): off, Kasmin only invoices. Off only while nothing is booked and no expense claim or supplier invoice is open.', type: 'boolean')]
    #[BodyParameter('use_cost_centers', 'Use cost centres: switched on at once; a new cost centre counts from now on, nothing booked so far changes.', type: 'boolean')]
    #[BodyParameter('invoice_number_format', 'Number format of invoices: needs {number}; with {year} the numbers start anew every year.', type: 'string')]
    #[BodyParameter('invoice_next_number', 'The next invoice number (of the current year when the format has {year}). A number an invoice or an archived invoice has already is skipped.', type: 'integer')]
    #[BodyParameter('mail_color', 'Colour of the buttons and the head of the mails, #rrggbb.', type: 'string')]
    #[BodyParameter('document_template_invoice', 'Id of the invoice template for every invoice (GET /document-templates); document_template_membership, _event, _reminder and _credit_note choose one for these purposes (null = the one of the invoices), document_template_letter the letter template.', type: 'integer')]
    #[BodyParameter('use_funds', 'Use funds (needs cost centres).', type: 'boolean')]
    #[BodyParameter('use_budgets', 'Use budgets (0.39): off, the budget endpoints and the report budget answer 409 and the report cost_centers has no budget columns; stored budgets stay.', type: 'boolean')]
    #[BodyParameter('use_expenses', 'Use expense claims: off, the endpoints of the expense claims answer 409 and the portal has no page for them. Off only while no claim waits for a decision or its payout.', type: 'boolean')]
    #[BodyParameter('use_balance_sheet', 'Fixed assets and deferrals, for a balance sheet: off, their endpoints answer 409 and amounts for events and membership fees of a later period count when they are booked. Off only while there is neither a fixed asset nor a deferred amount.', type: 'boolean')]
    #[BodyParameter('expense_four_eyes', 'A second person approves expense claims; on only while two people can approve. A token for AI assistants needs approvals:decide.', type: 'boolean')]
    public function update(Request $request): JsonResponse
    {
        $keys = array_keys($request->all()); // a setting that is gone was refused before (GoneFields)
        // The switches of the accounting settings and the settings of the invoices alone also with finance:write, as treasurers
        // change them in the admin interface; everything else needs settings:write.
        if ($keys === [] || array_diff($keys, [...self::FINANCE, ...self::invoiceKeys()]) !== [] || ! ApiContext::allows('finance:write')) {
            $this->scope('settings:write');
        }
        // Settings that delete something (retention periods) or redirect payments, logins or data: interface only.
        $interfaceOnly = array_values(array_intersect($keys, array_keys(self::INTERFACE_ONLY)));
        if ($interfaceOnly !== []) {
            return response()->json(['message' => (string) __('api.interface_only', ['keys' => implode(', ', $interfaceOnly)]), 'interface_only' => $interfaceOnly,
                'reasons' => array_intersect_key(self::INTERFACE_ONLY, array_flip($interfaceOnly))], 422);
        }
        $elsewhere = array_intersect_key(self::ELSEWHERE, array_flip($keys));
        if ($elsewhere !== []) {
            throw ValidationException::withMessages(array_map(fn (string $endpoint): array => ["Changed with {$endpoint}."], $elsewhere));
        }
        $rules = self::rules();
        $unknown = array_diff($keys, array_keys($rules));
        abort_if($unknown !== [], 422, 'Not available: '.implode(', ', $unknown));
        /** @var array<string, mixed> $data */
        $data = $request->validate(array_map(fn (array $rules) => ['sometimes', ...$rules], $rules));
        $this->invoiceSettings($data);
        // An AI assistant must not switch an approval off (see AutomationInput::protect).
        // A switch is compared as a switch: false sent again is no change of the stored "0".
        if (array_key_exists('expense_four_eyes', $data) && (bool) $data['expense_four_eyes'] !== Settings::bool('expense_four_eyes')) {
            ApiContext::requireApprovalRightForAi('change expense_four_eyes');
        }
        $this->accountingSwitches($data);
        // An ISO code of a country, as in the admin interface.
        if (array_key_exists('organisation_country', $data)) {
            $country = Countries::normalise($data['organisation_country']);
            if ($country !== null && ! Countries::valid($country)) {
                throw ValidationException::withMessages(['organisation_country' => [(string) __('people.country_invalid', ['code' => mb_substr($country, 0, 10)])]]);
            }
            $data['organisation_country'] = $country;
        }
        // One currency for every amount, until the first one is there.
        if (array_key_exists(Currency::SETTING, $data) && $data[Currency::SETTING] !== Currency::code() && ($why = Currency::whyStays()) !== null) {
            throw ValidationException::withMessages([Currency::SETTING => [$why]]);
        }
        // The logo as base64 (PNG or JPEG, at most 1 MB) or null to remove it; checked like an upload.
        if (array_key_exists(Logo::SETTING, $data)) {
            Logo::setFromBase64(is_string($data[Logo::SETTING]) ? $data[Logo::SETTING] : null);
            unset($data[Logo::SETTING]);
        }
        // "Use children and legal guardians": switched off only while no person has a running legal guardian.
        if (array_key_exists(Children::SETTING, $data) && ! $data[Children::SETTING] && Children::used() && ($why = Children::whyStays()) !== null) {
            throw ValidationException::withMessages([Children::SETTING => [$why]]);
        }
        if (array_key_exists(Letters::SETTING, $data) && ! (bool) $data[Letters::SETTING] && Letters::used() && ($why = Letters::whyStays()) !== null) {
            throw ValidationException::withMessages([Letters::SETTING => [$why]]);
        }
        if (array_key_exists(Webhooks::SETTING, $data) && ! (bool) $data[Webhooks::SETTING] && Webhooks::used() && ($why = Webhooks::whyStays()) !== null) {
            throw ValidationException::withMessages([Webhooks::SETTING => [$why]]);
        }
        // The four-eyes principle of expense claims needs two people who can approve.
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
        if (array_key_exists(Webhooks::SETTING, $data)) {
            Webhooks::set((bool) $data[Webhooks::SETTING], 'api'); // with the old and the new value in the audit log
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
        // Emptied means off. null would be read as the default again (Settings::get), so the value of "off" is stored.
        foreach (self::OFF as $key => $off) {
            if (array_key_exists($key, $data) && $data[$key] === null) {
                $data[$key] = $off;
            }
        }
        if (array_key_exists('approval_summary_time', $data)) {
            app(Approvals::class)->setSummaryTimes(is_string($data['approval_summary_time']) ? $data['approval_summary_time'] : ''); // as on the page
        }
        // The next number of the current year when the numbers start anew every year (with the format sent with it), as on the page.
        if (array_key_exists('invoice_next_number', $data)) {
            $format = $data['invoice_number_format'] ?? null;
            Invoices::setNextNumber(is_numeric($data['invoice_next_number']) ? (int) $data['invoice_next_number'] : 1, is_string($format) ? $format : null);
            unset($data['invoice_next_number']);
        }
        foreach (array_diff_key($data, ['approval_summary_time' => true, FourEyes::SETTING => true, 'use_accounting' => true, Currency::SETTING => true, Children::SETTING => true, Letters::SETTING => true, Webhooks::SETTING => true, Accounting::BUDGETS => true, Accounting::EXPENSES => true, Accounting::BALANCE_SHEET => true]) as $key => $value) {
            Settings::set($key, is_bool($value) ? ($value ? '1' : '0') : ($value === null ? null : (string) $value));
        }
        if (array_key_exists(FourEyes::SETTING, $data)) {
            FourEyes::set((bool) $data[FourEyes::SETTING], 'api'); // with the old and the new value in the audit log
        }
        Audit::record('settings.updated', null, null, ['section' => 'api', 'keys' => array_keys($data)]);

        return $this->current();
    }

    /**
     * The settings of the invoices are checked as on their page: a number format needs {number}; a template is one of its
     * kind (invoice templates for invoices, membership fees, events, reminders and credit notes, letter templates for letters).
     *
     * @param  array<string, mixed>  $data
     */
    private function invoiceSettings(array $data): void
    {
        if (array_key_exists('invoice_number_format', $data) && ! Invoices::validNumberFormat(is_string($data['invoice_number_format']) ? $data['invoice_number_format'] : '')) {
            throw ValidationException::withMessages(['invoice_number_format' => [(string) __('admin.settings.number_format_invalid')]]);
        }
        foreach (DocumentTemplates::PURPOSES as $purpose => $kind) {
            $id = $data[DocumentTemplates::setting($purpose)] ?? null;
            if (is_numeric($id) && ! DocumentTemplate::query()->whereKey((int) $id)->where('kind', $kind)->exists()) {
                throw ValidationException::withMessages([DocumentTemplates::setting($purpose) => ["Unknown {$kind} template: give the id of one (GET /document-templates)."]]);
            }
        }
    }

    /**
     * The switches of the accounting follow the rules of the global settings: cost centres can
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
