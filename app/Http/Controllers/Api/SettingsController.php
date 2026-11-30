<?php

namespace App\Http\Controllers\Api;

use App\Support\Accounting\Accounting;
use App\Support\Accounting\CostCenterSwitch;
use App\Support\Accounting\FourEyes;
use App\Support\Accounting\Retention;
use App\Support\Api\ApiContext;
use App\Support\Audit\Audit;
use App\Support\People\Children;
use App\Support\Settings;
use Dedoc\Scramble\Attributes\BodyParameter;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Settings, also "Use children and legal guardians" (V6), the switches of the accounting ("Use accounting", "Use cost centres", "Use funds", "Use budgets"), the four-eyes principle of expense
 * claims and the retention of receipt files and IBAN copies. Scope: settings:write. Bank data, public address, mail test mode, embedding and AI settings are not available
 * here: they could be misused to redirect payments, logins or data.
 */
class SettingsController extends ApiController
{
    private const RULES = [
        'organisation_name' => ['required', 'string', 'max:70'], 'organisation_address' => ['nullable', 'string', 'max:500'], 'organisation_email' => ['nullable', 'email'],
        'organisation_website' => ['nullable', 'url'], 'organisation_legal_footer' => ['nullable', 'string', 'max:1000'],
        'invoice_due_days' => ['required', 'integer', 'min:0', 'max:365'], 'invoice_reminder_days_before' => ['required', 'integer', 'min:0', 'max:365'],
        'invoice_overdue_days' => ['required', 'regex:/^\d+(\s*,\s*\d+)*$/'], 'invoice_attach_paid' => ['required', 'boolean'],
        'max_guardians' => ['required', 'integer', 'min:1', 'max:20'], 'use_children' => ['required', 'boolean'], 'mailing_approval_above' => ['required', 'integer', 'min:0', 'max:100000'],
        'digest_time' => ['nullable', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'], 'approval_days' => ['nullable', 'integer', 'min:1', 'max:60'],
        'approval_summary_time' => ['nullable', 'regex:/^\s*(([01]\d|2[0-3]):[0-5]\d(\s*,\s*([01]\d|2[0-3]):[0-5]\d)*)?\s*$/'],
        'use_accounting' => ['required', 'boolean'], 'use_cost_centers' => ['required', 'boolean'], 'use_funds' => ['required', 'boolean'],
        'use_budgets' => ['required', 'boolean'],
        'expense_four_eyes' => ['required', 'boolean'],
        // R38: null = kept for good; a change that lets the nightly run delete more needs the numbers repeated as confirmation.
        'retention_receipt_years' => ['nullable', 'integer', 'min:1', 'max:30'], 'retention_iban_days' => ['nullable', 'integer', 'min:0', 'max:3650'],
    ];

    /** The retention periods of the accounting: stored through Retention, shown as numbers (null = kept for good). */
    private const RETENTION = [Retention::RECEIPT_YEARS, Retention::IBAN_DAYS];

    /** The confirmation of a shorter retention: the numbers of the refusal, repeated. */
    private const CONFIRM = ['confirm_receipt_files', 'confirm_iban_copies'];

    /** Settings that decide whether an approval is needed; via MCP they also need approvals:decide. */
    private const APPROVALS = ['mailing_approval_above', 'expense_four_eyes'];

    /** The settings that can be changed with the API. */
    public function index(): JsonResponse
    {
        $this->scope('settings:write');

        $data = array_map(fn (string $key) => Settings::get($key), array_combine(array_keys(self::RULES), array_keys(self::RULES)));

        return response()->json(['data' => [...$data, Retention::RECEIPT_YEARS => Retention::receiptYears(), Retention::IBAN_DAYS => Retention::ibanDays()]]);
    }

    /**
     * Changes settings. Via MCP, mailing_approval_above (from how many recipients a mailing needs an approval) and
     * expense_four_eyes (expense claims approved by a second person) also need the scope approvals:decide. The
     * four-eyes principle is switched on only with at least two people who can approve. A shorter retention period that
     * lets the nightly run delete more receipt files or IBAN copies than before answers 422 with the numbers
     * (receipt_files, iban_copies) unless confirm_receipt_files and confirm_iban_copies repeat them.
     *
     * @throws AuthorizationException
     */
    #[BodyParameter('use_children', 'Use children and legal guardians (V6, 0.34): off only while nobody has a running legal guardian (422 with the number of links).', type: 'boolean')]
    #[BodyParameter('use_accounting', 'Use accounting (0.33): off, Kasmin only invoices. Off only while nothing is booked and no expense claim or supplier invoice is open.', type: 'boolean')]
    #[BodyParameter('use_cost_centers', 'Use cost centres. Switched on later while series have no cost centre or booking lines with an event would move (0.42): 422 – use POST /accounting/cost-centers/switch-on with its preview.', type: 'boolean')]
    #[BodyParameter('use_funds', 'Use funds (needs cost centres).', type: 'boolean')]
    #[BodyParameter('use_budgets', 'Use budgets (0.39): off, the budget endpoints and the report budget answer 409 and the report cost_centers has no budget columns; stored budgets stay.', type: 'boolean')]
    #[BodyParameter('expense_four_eyes', 'A second person approves expense claims; on only while two people can approve. Via MCP it needs approvals:decide.', type: 'boolean')]
    #[BodyParameter('retention_receipt_years', 'Years receipt files are kept after the calendar year in which the period of their booking ends (1–30); null: kept for good.', type: 'integer')]
    #[BodyParameter('retention_iban_days', 'IBAN copies of paid expense claims are deleted once the bank statement confirms the payout (bank reconciliation), at the latest these days after the payout (0: the night after; default 60); null: kept for good.', type: 'integer')]
    #[BodyParameter('confirm_receipt_files', 'With a shorter retention: the number of receipt files the refusal named.', type: 'integer')]
    #[BodyParameter('confirm_iban_copies', 'With a shorter retention: the number of IBAN copies the refusal named.', type: 'integer')]
    public function update(Request $request): JsonResponse
    {
        $this->scope('settings:write');
        $unknown = array_diff(array_keys($request->all()), [...array_keys(self::RULES), ...self::CONFIRM]);
        abort_if($unknown !== [], 422, 'Not available: '.implode(', ', $unknown));
        $data = $request->validate([...array_map(fn (array $rules) => ['sometimes', ...$rules], self::RULES),
            'confirm_receipt_files' => ['sometimes', 'integer', 'min:0'], 'confirm_iban_copies' => ['sometimes', 'integer', 'min:0']]);
        $data = array_diff_key($data, array_flip(self::CONFIRM));
        // An AI assistant must not switch an approval off (X05, MI12; see AutomationInput::protect).
        foreach (self::APPROVALS as $key) {
            // A switch is compared as a switch: false sent again is no change of the stored "0".
            $changed = array_key_exists($key, $data) && (in_array('boolean', self::RULES[$key], true)
                ? (bool) $data[$key] !== Settings::bool($key) : (string) $data[$key] !== (string) Settings::get($key));
            if ($changed && ApiContext::viaMcp() && ! ApiContext::allows('approvals:decide')) {
                throw new AuthorizationException("Via MCP, changing {$key} needs the scope approvals:decide.");
            }
        }
        $this->accountingSwitches($data);
        // "Use children and legal guardians" (V6): switched off only while no person has a running legal guardian.
        if (array_key_exists(Children::SETTING, $data) && ! $data[Children::SETTING] && Children::used() && ($why = Children::whyStays()) !== null) {
            throw ValidationException::withMessages([Children::SETTING => [$why]]);
        }
        // The four-eyes principle of expense claims needs two people who can approve (R34).
        if (($data['expense_four_eyes'] ?? false) && ! FourEyes::on() && ($why = FourEyes::whyNot()) !== null) {
            throw ValidationException::withMessages(['expense_four_eyes' => [$why]]);
        }
        // Retention of receipt files and IBAN copies (R38): deleting more at the next nightly run needs the confirmation.
        $retention = array_intersect_key($data, array_flip(self::RETENTION));
        $years = array_key_exists(Retention::RECEIPT_YEARS, $retention) ? ($retention[Retention::RECEIPT_YEARS] === null ? null : (int) $retention[Retention::RECEIPT_YEARS]) : Retention::receiptYears();
        $days = array_key_exists(Retention::IBAN_DAYS, $retention) ? ($retention[Retention::IBAN_DAYS] === null ? null : (int) $retention[Retention::IBAN_DAYS]) : Retention::ibanDays();
        $due = $retention !== [] ? app(Retention::class)->needsConfirmation($years, $days) : null;
        // The confirmation repeats what will be deleted, as computed now: a different number is no confirmation.
        if ($due !== null && ($request->integer('confirm_receipt_files', -1) !== $due['receipts'] || $request->integer('confirm_iban_copies', -1) !== $due['ibans'])) {
            return response()->json(['message' => (string) __('accounting.retention.api_confirm', ['what' => Retention::counts($due['receipts'], $due['ibans']),
                'receipts' => $due['receipts'], 'ibans' => $due['ibans']]), 'receipt_files' => $due['receipts'], 'iban_copies' => $due['ibans']], 422);
        }
        if (array_key_exists('use_accounting', $data)) {
            Accounting::set((bool) $data['use_accounting'], 'api'); // with the old and the new value in the audit log
        }
        if (array_key_exists(Children::SETTING, $data)) {
            Children::set((bool) $data[Children::SETTING], 'api'); // with the old and the new value in the audit log
        }
        if (array_key_exists(Accounting::BUDGETS, $data)) {
            Accounting::setBudgets((bool) $data[Accounting::BUDGETS], 'api'); // with the old and the new value in the audit log
        }
        foreach (array_diff_key($data, $retention, [FourEyes::SETTING => true, 'use_accounting' => true, Children::SETTING => true, Accounting::BUDGETS => true]) as $key => $value) {
            Settings::set($key, is_bool($value) ? ($value ? '1' : '0') : ($value === null ? null : (string) $value));
        }
        if (array_key_exists(FourEyes::SETTING, $data)) {
            FourEyes::set((bool) $data[FourEyes::SETTING], 'api'); // with the old and the new value in the audit log
        }
        if ($retention !== []) {
            app(Retention::class)->store($years, $days, $due);
        }
        Audit::record('settings.updated', null, null, ['section' => 'api', 'keys' => array_keys($data)]);

        return $this->index();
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
