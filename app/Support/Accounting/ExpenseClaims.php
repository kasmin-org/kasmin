<?php

namespace App\Support\Accounting;

use App\Models\Account;
use App\Models\CostCenter;
use App\Models\Event;
use App\Models\EventSeries;
use App\Models\ExpenseClaim;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\OutgoingPayment;
use App\Models\Payment;
use App\Models\Period;
use App\Models\Person;
use App\Support\Audit\Audit;
use App\Support\Auth\Permissions;
use App\Support\Files\StoredFiles;
use App\Support\Finance\Currency;
use App\Support\Finance\Iban;
use App\Support\Finance\InvoicePdf;
use App\Support\Language;
use App\Support\LocalTime;
use App\Support\Mail\Composer;
use App\Support\Mail\MailLinks;
use App\Support\Mail\Notifier;
use App\Support\Mail\Placeholders;
use App\Support\Settings;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Expense claims (Auslagen): somebody pays for the organisation and gets the money back. Submitted in the
 * portal or entered centrally by the treasurer, approved (expense to "expenses to pay back" of the person), paid out
 * by bank transfer (SEPA file, payment code) or in cash, or waived as a donation.
 *
 * A receipt from before the start of the accounting that is still owed on the start day is part of the opening: it
 * is in the opening booking as "expenses to pay back" of the person, the expense stays in the time before the start.
 * Approving it books nothing, paying it out (or waiving it) books only the payment (or the donation) – from the start on;
 * rejecting it takes it out of the opening again.
 */
class ExpenseClaims
{
    public const RECEIPTS = 'expense-receipts';

    /** Photos from phones and PDFs, as the portal offers them. */
    public const RECEIPT_TYPES = ['image/jpeg', 'image/png', 'image/webp', 'image/heic', 'image/heif', 'application/pdf'];

    public const RECEIPT_MAX_KB = 10240;

    public function __construct(private readonly Journal $journal) {}

    /** @return Collection<int, Account> expense accounts a claim can be booked on (no internal ones) */
    public static function expenseAccounts(): Collection
    {
        return Account::query()->where('type', 'expense')->where('active', true)->whereNull('system_key')->orderBy('sort')->orderBy('name')->get();
    }

    /** @return Collection<int, Account> bank and cash accounts */
    public static function moneyAccounts(): Collection
    {
        return Account::query()->whereNotNull('money')->where('active', true)->orderBy('sort')->orderBy('name')->get();
    }

    /** "Other expenses" of the standard chart (in either language), else the first expense account. */
    public static function defaultAccount(): ?Account
    {
        $names = [trans('accounting.defaults.accounts.other_expenses', [], 'de'), trans('accounting.defaults.accounts.other_expenses', [], 'en')];
        $accounts = self::expenseAccounts();

        return $accounts->first(fn (Account $a) => in_array($a->name, $names, true)) ?? $accounts->first();
    }

    /**
     * A new claim, by the person in the portal or entered centrally for them ($by is then the treasurer).
     *
     * @param  array{date: \DateTimeInterface|string, amount_cents?: int|null, purpose?: string|null, account_id?: int|null, cost_center_id?: int|null, event_id?: int|null, waived?: bool|null, receipt?: UploadedFile|string|null}  $data  receipt: an upload, or the path of a file already stored in the receipts folder
     */
    public function submit(Person $person, array $data, ?Person $by = null): ExpenseClaim
    {
        if ($person->getAttribute('anonymised_at') !== null) {
            throw AccountingException::because('expense_person');
        }
        [$cents, $purpose] = $this->amountAndPurpose($data);
        $date = Carbon::parse($data['date'])->startOfDay();
        if ($date->isAfter(LocalTime::today())) {
            throw AccountingException::because('expense_date');
        }
        $event = isset($data['event_id']) ? Event::query()->find((int) $data['event_id']) : null;
        $account = $this->account($data['account_id'] ?? null);
        $path = $this->storeReceipt($data['receipt'] ?? null);

        $claim = ExpenseClaim::query()->create([
            'person_id' => $person->id, 'submitted_by_id' => $by?->id, 'date' => $date->toDateString(), 'amount_cents' => $cents,
            'purpose' => $purpose, 'account_id' => $account?->id, 'cost_center_id' => $this->costCenterFor($event, $data['cost_center_id'] ?? null),
            'event_id' => $event?->id, 'receipt_path' => $path, 'waived' => (bool) ($data['waived'] ?? false), 'status' => 'submitted',
        ]);
        app(Notifier::class)->event('expense_claims', self::text('notify_submitted', ['name' => $person->fullName(), 'amount' => $claim->amount(), 'purpose' => $claim->purpose]), url('/admin/expense-claims'));

        return $claim;
    }

