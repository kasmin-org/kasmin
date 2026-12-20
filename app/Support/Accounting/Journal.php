<?php

namespace App\Support\Accounting;

use App\Models\Account;
use App\Models\CostCenter;
use App\Models\Event;
use App\Models\FixedAsset;
use App\Models\Fund;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\Period;
use App\Support\Audit\Audit;
use App\Support\Files\StoredFiles;
use App\Support\LocalTime;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Books entries: balanced lines, the period of the date must be open, income and expenses get a cost centre (the
 * one given, else the one of the event of the line, else the account's standard one, else the standard cost centre), the
 * equity account of the funds gets a fund. A line can name the event it is for (0.33); in a typed booking only a line of
 * income or expenses, and only an event of its cost centre. Numbers run over all years. Entries are reversed, never
 * changed.
 */
class Journal
{
    /**
     * Kinds that people type in or the closing makes – no document behind them. Every booking needs an open period now;
     * the list says which bookings keep a receipt file of their own (retention of receipt files).
     */
    public const TYPED = ['manual', 'fund_transfer', 'opening', 'allocation', 'closing'];

    /**
     * Kinds that are reversed in the journal. A booking of a document (invoice, payment, refund, expense claim …)
     * is corrected through the document – a credit note, a correction of the payment – so that the document and its
     * booking never disagree; allocations and closings go by reopening the period.
     */
    public const REVERSIBLE = ['manual', 'fund_transfer', 'opening'];

    /** The row of system_meta that keeps the last number given (locked while the next one is taken). */
    private const string LAST_NUMBER = 'journal_last_number';

    /** Accounts kept per person (open items): receivables, credits, expenses to pay back. */
    public const PERSONAL = ['receivables', 'credits', 'open_expenses'];

    /** Accounts kept per supplier (open items): the payables of supplier invoices. */
    public const PER_SUPPLIER = ['supplier_payables'];

    /** Accounts kept per organisation of the address book as a customer: its receivables and its credits. */
    public const PER_ORGANISATION = ['receivables', 'credits'];

    /** The folders of receipt files: typed bookings, expense claims and supplier invoices. */
    public const RECEIPT_FOLDERS = ['receipts', ExpenseClaims::RECEIPTS, SupplierInvoices::RECEIPTS];

    /**
     * Whether a stored path is a receipt file: in one of the folders of receipt files, with no way out of them. Every other
     * file of the installation (backups, imports, mail attachments) is never booked or served as the receipt of a booking.
     *
     * @param  list<string>  $folders
     */
    public static function isReceiptFile(string $path, array $folders = self::RECEIPT_FOLDERS): bool
    {
        return StoredFiles::isIn($path, $folders);
    }

    /**
     * Whether the booking can be reversed in the journal now. The opening of the open items and the bookings Kasmin adds to
     * it come from documents (a source): they are corrected through the documents, never reversed here.
     */
    public static function reversible(JournalEntry $entry): bool
    {
        // The list of the bookings loads the reversal and the asset with its rows (two queries per row before);
        // reverse() checks both again under its lock.
        return in_array($entry->kind, self::REVERSIBLE, true) && $entry->source_type === null && $entry->reverses_id === null
            && ! ($entry->relationLoaded('reversal') ? $entry->reversal !== null : $entry->reversal()->exists())
            && ($entry->relationLoaded('acquiredAsset') ? $entry->acquiredAsset : self::assetOf($entry)) === null;
    }

    /**
     * The fixed asset whose purchase Kasmin typed in with this booking: the booking goes with the asset (deleting the asset
     * reverses it), never alone – the register would keep an asset whose purchase is no longer in the books.
     */
    public static function assetOf(JournalEntry $entry): ?FixedAsset
    {
        return FixedAsset::query()->where('acquisition_entry_id', $entry->id)->first();
    }

    public function __construct(private readonly Periods $periods) {}

    /** Whether Kasmin books by itself now (bySystem()). */
    private static bool $bySystem = false;

    /**
     * Runs $work with bookings that have no author: Kasmin books by itself what documents need (the backfill in blocks),
     * in the request of whoever happens to have a page open – also of somebody who may only read the finances.
     *
     * @template T
     *
     * @param  \Closure(): T  $work
     * @return T
     */
    public static function bySystem(\Closure $work): mixed
    {
        $before = self::$bySystem;
        self::$bySystem = true;
        try {
            return $work();
        } finally {
            self::$bySystem = $before;
        }
    }

    /** The person who books now: who is logged in, nobody while Kasmin books by itself (bySystem()) or in a command. */
    public static function author(): ?int
    {
        $id = self::$bySystem ? null : auth()->id();

        return is_numeric($id) ? (int) $id : null;
    }

    /**
     * @param  array{date: \DateTimeInterface|string, text: string, receipt?: string|null, receipt_path?: string|null, kind?: string, source?: Model|null, once?: bool, reversal?: bool, period_closing_id?: int|null, created_by_id?: int|null}  $entry  once: false for a document that gets several entries of a kind (the money of a payment moving between receivables and credits); reversal: the counter-entry of a booking, which may use accounts and cost centres that are no longer active
     * @param  list<array{account: Account|string|int, debit?: int, credit?: int, cost_center?: CostCenter|int|null, fund?: Fund|int|null, person_id?: int|null, supplier_id?: int|null, organisation_id?: int|null, text?: string|null, event?: Event|int|null, deferred_account?: Account|int|null, defer_until?: string|null}>  $lines  deferred_account: the real account of a line on a deferral account (only Kasmin's moves); defer_until: the first day of the period of a membership fee – income for a later accounting period is deferred until it begins
     */
    public function post(array $entry, array $lines, bool $closing = false): JournalEntry
    {
        if (! Accounting::used()) {
            throw AccountingException::because('accounting_off'); // "use accounting" is off: nothing is booked
        }
        $kind = $entry['kind'] ?? 'manual';
        $date = Carbon::parse($entry['date'])->startOfDay();
        $source = $entry['source'] ?? null;
        $receiptPath = ($entry['receipt_path'] ?? null) === '' ? null : ($entry['receipt_path'] ?? null);
        if ($receiptPath !== null && ! self::isReceiptFile($receiptPath)) {
            throw AccountingException::because('receipt_file'); // only an uploaded receipt, never another file of the installation
        }

        return DB::transaction(function () use ($entry, $lines, $kind, $date, $source, $closing, $receiptPath) {
            if ($source !== null && ($entry['once'] ?? true)) {
                // Locked, so that two requests booking the same document at once cannot both find it unbooked.
                $source->newQuery()->whereKey($source->getKey())->lockForUpdate()->first();
                // Not a counter-booking either (a cancelled approval has one of the same kind): the document is booked anew then.
                $existing = JournalEntry::query()->where('kind', $kind)->where('source_type', $source->getMorphClass())->where('source_id', $source->getKey())
                    ->whereNull('reverses_id')->whereDoesntHave('reversal')->first();
                if ($existing !== null) {
                    return $existing; // already booked (documents are booked once)
                }
            }
            // Every booking needs an open period on its day; Kasmin never creates one by itself. The refusal names the
            // period in the way with its dates, so the documents wait and people see what to do.
            // Read with a shared lock: a closing of the period (which locks it for update) waits for the bookings in progress,
            // and a booking waits for a closing in progress – so nothing is booked into a period while it is being closed.
            $period = Period::of($date);
            $period = $period !== null ? Period::query()->whereKey($period->id)->sharedLock()->first() : null;
            if ($period === null || ($period->isClosed() && ! $closing)) {
                throw new AccountingException((string) $this->periods->refusal($date));
            }
            $rows = $this->lines($lines, $period, $kind === 'manual' && ! ($entry['reversal'] ?? false), $kind);
            $debit = array_sum(array_column($rows, 'debit_cents'));
            $credit = array_sum(array_column($rows, 'credit_cents'));
            if (count($rows) < 2 || $debit !== $credit || $debit <= 0) {
                throw AccountingException::because('unbalanced', ['debit' => Money::format($debit), 'credit' => Money::format($credit)]);
            }
            // Numbers run over all years and are never given twice, also not after the closing entries of a reopened
            // period were removed: the last number given is kept (locked while the next one is taken).
            $last = self::lockNumbering();
            $number = max($last, (int) JournalEntry::query()->max('number')) + 1;
            DB::table('system_meta')->where('key', 'journal_last_number')->update(['value' => (string) $number, 'updated_at' => now()]);
            $model = JournalEntry::query()->create([
                'number' => $number, 'date' => $date->toDateString(), 'text' => mb_substr(trim($entry['text']), 0, 250),
                'receipt' => $entry['receipt'] ?? null, 'receipt_path' => $receiptPath, 'kind' => $kind,
                'source_type' => $source?->getMorphClass(), 'source_id' => $source?->getKey(),
                // Made by the system (e.g. the opening) when created_by_id is given as null.
                'period_closing_id' => $entry['period_closing_id'] ?? null, 'created_by_id' => array_key_exists('created_by_id', $entry) ? $entry['created_by_id'] : self::author(),
            ]);
            foreach ($rows as $row) {
                $model->lines()->create($row);
            }
            // A deposit for an event whose period has begun already (e.g. an old receipt booked late) is moved at once.
            if (! in_array($kind, Deferrals::KINDS, true)) {
                foreach (array_unique(array_filter(array_map(fn (array $r) => $r['deferred_account_id'] !== null ? $r['event_id'] : null, $rows))) as $eventId) {
                    $event = Event::query()->find($eventId);
                    if ($event !== null && Deferrals::dueDay($event)?->lte(LocalTime::today()) === true) {
                        DB::afterCommit(fn () => app(Deferrals::class)->safelyFor($event));
                    }
                }
                // The same for a membership fee whose period has begun already.
                foreach (array_unique(array_filter(array_column($rows, 'deferred_until'), fn (?string $day) => $day !== null)) as $day) {
                    if (Deferrals::dueDayOf(Carbon::parse($day))?->lte(LocalTime::today()) === true) {
                        DB::afterCommit(fn () => app(Deferrals::class)->safelyForPeriods());
                    }
                }
            }
            if ($kind === 'manual') {
                Audit::record('journal.posted', $model, null, ['number' => $number, 'total' => $debit]);
            }

            return $model->load('lines');
        });
    }

    /**
     * The counter-booking of an entry: its lines the other way round, each on the account and the cost centre it has now. A
     * line on a deferral account goes back to its real account – the rule of the deferral applies again on the day of the
     * counter-booking, so it is deferred again if its event is still in a later period, else it takes the amount out of the
     * result.
     *
     * @return list<array{account: int, debit: int, credit: int, cost_center: int|null, fund: int|null, person_id: int|null, supplier_id: int|null, organisation_id: int|null, text: string|null, event: int|null, defer_until: string|null}>
     */
    public static function mirror(JournalEntry $entry): array
    {
        $entry->loadMissing('lines');

        return array_values($entry->lines->map(fn (JournalLine $l) => [
            'account' => $l->deferred_account_id ?? $l->account_id, 'debit' => $l->credit_cents, 'credit' => $l->debit_cents, 'cost_center' => $l->cost_center_id,
            'fund' => $l->fund_id, 'person_id' => $l->person_id, 'supplier_id' => $l->supplier_id, 'organisation_id' => $l->organisation_id, 'text' => $l->text,
            'event' => $l->event_id, 'defer_until' => $l->deferred_until?->toDateString(), // a membership fee waits for its period again
        ])->all());
    }

    /** A counter-entry with the opposite sides; dated on the original date while its period is open, else today. */
    public function reverse(JournalEntry $entry, ?string $text = null, \DateTimeInterface|string|null $date = null): JournalEntry
    {
        if (! in_array($entry->kind, self::REVERSIBLE, true) || $entry->source_type !== null) {
            throw AccountingException::because($entry->kind === 'opening' ? 'opening_not_reversible' : 'not_reversible');
        }
        $original = Period::of($entry->date);
        // On the day of the booking while its period is open, else today; that day needs an open period as well.
        $date ??= $original !== null && ! $original->isClosed() ? $entry->date : LocalTime::today();
        $this->periods->open($date);
        $reversal = DB::transaction(function () use ($entry, $text, $date) {
            // Locked and checked again: two clicks at once give one reversal.
            $locked = JournalEntry::query()->whereKey($entry->id)->lockForUpdate()->firstOrFail();
            if ($locked->reverses_id !== null || $locked->reversal()->exists()) {
                throw AccountingException::because('reversed');
            }
            if (($asset = self::assetOf($locked)) !== null) {
                throw AccountingException::because('asset_acquisition_reverse', ['name' => $asset->name]);
            }
            $lines = self::mirror($locked->load('lines')); // read under the lock: as the lines are now
            $reversal = $this->post(['date' => $date, 'text' => $text ?? __('accounting.reversal_of', ['number' => $entry->number, 'text' => $entry->text]),
                'kind' => $entry->kind, 'reversal' => true], $lines);
            $reversal->forceFill(['reverses_id' => $entry->id])->save();
            BankReconciliation::released($locked); // a reversed booking no longer confirms a line of the bank statement

            return $reversal;
        });
        Audit::record('journal.reversed', $entry, null, ['reversal' => $reversal->number]);

        return $reversal;
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     * @return list<array{account_id: int, debit_cents: int, credit_cents: int, cost_center_id: int|null, fund_id: int|null, person_id: int|null, supplier_id: int|null, organisation_id: int|null, text: string|null, event_id: int|null, deferred_account_id: int|null, deferred_until: string|null}>
     */
    private function lines(array $lines, Period $period, bool $manual, string $kind): array
    {
        $rows = [];
        foreach ($lines as $line) {
            $account = $line['account'] instanceof Account ? $line['account'] : (is_int($line['account']) || ctype_digit((string) $line['account'])
                ? Account::query()->find((int) $line['account']) : Account::query()->where('system_key', $line['account'])->first());
            if ($account === null || ($manual && ! $account->active)) {
                throw AccountingException::because('account');
            }
            if ($manual && $account->system_key === 'suspense') {
                // Kept by Kasmin from the payments, so it always is what is not assigned yet.
                throw AccountingException::because('suspense_typed', ['account' => $account->name]);
            }
            $debit = max(0, (int) ($line['debit'] ?? 0));
            $credit = max(0, (int) ($line['credit'] ?? 0));
            if (($debit > 0) === ($credit > 0)) {
                if ($debit === 0 && $credit === 0) {
                    continue; // empty lines are left out
                }
                throw AccountingException::because('both_sides');
            }
            $event = $this->event($line['event'] ?? null);
            // The first day of the period of a membership fee (never typed in: only documents name it).
            $until = ! $manual && is_string($line['defer_until'] ?? null) ? Carbon::parse($line['defer_until'])->toDateString() : null;
            if ($manual && $event !== null && ! $account->isResult()) {
                throw AccountingException::because('event_line', ['account' => $account->name]); // an event goes on income and expenses
            }
            // The real account of a line on "Prepaid expenses" or "Deferred income" (0.33): only Kasmin books there.
            $real = null;
            if (Deferrals::isDeferral($account)) {
                if ($manual) {
                    throw AccountingException::because('deferral_typed', ['account' => $account->name]);
                }
                $real = $this->realAccount($line['deferred_account'] ?? null);
                if ($event === null && $until === null) {
                    throw AccountingException::because('account');
                }
            }
            $costCenter = null;
            if ($account->isResult() || $real !== null) {
                $id = $line['cost_center'] ?? null;
                $costCenter = $id instanceof CostCenter ? $id : ($id !== null ? CostCenter::query()->find((int) $id) : null);
                $eventCenter = $event?->costCenterId();
                if ($manual && $event !== null && $costCenter !== null && Accounting::costCenters() && $costCenter->id !== ($eventCenter ?? CostCenter::default()->id)) {
                    // Typed in: only an event of the cost centre of the line (the one of its series, else the standard one).
                    throw AccountingException::because('event_cost_center', ['event' => $event->title, 'name' => $costCenter->name]);
                }
                $costCenter ??= ($eventCenter !== null ? CostCenter::query()->find($eventCenter) : null) ?? $account->defaultCostCenter ?? CostCenter::default();
            }
            // A deposit: income or expenses for an event in a later period wait on the deferral account (0.33) and are moved
            // into the period of the event when it starts (Deferrals). The line keeps its real account and cost centre.
            if ($event !== null && $account->isResult() && ! in_array($kind, Deferrals::NOT_DEFERRED, true) && Deferrals::later($event, $period)) {
                $real = $account;
                $account = Deferrals::accountFor($account);
            } elseif ($event === null && $until !== null && $account->isResult() && ! in_array($kind, Deferrals::NOT_DEFERRED, true) && Deferrals::after($until, $period)) {
                // A membership fee for a period in a later accounting period waits the same way (Deferrals).
                $real = $account;
                $account = Deferrals::accountFor($account);
            }
            if ($costCenter !== null && $account->isResult() && ! $period->costCenters()->whereKey($costCenter->id)->exists()) {
                if ($manual) {
                    throw AccountingException::because('inactive_cost_center', ['name' => $costCenter->name, 'period' => $period->name]);
                }
                $period->costCenters()->syncWithoutDetaching([$costCenter->id]); // a document of a project brings it back into the period
            }
            $fund = null;
            if ($account->system_key === 'funds') {
                $id = $line['fund'] ?? null;
                $fund = $id instanceof Fund ? $id : ($id !== null ? Fund::query()->find((int) $id) : null);
                $fund ??= Fund::default();
            }
            if (isset($line['person_id'], $line['organisation_id'])) {
                throw new AccountingException((string) __('organisations.errors.person_and_organisation')); // one open item has one owner
            }
            $rows[] = [
                'account_id' => $account->id, 'debit_cents' => $debit, 'credit_cents' => $credit, 'cost_center_id' => $costCenter?->id,
                'fund_id' => $fund?->id, 'person_id' => isset($line['person_id']) ? (int) $line['person_id'] : null,
                'supplier_id' => isset($line['supplier_id']) ? (int) $line['supplier_id'] : null,
                // An organisation of the address book on the receivables and credits, instead of a person.
                'organisation_id' => isset($line['organisation_id']) && in_array($account->system_key, self::PER_ORGANISATION, true) ? (int) $line['organisation_id'] : null,
                'text' => isset($line['text']) ? mb_substr((string) $line['text'], 0, 250) : null,
                'event_id' => $event?->id, 'deferred_account_id' => $real?->id, 'deferred_until' => $real !== null && $event === null ? $until : null,
            ];
        }

        return $rows;
    }

    /**
     * Locks the numbering of the bookings (post() takes the next number under this lock) and returns the last number given.
     * The row is only inserted while it is missing (the first booking of an installation): an INSERT IGNORE of a row that
     * exists takes a shared lock on it in InnoDB, and two bookings at once that both held it and then asked for the lock for
     * update waited for each other – one of them failed with a deadlock. Only reads with a lock: a
     * plain read here would fix the snapshot of the transaction before the wait.
     */
    public static function lockNumbering(): int
    {
        $row = fn () => DB::table('system_meta')->where('key', self::LAST_NUMBER);
        $last = $row()->lockForUpdate()->value('value');
        if ($last === null) {
            DB::table('system_meta')->insertOrIgnore(['key' => self::LAST_NUMBER, 'value' => '0', 'created_at' => now(), 'updated_at' => now()]); // a row to lock
            $last = $row()->lockForUpdate()->value('value');
        }

        return is_numeric($last) ? (int) $last : 0;
    }

    /** The real income or expense account of a deferred line. */
    private function realAccount(mixed $account): Account
    {
        $model = $account instanceof Account ? $account : ($account !== null ? Account::query()->find((int) $account) : null);
        if ($model === null || ! $model->isResult()) {
            throw AccountingException::because('account');
        }

        return $model;
    }

    /** The event of a line: a model or an id; an unknown one is refused. */
    private function event(mixed $event): ?Event
    {
        if ($event === null || $event === '') {
            return null;
        }
        if ($event instanceof Event) {
            return $event;
        }

        return Event::query()->find((int) $event) ?? throw AccountingException::because('event');
    }
}