    private function storeReceipt(UploadedFile|string|null $receipt): ?string
    {
        if ($receipt instanceof UploadedFile) {
            $path = $receipt->store(self::RECEIPTS, 'local');

            return is_string($path) ? $path : null;
        }

        // Only files that the upload of the admin interface put into the folder of the receipts.
        return StoredFiles::isIn($receipt, self::RECEIPTS) ? $receipt : null;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{0: int, 1: string}
     */
    private function amountAndPurpose(array $data): array
    {
        $purpose = trim((string) ($data['purpose'] ?? ''));
        $cents = (int) ($data['amount_cents'] ?? 0);
        if ($cents <= 0 || $purpose === '') {
            throw AccountingException::because($cents <= 0 ? 'expense_amount' : 'expense_purpose');
        }

        return [$cents, mb_substr($purpose, 0, 250)];
    }

    private function account(mixed $id): ?Account
    {
        if ($id === null || $id === '') {
            return self::defaultAccount();
        }

        return self::expenseAccounts()->firstWhere('id', (int) $id) ?? throw AccountingException::because('expense_account');
    }

    /** The cost centre of the event (the one of its series), else the chosen one, else the standard one. */
    public function costCenterFor(?Event $event, mixed $chosen): int
    {
        $id = $event?->costCenterId();
        $id ??= $chosen !== null && $chosen !== '' ? (int) $chosen : null;

        return $id !== null && CostCenter::query()->whereKey((int) $id)->exists() ? (int) $id : CostCenter::default()->id;
    }

    /**
     * The cost centre an approval books on when none is chosen in it: the one of the series of the event as
     * it is now – a claim entered before its series changed its cost centre follows the series; else the cost centre the
     * claim was entered on, else the standard one. The form of the approval proposes it.
     */
    public function approvalCostCenter(ExpenseClaim $claim): int
    {
        $id = $this->seriesCenter($claim) ?? $claim->cost_center_id;

        return $id !== null && CostCenter::query()->whereKey($id)->exists() ? $id : CostCenter::default()->id;
    }

    /** The cost centre of the series of the event of the claim as it is now (null: no event, no series or one without). */
    private function seriesCenter(ExpenseClaim $claim): ?int
    {
        if ($claim->event_id === null) {
            return null;
        }
        $id = Event::query()->withoutGlobalScopes()->whereKey($claim->event_id)->value('event_series_id');
        $center = is_numeric($id) ? EventSeries::query()->whereKey((int) $id)->value('cost_center_id') : null;

        return is_numeric($center) ? (int) $center : null;
    }

    /** With "approval by a second person" on, nobody approves a claim they entered or that is their own. */
    public function mayApprove(ExpenseClaim $claim, Person $user): bool
    {
        if (! $user->canManageFinance()) {
            return false;
        }

        return ! Settings::bool('expense_four_eyes') || ($claim->submitted_by_id !== $user->id && $user->id !== $claim->person_id);
    }

    /**
     * Whether a claim belongs to the opening: a receipt from before the start that is in the opening or will be once it
     * is made. Approving it books nothing; the expense belongs to the time before.
     */
    public function fromBeforeStart(ExpenseClaim $claim): bool
    {
        $opening = app(Opening::class);
        if (! $opening->before($claim->date)) {
            return false;
        }

        return $opening->pending() || ($opening->made() && $opening->has($claim));
    }

    /**
     * Approves: expense (account, cost centre) to "expenses to pay back" of the person. Account and cost centre can be
     * corrected on the way; the booking gets the day of
     * bookingDay() unless another one is given (it needs an open period). A claim of the opening books nothing.
     *
     * Without a cost centre chosen, the one of approvalCostCenter() – read inside the transaction, with the series of the event
     * locked first: a change of the cost centre of the series at the same moment either waits until the
     * expense is booked and then moves it along, or is saved first and the expense books on the new cost centre.
     */
    public function approve(ExpenseClaim $claim, Person $by, mixed $accountId = null, mixed $costCenterId = null, \DateTimeInterface|string|null $date = null): ExpenseClaim
    {
        $this->expect($claim, ['submitted']);
        if (! $this->mayApprove($claim, $by)) {
            throw AccountingException::because('four_eyes');
        }
        $account = $accountId !== null && $accountId !== '' ? $this->account($accountId) : ($claim->account ?? self::defaultAccount());
        if ($account === null) {
            throw AccountingException::because('expense_account');
        }
        $chosen = $costCenterId !== null && $costCenterId !== '' ? $this->costCenterFor(null, $costCenterId) : null;
        $day = $date !== null && $date !== '' ? Carbon::parse($date)->startOfDay() : $this->bookingDay($claim);
        app(Opening::class)->ensure();
        $opening = $this->fromBeforeStart($claim);

        DB::transaction(function () use ($claim, $by, $account, $chosen, $day, $opening) {
            $this->lockAndExpect($claim, ['submitted']);
            $center = $chosen ?? $this->approvalCostCenter($claim);
            $claim->forceFill(['account_id' => $account->id, 'cost_center_id' => $center, 'status' => 'approved', 'decided_by_id' => $by->id, 'decided_at' => now()])->save();
            if (! $opening) {
                $this->postExpense($claim, $day, $by);
            }
        });
        if ($claim->waived) {
            return $this->donate($claim, $by);
        }
        $this->mail($claim, 'approved');

        return $claim;
    }

    /**
     * Takes back the approval of a claim that is not paid out yet (BH4), e.g. approved by mistake or on the wrong account:
     * the expense is booked the other way round today (it needs an open period) and the claim is submitted again – to be
     * approved anew (also on another account or cost centre) or rejected. The rule of the approval applies: with the
     * four-eyes principle on, not by the person who entered it or whose it is. A claim of the opening books nothing,
     * as its approval did not. Logged.
     */
    public function cancelApproval(ExpenseClaim $claim, Person $by, ?string $reason = null): ExpenseClaim
    {
        $this->expect($claim, ['approved']);
        if (! $this->mayApprove($claim, $by)) {
            throw AccountingException::because('four_eyes');
        }
        $reason = trim((string) $reason);
        $number = DB::transaction(function () use ($claim, $by) {
            $this->lockAndExpect($claim, ['approved']);
            $entry = JournalEntry::query()->with('lines')->where('kind', 'expense')->where('source_type', $claim->getMorphClass())->where('source_id', $claim->id)
                ->whereNull('reverses_id')->whereDoesntHave('reversal')->lockForUpdate()->first();
            if ($entry !== null) {
                // A deferred line goes back to its real account: the rule of the deferral applies again today (as Journal::reverse).
                $lines = Journal::mirror($entry);
                $reversal = $this->journal->post(['once' => false, 'reversal' => true, 'receipt' => $entry->receipt,
                    'text' => mb_substr(self::text('entry.approval_cancelled', ['name' => $claim->person->fullName(), 'purpose' => $claim->purpose, 'number' => (string) $entry->number]), 0, 250)]
                    + $this->entry($claim, 'expense', LocalTime::today(), 'approved', $by), $lines);
                $reversal->forceFill(['reverses_id' => $entry->id])->save();
            }
            // A claim of an event forgets the cost centre of the first approval, so the new approval follows the
            // series of the event as it is now (it may have got its own cost centre since); the account stays. A series
            // without a cost centre has nothing to follow: the claim keeps the one it was entered or approved on.
            $follow = $this->seriesCenter($claim) !== null;
            $claim->forceFill(['status' => 'submitted', 'decided_by_id' => null, 'decided_at' => null] + ($follow ? ['cost_center_id' => null] : []))->save();

            return $entry?->number;
        });
        Audit::record('expense_claim.approval_cancelled', $claim, null, ['booking' => $number, 'reason' => $reason !== '' ? mb_substr($reason, 0, 250) : null, 'by' => $by->id]);
        $this->mail($claim, 'approval_cancelled'); // A short note, without the reason (it may be internal)

        return $claim;
    }

    /**
     * Inside a transaction: the claim read again and locked, so that two people cannot decide, pay or waive it at the
     * same time (the second one gets the new status and is refused).
     *
     * @param  list<string>  $statuses
     */
    private function lockAndExpect(ExpenseClaim $claim, array $statuses): void
    {
        $fresh = ExpenseClaim::query()->whereKey($claim->id)->lockForUpdate()->firstOrFail();
        $claim->setRawAttributes($fresh->getAttributes(), true);
        $this->expect($claim, $statuses);
    }

    /**
     * Changes account, cost centre or event of a claim that is submitted and not decided yet (since 0.66, "Change several"):
     * it books nothing yet, the approval reads the values. The cost centre of an event is the one of its series, as when it
     * is entered. Logged.
     *
     * @param  array<string, mixed>  $data  only what changes: account_id, cost_center_id, event_id
     */
    public function change(ExpenseClaim $claim, array $data, Person $by): ExpenseClaim
    {
        if (! Permissions::allows($by, 'finance', 'edit')) {
            throw AccountingException::because('change_rights');
        }

        return DB::transaction(function () use ($claim, $data) {
            $this->lockAndExpect($claim, ['submitted']);
            $values = [];
            if (array_key_exists('account_id', $data)) {
                $values['account_id'] = $this->account($data['account_id'])?->id;
            }
            if (array_key_exists('event_id', $data)) {
                $values['event_id'] = is_numeric($data['event_id']) ? (Event::query()->whereKey((int) $data['event_id'])->value('id') ?? throw AccountingException::because('expense_event')) : null;
            }
            if (array_key_exists('cost_center_id', $data) || array_key_exists('event_id', $data)) {
                $chosen = $data['cost_center_id'] ?? $claim->cost_center_id;
                if (array_key_exists('cost_center_id', $data) && filled($chosen) && CostCenter::query()->whereKey(is_numeric($chosen) ? (int) $chosen : 0)->where('active', true)->doesntExist()) {
                    throw AccountingException::because('change_cost_center');
                }
                // An event removed in this change counts as none – not the one the claim had.
                $eventId = array_key_exists('event_id', $values) ? $values['event_id'] : $claim->event_id;
                $event = $eventId !== null ? Event::query()->whereKey($eventId)->first() : null;
                $values['cost_center_id'] = $this->costCenterFor($event, $chosen);
            }
            $claim->forceFill($values)->save(); // in the audit log as every change of a claim

            return $claim;
        });
    }

    /** Why "Change several" leaves a claim as it is (null: it changes): only a claim that is submitted and not decided yet. */
    public static function whyUnchangeable(ExpenseClaim $claim): ?string
    {
        return $claim->status === 'submitted' ? null
            : (string) __('accounting.expenses.admin.already_decided', ['status' => __('accounting.expenses.status.'.$claim->status)]);
    }

    /**
     * "Change several" (admin interface, REST and MCP): account, cost centre and event of many claims at once, each through
     * change() in a transaction of its own; claims that are decided already stay as they are and are named. The values are
     * checked once before: an expense account, an active cost centre, an event that exists.
     *
     * @param  list<int>  $ids
     * @param  array<string, mixed>  $data  only what changes: account_id, cost_center_id, event_id (null: no event)
     * @return array{changed: int, refused: array<string, list<int>>} with $dryRun: what would change
     *
     * @throws AccountingException for nothing to change, too many claims, a value that does not fit or missing rights
     */
    public function changeMany(array $ids, array $data, Person $by, bool $dryRun = false): array
    {
        if (! Permissions::allows($by, 'finance', 'edit')) {
            throw AccountingException::because('change_rights');
        }
        $data = array_intersect_key($data, array_flip(['account_id', 'cost_center_id', 'event_id']));
        if ($data === []) {
            throw new AccountingException((string) __('admin.bulk_edit.nothing'));
        }
        if (count(array_unique($ids)) > RowChanges::MAX) {
            throw new AccountingException((string) __('admin.bulk_edit.too_many', ['max' => RowChanges::MAX]));
        }
        if (array_key_exists('account_id', $data)) {
            $this->account($data['account_id']);
        }
        $center = $data['cost_center_id'] ?? null;
        if (array_key_exists('cost_center_id', $data) && filled($center) && CostCenter::query()->whereKey(is_numeric($center) ? (int) $center : 0)->where('active', true)->doesntExist()) {
            throw AccountingException::because('change_cost_center');
        }
        if (filled($data['event_id'] ?? null) && Event::query()->whereKey(is_numeric($data['event_id']) ? (int) $data['event_id'] : 0)->doesntExist()) {
            throw AccountingException::because('expense_event');
        }
        $claims = ExpenseClaim::query()->whereKey(array_values(array_unique($ids)))->orderBy('id')->get();

        return RowChanges::run($claims, self::whyUnchangeable(...), $dryRun ? null : fn (ExpenseClaim $claim) => $this->change($claim, $data, $by));
    }

    public function reject(ExpenseClaim $claim, Person $by, string $reason): ExpenseClaim
    {
        $this->expect($claim, ['submitted']);
        $reason = trim($reason);
        if ($reason === '') {
            throw AccountingException::because('reason');
        }
        app(Opening::class)->ensure();
        DB::transaction(function () use ($claim, $by, $reason) {
            $this->lockAndExpect($claim, ['submitted']);
            $opening = app(Opening::class);
            $inOpening = $opening->made() && $opening->has($claim);
            $claim->forceFill(['status' => 'rejected', 'reason' => mb_substr($reason, 0, 1000), 'decided_by_id' => $by->id, 'decided_at' => now()])->save();
            if ($inOpening) {
                $opening->rejected($claim); // no longer owed: out of the opening again
            }
        });
        $this->mail($claim, 'rejected');

        return $claim;
    }

    /**
     * Pays approved claims out of a bank or cash account: "expenses to pay back" of the person to the money account,
     * one booking per claim. From a bank account every person needs an IBAN; it is copied into the claim and the
     * answer holds the SEPA file (one transfer per person, with the purposes of their claims). $sepa false: the money was already
     * transferred in online banking (a line of the bank statement, 0.33) – no file, and no IBAN needed.
     *
     * @param  iterable<ExpenseClaim>  $claims
     * @return array{claims: list<ExpenseClaim>, sepa: string|null}
     */
    public function pay(iterable $claims, Account $from, \DateTimeInterface|string $on, ?Person $by = null, bool $sepa = true, ?string $way = null): array
    {
        $list = collect($claims)->values();
        if ($list->isEmpty() || $from->money === null || ! $from->active) {
            throw AccountingException::because($list->isEmpty() ? 'expense_none' : 'money_account');
        }
        $list->each(fn (ExpenseClaim $c) => $this->expect($c, ['approved']));
        $date = Carbon::parse($on)->startOfDay();
        $bank = $from->money === 'bank';
        $file = $bank && $sepa;
        $missing = $file ? $list->reject(fn (ExpenseClaim $c): bool => Iban::valid((string) $c->person->payout_iban))->map(fn (ExpenseClaim $c) => $c->person->fullName())->unique() : collect();
        if ($missing->isNotEmpty()) {
            throw AccountingException::because('no_iban', ['names' => $missing->implode(', ')]);
        }
        $opening = app(Opening::class);
        $opening->ensure();
        $sepa = DB::transaction(function () use ($list, $from, $date, $bank, $file, $by, $opening) {
            // All claims locked first, in the order of their ids, then booked: two payouts at once never wait for each other in a
            // circle, and the second one is refused because the claims are paid already.
            foreach ($list->sortBy('id') as $claim) {
                $this->lockAndExpect($claim, ['approved']);
            }
            $entries = [];
            foreach ($list as $claim) {
                // A claim of the opening paid out before the start: the payout belongs to the time before, like the expense.
                $before = $this->fromBeforeStart($claim) && $opening->before($date);
                $iban = $bank && Iban::valid((string) $claim->person->payout_iban) ? Iban::normalise((string) $claim->person->payout_iban) : null;
                $claim->forceFill(['status' => 'paid', 'paid_on' => $date->toDateString(), 'paid_at' => now(), 'paid_from_account_id' => $from->id,
                    'iban' => $iban, 'account_holder' => $bank ? mb_substr($claim->person->fullName(), 0, 120) : null])->save();
                if (! $before) {
                    $entries[] = $this->postPayout($claim, $from, $date, $by);
                } elseif ($opening->made() && $opening->has($claim, true)) {
                    // Recorded after the opening was made: it was not owed on the start day after all.
                    $opening->paidBefore($claim);
                }
            }

            return $file ? $this->sepa($list, $from, $date, $entries, $by) : null;
        });
        Audit::record('expense_claims.paid', null, null, ['count' => $list->count(), 'total' => $list->sum('amount_cents'), 'account' => $from->id,
            'way' => $way ?? ($bank ? ($file ? 'sepa' : 'transferred') : 'cash')]);
        $list->each(fn (ExpenseClaim $c) => $this->mail($c, 'paid'));

        return ['claims' => array_values($list->all()), 'sepa' => $sepa];
    }

    /** How approved claims are paid out: a SEPA file, already transferred in online banking, or handed over in cash. */
    public const WAYS = ['sepa', 'transferred', 'cash'];

    /**
     * Pays approved claims out in one of the WAYS: "sepa" from a bank account with the SEPA file, "transferred" from a
     * bank account without a file (the money was transferred in online banking already; the bank reconciliation matches the
     * line of the statement with the payout), "cash" from a cash account. Without a way it follows from the account (bank:
     * SEPA file, cash: in cash). Already transferred or handed over means a day up to today. Otherwise as pay(): the same
     * rights, the same bookings and mails, the claims locked and checked again.
     *
     * @param  iterable<ExpenseClaim>  $claims
     * @return array{claims: list<ExpenseClaim>, sepa: string|null}
     */
    public function payOut(iterable $claims, Account $from, \DateTimeInterface|string $on, ?string $way = null, ?Person $by = null): array
    {
        $way ??= $from->money === 'cash' ? 'cash' : 'sepa';
        if (! in_array($way, self::WAYS, true) || ($way === 'cash') !== ($from->money === 'cash') || $from->money === null) {
            throw AccountingException::because('expense_way');
        }
        if ($way !== 'sepa' && Carbon::parse($on)->startOfDay()->gt(LocalTime::today())) {
            throw AccountingException::because('expense_way_future');
        }

        return $this->pay($claims, $from, $on, $by, $way === 'sepa', $way);
    }

    /**
     * A payout that came back, as "Reverse" for a supplier payment: the bank did not carry it out (a SEPA file never
     * uploaded, a transfer refused) or sent the money back (wrong IBAN, account closed). The payout is booked back – on the
     * day of the money that came back, else of the payout, while that period is open, else today –, the claim is approved
     * again (open, without the copied IBAN) and can be paid out anew, also to a corrected IBAN. Logged; the person gets a
     * mail.
     *
     * If the statement shows the payout (a line confirms it), the money did leave the account and came back as an incoming
     * payment: $returned is that payment (not assigned yet, the same amount, on the bank account of the payout, from the day
     * of the payout on). It is taken off "Unclear payments" and kept as "came back" (a new import of the statement knows it),
     * and the line keeps confirming the payout: both lines of the statement are in the books, the bank still follows the
     * statement. Without it, such a payout is refused.
     *
     * One transfer for several claims (BK6, e.g. "one transfer per person" or a line booked for several claims): the bank
     * sends the whole transfer back, so every claim of the line comes back at once and the incoming payment is their sum
     * (transfer()). A line that confirms other bookings as well is refused.
     */
    public function returnPayout(ExpenseClaim $claim, string $reason, ?Person $by = null, ?int $returned = null): ExpenseClaim
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw AccountingException::because('reason');
        }
        $this->expect($claim, ['paid']);
        // The claims of the same transfer (BK6), locked in the order of their ids: two returns at once never wait for each
        // other in a circle; what is found under the locks must be the same transfer.
        $expected = array_map(fn (ExpenseClaim $c) => $c->id, $this->transfer($claim));
        sort($expected);
        $done = DB::transaction(function () use ($claim, $reason, $by, $returned, $expected) {
            $locked = [];
            foreach ($expected as $id) {
                $member = $id === $claim->id ? $claim : ExpenseClaim::query()->findOrFail($id);
                $this->lockAndExpect($member, ['paid']);
                $locked[$id] = $member;
            }
            // The booking locked first and the statement read with a lock: a line matched with it at the same moment is seen.
            $entry = JournalEntry::query()->with('lines')->where('kind', 'expense_payout')->where('source_type', $claim->getMorphClass())->where('source_id', $claim->id)
                ->whereNull('reverses_id')->whereDoesntHave('reversal')->lockForUpdate()->first() ?? throw AccountingException::because('expense_return_none');
            $confirmed = BankReconciliation::confirms($entry, true);
            $bank = $entry->lines->firstWhere('credit_cents', '>', 0)?->account_id;
            if (Account::query()->whereKey($bank)->value('money') !== 'bank') {
                throw AccountingException::because('expense_return_cash_cancel'); // cash does not come back from the bank: "Cancel cash payout" (BK8)
            }
            // A line of the statement suggested for this payout: decided first – booked back now, the line (the money that
            // left) could no longer be matched with it and would wait on "Unclear payments".
            if (! $confirmed && OutgoingPayment::query()->where('status', 'suggested')->where('account_id', $bank)->get(['id', 'suggestion'])
                ->contains(fn (OutgoingPayment $l) => in_array($entry->id, array_map(intval(...), (array) $l->suggestion), true))) {
                throw AccountingException::because('expense_return_suggested');
            }
            // BK6: the claims of the same transfer come back together.
            $group = [$claim->id => [$claim, $entry]];
            if ($confirmed) {
                foreach ($this->transferEntries($entry) as $other) {
                    if ((int) $other->source_id !== $claim->id) {
                        $group[(int) $other->source_id] = [$locked[(int) $other->source_id] ?? throw AccountingException::because('expense_return_changed'), $other];
                    }
                }
                ksort($group);
            }
            if (array_keys($group) !== $expected) {
                throw AccountingException::because('expense_return_changed'); // the statement changed meanwhile: decide again
            }
            $total = array_sum(array_map(fn (array $pair) => $pair[0]->amount_cents, $group));
            $payment = null;
            if ($returned !== null) {
                $payment = Payment::query()->whereKey($returned)->lockForUpdate()->first();
                if ($payment === null || $payment->invoice_id !== null || $payment->parent_id !== null || ! in_array($payment->match, Payment::UNCLEAR, true)
                    || Payment::query()->where('parent_id', $payment->id)->exists() || $payment->amount_cents !== $total || app(DocumentBookings::class)->moneyAccountOf($payment)->id !== $bank
                    || ($claim->paid_on !== null && $payment->paid_on->lt($claim->paid_on))) {
                    throw AccountingException::because('expense_return_payment', ['amount' => Money::format($total)]);
                }
            } elseif ($confirmed) {
                throw AccountingException::because('expense_return_confirmed');
            }
            $numbers = [];
            foreach ($group as [$member, $memberEntry]) {
                $day = $payment !== null ? $payment->paid_on : ($member->paid_on ?? LocalTime::today());
                $day = Period::of($day)?->isClosed() === false ? $day->copy() : LocalTime::today();
                $lines = Journal::mirror($memberEntry);
                $reversal = $this->journal->post(['once' => false, 'reversal' => true, 'receipt' => $memberEntry->receipt,
                    'text' => mb_substr(self::text('entry.payout_returned', ['name' => $member->person->fullName(), 'purpose' => $member->purpose, 'reason' => $reason]), 0, 250)]
                    + $this->entry($member, 'expense_payout', $day, 'paid', $by), $lines);
                $reversal->forceFill(['reverses_id' => $memberEntry->id])->save();
                $member->forceFill(['status' => 'approved', 'paid_on' => null, 'paid_at' => null, 'paid_from_account_id' => null, 'iban' => null, 'account_holder' => null])->save();
                $numbers[$member->id] = $memberEntry->number;
            }
            if ($payment !== null) {
                // The money that came back: off "Unclear payments" again. The row stays, as "came back" (it is the money of
                // the reversal now): deleted ("Ignore"), importing the statement again would bring it in a second time.
                app(DocumentBookings::class)->removePayment($payment, 'returned');
                $payment->forceFill(['match' => Payment::RETURNED, 'suggested_invoice_id' => null])->save();
            }

            return ['claims' => array_map(fn (array $pair) => $pair[0], $group), 'numbers' => $numbers];
        });
        $together = array_keys($done['claims']);
        foreach ($done['claims'] as $id => $member) {
            Audit::record('expense_claim.payout_returned', $member, null, ['reason' => mb_substr($reason, 0, 250), 'booking' => $done['numbers'][$id], 'payment' => $returned]
                + (count($together) > 1 ? ['together' => $together] : []));
            $this->mail($member, 'returned');
        }

        return $claim;
    }

    /**
     * The claims paid out with the same transfer as this one (BK6): the paid claims of the same person whose payouts the
     * line of the statement that confirms this payout confirms as well – this one included, by id. Only this one while no
     * line confirms it or when the line confirms other bookings too (returnPayout refuses that).
     *
     * @return list<ExpenseClaim>
     */
    public function transfer(ExpenseClaim $claim): array
    {
        $entry = $claim->status === 'paid' ? self::payoutOf($claim) : null;
        $claims = [$claim];
        if ($entry === null || ! BankReconciliation::confirms($entry)) {
            return $claims;
        }
        try {
            $others = $this->transferEntries($entry);
        } catch (AccountingException) {
            return $claims;
        }
        foreach (ExpenseClaim::query()->whereIn('id', array_map(fn (JournalEntry $e) => (int) $e->source_id, $others))->whereKeyNot($claim->id)->get() as $other) {
            $claims[] = $other;
        }
        usort($claims, fn (ExpenseClaim $a, ExpenseClaim $b) => $a->id <=> $b->id);

        return $claims;
    }

    /**
     * The payouts the lines of the statement confirm that confirm this one (BK6), this one included. Every booking of those
     * lines must be the payout of an expense claim: otherwise the money that came back is not the transfer of the claims
     * alone (refused). A transfer goes to one person: the payouts of other people in the line are transfers of their own (a
     * SEPA file the bank books as one line with its total) and stay; those of the same person must be paid and not
     * reversed.
     *
     * @return list<JournalEntry>
     */
    private function transferEntries(JournalEntry $entry): array
    {
        $lines = DB::table('outgoing_payment_entries')->where('journal_entry_id', $entry->id)->pluck('outgoing_payment_id');
        $ids = DB::table('outgoing_payment_entries')->whereIn('outgoing_payment_id', $lines)->select('journal_entry_id');
        $entries = JournalEntry::query()->with('lines')->whereIn('id', $ids)->orderBy('id')->get();
        $type = (new ExpenseClaim)->getMorphClass();
        if ($entries->contains(fn (JournalEntry $other) => $other->kind !== 'expense_payout' || $other->source_type !== $type)) {
            throw AccountingException::because('expense_return_mixed');
        }
        $claims = ExpenseClaim::query()->whereKey($entries->map(fn (JournalEntry $e) => (int) $e->source_id)->all())->get(['id', 'person_id', 'status'])->keyBy('id');
        $person = $claims->get((int) $entry->source_id)?->person_id;
        $same = $entries->filter(fn (JournalEntry $other) => $claims->get((int) $other->source_id)?->person_id === $person);
        foreach ($same as $other) {
            if ($other->reverses_id !== null || $other->reversal()->exists() || $claims->get((int) $other->source_id)?->status !== 'paid') {
                throw AccountingException::because('expense_return_mixed');
            }
        }

        return array_values($same->all());
    }

    /**
     * A payout in cash recorded by mistake (BK8): no money was handed over, or the wrong claim was ticked. The payout is
     * booked the other way round today (it needs an open period) and the claim is approved again – open, to be paid out
     * anew or waived. Only for a payout from a cash account (one from a bank account that did not happen: returnPayout).
     * The four-eyes principle as for releasing money: while it is on, not the person the claim is for and not the one who
     * recorded the payout. A payout before the start of the accounting is not in the books: refused. Logged.
     */
    public function cancelCashPayout(ExpenseClaim $claim, Person $by, ?string $reason = null): ExpenseClaim
    {
        $this->expect($claim, ['paid']);
        $reason = trim((string) $reason);
        $number = DB::transaction(function () use ($claim, $by) {
            $this->lockAndExpect($claim, ['paid']);
            $entry = JournalEntry::query()->with('lines')->where('kind', 'expense_payout')->where('source_type', $claim->getMorphClass())->where('source_id', $claim->id)
                ->whereNull('reverses_id')->whereDoesntHave('reversal')->lockForUpdate()->first() ?? throw AccountingException::because('expense_cancel_cash_none');
            $from = $entry->lines->firstWhere('credit_cents', '>', 0)?->account_id;
            if (Account::query()->whereKey($from)->value('money') !== 'cash') {
                throw AccountingException::because('expense_cancel_cash_bank'); // a bank payout that did not happen: "Payout came back"
            }
            if (! self::mayCancelPayout($claim, $entry, $by)) {
                throw AccountingException::because('four_eyes_cancel_payout');
            }
            $lines = Journal::mirror($entry);
            $reversal = $this->journal->post(['once' => false, 'reversal' => true, 'receipt' => $entry->receipt,
                'text' => mb_substr(self::text('entry.cash_payout_cancelled', ['name' => $claim->person->fullName(), 'purpose' => $claim->purpose, 'number' => (string) $entry->number]), 0, 250)]
                + $this->entry($claim, 'expense_payout', LocalTime::today(), 'paid', $by), $lines);
            $reversal->forceFill(['reverses_id' => $entry->id])->save();
            $claim->forceFill(['status' => 'approved', 'paid_on' => null, 'paid_at' => null, 'paid_from_account_id' => null, 'iban' => null, 'account_holder' => null])->save();

            return $entry->number;
        });
        Audit::record('expense_claim.cash_payout_cancelled', $claim, null, ['booking' => $number, 'reason' => $reason !== '' ? mb_substr($reason, 0, 250) : null, 'by' => $by->id]);
        $this->mail($claim, 'payout_cancelled'); // A short note, without the reason (it may be internal)

        return $claim;
    }

    /**
     * Who may cancel a payout (BK8): somebody who may manage the finance; with the four-eyes principle on, not the person the
     * claim is for and not the one who recorded the payout – nobody undoes their own payout to be paid twice.
     */
    public static function mayCancelPayout(ExpenseClaim $claim, ?JournalEntry $payout, Person $by): bool
    {
        if (! $by->canManageFinance()) {
            return false;
        }

        return ! FourEyes::on() || ($by->id !== $claim->person_id && ($payout === null || $by->id !== $payout->created_by_id));
    }

    /** The booking of the payout of a paid claim that is not reversed, or null. */
    public static function payoutOf(ExpenseClaim $claim): ?JournalEntry
    {
        return JournalEntry::query()->with('lines')->where('kind', 'expense_payout')->where('source_type', $claim->getMorphClass())->where('source_id', $claim->id)
            ->whereNull('reverses_id')->whereDoesntHave('reversal')->first();
    }

    /** The person waives the refund: "expenses to pay back" to donations, in the cost centre of the expense. */
    public function donate(ExpenseClaim $claim, ?Person $by = null): ExpenseClaim
    {
        $this->expect($claim, ['approved']);
        $date = $this->bookingDate(LocalTime::today());
        $opening = app(Opening::class);
        $opening->ensure();
        DB::transaction(function () use ($claim, $by, $date, $opening) {
            $this->lockAndExpect($claim, ['approved']);
            // A claim of the opening waived before the start: it belongs to the time before, nothing is booked.
            $before = $this->fromBeforeStart($claim) && $opening->before($date);
            $claim->forceFill(['status' => 'donated', 'paid_on' => $date->toDateString(), 'waived' => true])->save();
            if (! $before) {
                $this->postDonation($claim, $date, $by);
            }
        });
        $this->mail($claim, 'donated');

        return $claim;
    }

    /** In the portal: before the approval the claim is marked, after it the donation is booked at once. */
    public function waive(ExpenseClaim $claim, Person $by): ExpenseClaim
    {
        if ($claim->status === 'submitted') {
            $marked = DB::transaction(function () use ($claim) {
                $this->lockAndExpect($claim, ['submitted', 'approved']);
                if ($claim->status !== 'submitted') {
                    return false; // approved in the meantime: the donation is booked below
                }
                $claim->forceFill(['waived' => true])->save();

                return true;
            });
            if ($marked) {
                return $claim;
            }
        }

        return $this->donate($claim, $by);
    }

    /** The EPC payment code for one approved claim, to pay it with a banking app (null without IBAN, and in francs). */
    public function qrCode(ExpenseClaim $claim): ?string
    {
        $iban = (string) $claim->person->payout_iban;
        if ($claim->status !== 'approved' || ! Iban::valid($iban)) {
            return null;
        }
        $payload = InvoicePdf::epc(Currency::code(), '', $claim->person->fullName(), $iban, $claim->amount_cents, '', $this->transferText($claim->purpose));

        return $payload === null ? null : InvoicePdf::qrImage($payload);
    }

    /** Stores the IBAN for refunds of the person (encrypted); empty removes it. */
    public function setIban(Person $person, ?string $iban): void
    {
        $iban = Iban::normalise((string) $iban);
        if ($iban !== '' && ! Iban::valid($iban)) {
            throw AccountingException::because('iban');
        }
        $person->forceFill(['payout_iban' => $iban === '' ? null : $iban])->save();
    }

    /**
     * Texts of bookings, transfers and notifications are in the language of the installation, whoever triggers them.
     *
     * @param  array<string, string|int|null>  $values
     */
    public static function text(string $key, array $values = []): string
    {
        $locale = Settings::get('default_locale');

        return (string) trans('accounting.expenses.'.$key, $values, in_array($locale, ['de', 'en'], true) ? $locale : app()->getLocale());
    }

    /** @param  list<string>  $statuses */
    private function expect(ExpenseClaim $claim, array $statuses): void
    {
        if (! in_array($claim->status, $statuses, true)) {
            throw AccountingException::because('expense_status', ['purpose' => $claim->purpose, 'status' => __('accounting.expenses.status.'.$claim->status)]);
        }
    }

    /**
     * Books what is missing after the start of the accounting moved earlier: of a claim that was part of the opening and
     * now lies inside the first period, the expense on its day and the payout or the donation; of a claim that is still
     * part of the opening, a payout or donation from the start on (it was made while nothing was booked). Returns how many
     * bookings were made.
     */
    public function bookMissing(ExpenseClaim $claim): int
    {
        if (! in_array($claim->status, ['approved', 'paid', 'donated'], true)) {
            return 0;
        }
        $opening = app(Opening::class);
        if ($opening->before($claim->date)) {
            // From before the start: the expense belongs to the time before. Only a claim of the opening can miss its
            // payout or donation, and only one from the start on (one before the start belongs to the time before too).
            $paid = in_array($claim->status, ['paid', 'donated'], true) && $claim->paid_on !== null && ! $opening->before($claim->paid_on);
            if (! $paid || ! $opening->made() || ! $opening->has($claim)) {
                return 0;
            }
        }

        return DB::transaction(function () use ($claim, $opening) {
            $this->lockAndExpect($claim, ['approved', 'paid', 'donated']);
            $by = $claim->decided_by_id !== null ? Person::query()->find($claim->decided_by_id) : null;
            $made = 0;
            if (! $opening->before($claim->date) && ! $this->has($claim, 'expense')) {
                $this->postExpense($claim, $this->bookingDay($claim), $by);
                $made++;
            }
            $from = Account::query()->find($claim->paid_from_account_id);
            if ($claim->status === 'paid' && $claim->paid_on !== null && $from !== null && ! $this->has($claim, 'expense_payout')) {
                $this->postPayout($claim, $from, $claim->paid_on, $by);
                $made++;
            }
            if ($claim->status === 'donated' && $claim->paid_on !== null && ! $this->has($claim, 'donation')) {
                $this->postDonation($claim, $claim->paid_on, $by);
                $made++;
            }

            return $made;
        });
    }

    private function has(ExpenseClaim $claim, string $kind): bool
    {
        return JournalEntry::query()->where('kind', $kind)->where('source_type', $claim->getMorphClass())->where('source_id', $claim->id)->whereDoesntHave('reversal')->exists();
    }

    /** The expense on its account and cost centre, owed to the person. */
    private function postExpense(ExpenseClaim $claim, Carbon $day, ?Person $by): void
    {
        $account = $claim->account_id !== null ? Account::query()->find($claim->account_id) : null;
        $this->journal->post($this->entry($claim, 'expense', $day, 'approved', $by), [
            ['account' => $account ?? self::defaultAccount() ?? throw AccountingException::because('expense_account'), 'debit' => $claim->amount_cents, 'cost_center' => $claim->cost_center_id, 'text' => $claim->purpose, 'event' => $claim->event_id],
            ['account' => 'open_expenses', 'credit' => $claim->amount_cents, 'person_id' => $claim->person_id, 'event' => $claim->event_id],
        ]);
    }

    private function postPayout(ExpenseClaim $claim, Account $from, Carbon $date, ?Person $by): JournalEntry
    {
        return $this->journal->post($this->entry($claim, 'expense_payout', $date, 'paid', $by), [
            ['account' => 'open_expenses', 'debit' => $claim->amount_cents, 'person_id' => $claim->person_id, 'event' => $claim->event_id],
            ['account' => $from, 'credit' => $claim->amount_cents, 'event' => $claim->event_id],
        ]);
    }

    /**
     * The donation: "expenses to pay back" to donations, on the cost centre the expense is on now – a series
     * that changed its cost centre since the approval moved the expense, the donation goes with it, so both cost centres
     * end at zero. Without a booked expense (a claim of the opening) the one of the claim.
     */
    private function postDonation(ExpenseClaim $claim, Carbon $date, ?Person $by): void
    {
        $expense = JournalEntry::query()->with('lines')->where('kind', 'expense')->where('source_type', $claim->getMorphClass())->where('source_id', $claim->id)
            ->whereNull('reverses_id')->whereDoesntHave('reversal')->latest('id')->first();
        $line = $expense?->lines->first(fn (JournalLine $l) => $l->debit_cents > 0 && $l->cost_center_id !== null);
        $center = $line?->cost_center_id;
        $this->journal->post($this->entry($claim, 'donation', $date, 'donated', $by), [
            ['account' => 'open_expenses', 'debit' => $claim->amount_cents, 'person_id' => $claim->person_id, 'event' => $claim->event_id],
            ['account' => 'donations', 'credit' => $claim->amount_cents, 'cost_center' => $center ?? $claim->cost_center_id, 'person_id' => $claim->person_id, 'event' => $claim->event_id],
        ]);
    }

    /** The day the approval of a claim is booked on: the date of its receipt, or today if that is not possible. */
    public function bookingDay(ExpenseClaim $claim): Carbon
    {
        return $this->bookingDate($claim->date);
    }

    /** The date of the receipt, or today if its period is closed or before the first one. */
    private function bookingDate(Carbon $date): Carbon
    {
        $period = Period::of($date);
        $first = Period::query()->min('starts_on');
        if (($period !== null && $period->isClosed()) || ($period === null && $first !== null && $date->lt(Carbon::parse((string) $first)))) {
            return LocalTime::today();
        }

        return $date->copy();
    }

    /** @return array{date: Carbon, text: string, receipt: string, receipt_path: string|null, kind: string, source: ExpenseClaim, created_by_id: int|null} */
    private function entry(ExpenseClaim $claim, string $kind, Carbon $date, string $text, ?Person $by): array
    {
        return [
            'date' => $date, 'text' => self::text('entry.'.$text, ['name' => $claim->person->fullName(), 'purpose' => $claim->purpose]),
            'receipt' => self::text('receipt_number', ['id' => $claim->id]), 'receipt_path' => $claim->receipt_path,
            'kind' => $kind, 'source' => $claim, 'created_by_id' => $by->id ?? Journal::author(),
        ];
    }

    private function transferText(string $purpose): string
    {
        return self::text('transfer_text', ['purpose' => $purpose]);
    }

    /**
     * @param  Collection<int, ExpenseClaim>  $claims
     * @param  list<JournalEntry>  $entries  the bookings of the payout, remembered with the file for the bank reconciliation
     */
    private function sepa(Collection $claims, Account $from, Carbon $date, array $entries, ?Person $by): string
    {
        // One transfer per person: who hands in three receipts gets the money once.
        $payments = $claims->groupBy('person_id')->values()->map(fn (Collection $group) => [
            'id' => SepaCreditTransfer::endToEndId('KASMIN-P'.$group->first()?->person_id.'-', $group->pluck('id')),
            'name' => (string) $group->first()?->account_holder, 'iban' => (string) $group->first()?->iban,
            'cents' => (int) $group->sum('amount_cents'), 'text' => $this->transferText($group->pluck('purpose')->implode(', ')),
        ])->all();

        $messageId = SepaCreditTransfer::messageId();
        $execution = $date->lte(LocalTime::today()) ? LocalTime::today() : $date;
        $xml = app(SepaCreditTransfer::class)->render(SepaCreditTransfer::debtor($from), array_values($payments), $execution, $messageId);
        BankReconciliation::recordFile($messageId, $from, $execution, 'expense_claims', $entries, $by);

        return $xml;
    }

    /** Mail to the person about the decision or the payout; never with the IBAN. */
    private function mail(ExpenseClaim $claim, string $kind): void
    {
        $person = $claim->person;
        $address = $person->primaryEmail();
        if ($address === null) {
            return;
        }
        $locale = Language::current();
        $values = ['date' => $claim->date->isoFormat('L'), 'amount' => $claim->amount(), 'purpose' => $claim->purpose,
            'way' => __('accounting.expenses.way.'.(Account::query()->whereKey($claim->paid_from_account_id)->value('money') ?? 'bank'), [], $locale), 'organisation' => Placeholders::organisationName()];
        $html = '<p>'.e(__('auth_link.mail_greeting', ['name' => $person->fullName()], $locale)).'</p><p>'.e(__('accounting.expenses.mail.'.$kind, $values, $locale)).'</p>'
            .($kind === 'rejected' ? '<p>'.e(__('accounting.expenses.mail.reason', [], $locale)).' '.e((string) $claim->reason).'</p>' : '')
            .'<p><a href="'.e(MailLinks::route('portal.expenses')).'">'.e(__('accounting.expenses.portal.title', [], $locale)).'</a></p>';
        app(Composer::class)->queueRaw($address, $person->fullName(), (string) __('accounting.expenses.mail.'.$kind.'_subject', $values, $locale), $html, $locale, 'transactional', $person->id);
    }
}
