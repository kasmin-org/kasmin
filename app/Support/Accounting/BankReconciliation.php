<?php

namespace App\Support\Accounting;

use App\Models\Account;
use App\Models\Advance;
use App\Models\BankImport;
use App\Models\ExpenseClaim;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\OutgoingPayment;
use App\Models\Period;
use App\Models\Person;
use App\Models\Refund;
use App\Models\SupplierInvoice;
use App\Models\SupplierPayment;
use App\Models\TransferBatch;
use App\Support\Audit\Audit;
use App\Support\Finance\Credits;
use App\Support\Finance\Iban;
use App\Support\Input\TrimInput;
use App\Support\LocalTime;
use App\Support\Settings;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Bank reconciliation of outgoing payments (0.33). The bank import keeps the outgoing lines of a statement and matches
 * them with the bookings that already paid that money out – a payout of expense claims, a payment of a supplier invoice,
 * a refund, an advance, a typed booking. A payout counts as paid when it is triggered in Kasmin (R35): the booking is
 * made then, and a matched line only confirms it – nothing is booked a second time. A line without a booking (bank fees,
 * a direct debit, a transfer made in online banking only) is booked from the list; the bookings that no imported
 * statement shows are listed as well.
 *
 * Matching, from the most to the least certain (only bookings that take money out of the bank account of the line, are
 * not reversed and are not confirmed by another line, dated from 60 days before to 7 days after the line):
 * 1. the reference names Kasmin's own transfers (the end-to-end id of a SEPA transfer, e.g. KASMIN-S12) or a whole SEPA
 *    file (its identifier, e.g. KASMIN-20270705101530-K3X9QZ) and the amounts add up – certain;
 * 2. the IBAN of the payee and the amount are the same as of one payout (or of the payouts to that IBAN on one day,
 *    one transfer per person or supplier) – certain;
 * 3. the reference names the numbers of supplier invoices whose payments add up to the amount – certain;
 * 4. the amount is the total of one SEPA file whose payouts are all still open – certain when it is the only one (no single
 *    booking has the amount, and the line names no other payee, transfer or file), else the nearest file is a suggestion (Q30);
 * 5. only the amount is the same as of one booking – a suggestion (the payee named in the line first, else the nearest).
 * Each booking is confirmed by one line only. A line that was reset is never matched by itself again, only suggested.
 *
 * A line that is open (not matched, not ignored) is booked on "Unclear payments" at once, like an incoming payment that is not
 * assigned (Q29, R18): the bank in Kasmin then always follows the statement. Matching, booking or ignoring it books it back
 * from there; resetting it, or reversing the booking it confirmed, puts it there again (settle()).
 */
class BankReconciliation
{
    /** Bookings that take money out of a bank account and that a statement should show: payouts and typed bookings. */
    public const PAYOUTS = ['expense_payout', 'supplier_payment', 'refund', 'advance', 'manual'];

    /** What a line without a booking can be booked as. */
    public const BOOK_KINDS = ['account', 'supplier_invoice', 'expense_claims', 'refund', 'overpaid'];

    /** The days around a line in which its booking is looked for automatically, and when it is matched by hand. */
    public const DAYS_BEFORE = 60;

    public const DAYS_AFTER = 7;

    public const MANUAL_DAYS_BEFORE = 366;

    public const MANUAL_DAYS_AFTER = 31;

    /**
     * Bookings that never confirm a line: what the closing books, the opening, and the bookings of incoming payments – also
     * an incoming payment that "Ignore" books back from the bank (R18) takes no money out of the account. A move of a
     * payment (kind "credit") can: booked on another own bank account it is a transfer that leaves that account.
     */
    private const array NEVER = ['closing', 'allocation', 'depreciation', 'opening', 'payment', self::UNCLEAR];

    /** The kind of the bookings that keep an open line on "Unclear payments" and take it off again (Q29). */
    public const UNCLEAR = 'bank_line';

    /** @var list<string> lines that could not be booked by the last backfill, with the reason */
    public array $failures = [];

    /**
     * Accounts a line is not booked on directly: those kept per person or supplier, the equity of the funds, the allocations,
     * the payments not assigned yet, the deposits (they need their event) and the fixed assets (they need an entry of the
     * asset register: register the asset with "booked now", or book the supplier invoice).
     */
    public const NOT_TO_BOOK = [...Journal::PERSONAL, ...Journal::PER_SUPPLIER, 'funds', 'allocations', 'suspense', 'prepaid_expenses', 'deferred_income', 'fixed_assets'];

    /** @var array<int, Account> the bank account of each import, once looked up */
    private array $importAccounts = [];

    public function __construct(private readonly Journal $journal, private readonly SupplierInvoices $suppliers, private readonly ExpenseClaims $claims) {}

    /** The bank account of an import: the one with the IBAN or name the import names, else the standard bank (as for incoming payments). */
    public static function accountOf(?BankImport $import): Account
    {
        $name = trim((string) $import?->account);
        if ($name !== '') {
            $iban = Iban::normalise($name);
            $match = Account::query()->where('money', 'bank')->where('active', true)->orderBy('sort')->get()
                ->first(fn (Account $a) => ($a->iban !== null && Iban::normalise($a->iban) === $iban) || $a->name === $name);
            if ($match !== null) {
                return $match;
            }
        }

        return Account::system('bank');
    }

    /**
     * The accounts a line of the bank account can be booked on: active, not the bank account itself, not kept per person
     * or supplier (their lines need the person or the document), not the equity of the funds or the allocations.
     *
     * @return Collection<int, Account>
     */
    public static function bookableAccounts(int $bankId): Collection
    {
        return Account::query()->where('active', true)->whereKeyNot($bankId)
            ->where(fn ($query) => $query->whereNull('system_key')->orWhereNotIn('system_key', self::NOT_TO_BOOK))
            ->orderBy('sort')->orderBy('name')->get();
    }

    /** What the bank import stores to name a bank account: its IBAN, else its name. */
    public static function importName(Account $account): string
    {
        $iban = Iban::normalise((string) $account->iban);

        return $iban !== '' ? $iban : $account->name;
    }

    /**
     * The same line of a statement always gives the same hash, so a statement imported twice is recognised. Identical lines
     * within one file (e.g. two fees of the same amount on one day) are told apart by their count, the same fee on the
     * statements of two bank accounts by the account.
     */
    public static function hash(int $accountId, Carbon $date, int $cents, string $reference, string $name, string $iban, int $occurrence = 1): string
    {
        $hash = hash('sha256', implode('|', ['out', $accountId, $date->toDateString(), $cents, $reference, $name, $iban]));

        return $occurrence > 1 ? hash('sha256', $hash.'#'.$occurrence) : $hash;
    }

    /**
     * Keeps an outgoing line of a statement and matches it at once if that is certain (else a suggestion). Null if the
     * same line was imported before.
     */
    public function record(BankImport $import, Carbon $date, int $cents, string $reference, string $name, string $iban, int $occurrence = 1): ?OutgoingPayment
    {
        $account = $this->importAccounts[$import->id] ??= self::accountOf($import);
        $hash = self::hash($account->id, $date, $cents, $reference, $name, $iban, $occurrence);
        if (OutgoingPayment::query()->where('hash', $hash)->exists()) {
            return null;
        }
        try {
            $line = OutgoingPayment::query()->create([
                'bank_import_id' => $import->id, 'account_id' => $account->id, 'booked_on' => $date->toDateString(), 'amount_cents' => $cents,
                // stored without spaces and invisible characters at the ends (package 07); the key above keeps the texts as given
                'reference' => Str::limit(TrimInput::text($reference), 245) ?: null, 'name' => Str::limit(TrimInput::text($name), 245) ?: null, 'iban' => $iban !== '' ? $iban : null, 'hash' => $hash,
                'status' => 'unmatched', 'auto_match' => true,
            ]);
        } catch (QueryException $e) {
            if (OutgoingPayment::query()->where('hash', $hash)->value('id') !== null) {
                return null; // the same statement imported at the same moment
            }
            throw $e;
        }
        $this->matchLine($line);
        $this->settleQuietly($line);

        return $line->refresh();
    }

    /**
     * Matches every open line again – e.g. after a payout was recorded after the import. Certain matches are confirmed
     * (not for lines that were reset), the others suggested. $exceptImport: not the lines of that import.
     *
     * @return int lines matched now
     */
    public function matchOpen(?Account $bank = null, ?int $exceptImport = null): int
    {
        $matched = 0;
        OutgoingPayment::query()->whereIn('status', OutgoingPayment::OPEN)->when($bank, fn ($query, Account $a) => $query->where('account_id', $a->id))
            // The lines of the statement just imported were matched one by one already.
            ->when($exceptImport, fn ($query, int $id) => $query->where(fn ($q) => $q->whereNull('bank_import_id')->orWhere('bank_import_id', '!=', $id)))
            ->oldest('booked_on')->orderBy('id')->get()
            ->each(function (OutgoingPayment $line) use (&$matched) {
                $matched += $this->matchLine($line) ? 1 : 0;
            });

        return $matched;
    }

    /**
     * The bookings a line pays, if they can be found.
     *
     * @return array{0: list<int>, 1: bool} ids of the bookings, and whether that is certain
     */
    public function find(OutgoingPayment $line): array
    {
        $candidates = $this->candidates($line);
        if ($candidates->isEmpty()) {
            return [[], false];
        }
        $amount = $line->amount_cents;
        $sum = fn (Collection $c) => (int) $c->sum('cents');
        $ids = fn (Collection $c) => array_values($c->map(fn (array $c) => $c['entry']->id)->all());
        $reference = (string) $line->reference;

        // 1. The reference names Kasmin's own transfers or file.
        $tokens = self::tokens($reference);
        if ($tokens !== []) {
            $named = $candidates->filter(fn (array $c) => array_intersect($c['tokens'], $tokens) !== []);
            if ($named->isNotEmpty() && $sum($named) === $amount) {
                return [$ids($named), true];
            }
            // A transfer of many payments names only the first ones (the end-to-end id has 35 characters, "KASMIN-S12-13+"):
            // with the others of the same file to the same payee it makes the amount.
            $batches = $named->pluck('batch')->unique();
            $payees = $named->map(fn (array $c) => Iban::normalise((string) $c['iban']))->unique();
            if ($named->isNotEmpty() && $batches->count() === 1 && $batches->first() !== null && $payees->count() === 1 && $payees->first() !== '') {
                $transfer = $candidates->filter(fn (array $c) => $c['batch'] === $batches->first() && Iban::normalise((string) $c['iban']) === $payees->first());
                if ($sum($transfer) === $amount) {
                    return [$ids($transfer), true];
                }
            }
        }
        foreach (self::fileIds($reference) as $messageId) {
            $batch = TransferBatch::query()->where('message_id', $messageId)->value('id');
            $inFile = $candidates->filter(fn (array $c) => $batch !== null && $c['batch'] === (int) $batch);
            if ($inFile->isNotEmpty() && $sum($inFile) === $amount) {
                return [$ids($inFile), true];
            }
        }

        // 2. The IBAN of the payee and the amount.
        $iban = Iban::normalise((string) $line->iban);
        if ($iban !== '') {
            $same = $candidates->filter(fn (array $c) => $c['iban'] !== null && Iban::normalise($c['iban']) === $iban);
            $equal = $same->filter(fn (array $c) => $c['cents'] === $amount);
            if ($equal->count() === 1) {
                return [$ids($equal), true];
            }
            foreach ($same->groupBy(fn (array $c) => $c['entry']->date->toDateString()) as $day) {
                if ($day->count() > 1 && $sum($day) === $amount) {
                    return [$ids($day), true]; // one transfer per person or supplier
                }
            }
            if ($equal->count() > 1) {
                return [[$this->best($equal, $line)], false];
            }
        }

        // 3. The numbers of supplier invoices in the reference.
        $mentioned = $candidates->filter(fn (array $c) => $c['numbers'] !== [] && self::mentions($reference, $c['numbers']));
        if ($mentioned->isNotEmpty() && $sum($mentioned) === $amount) {
            return [$ids($mentioned), true];
        }

        // 4. The total of one SEPA file whose payouts are all still open (Q30): certain when it is the only such file and no
        // single booking has the amount as well; with several such files (or a booking of the same amount) the nearest file
        // is only suggested.
        $files = $candidates->filter(fn (array $c) => $c['batch'] !== null)->groupBy('batch')
            ->filter(fn (Collection $file, int|string $batch) => $sum($file) === $amount && $file->count() === (int) TransferBatch::query()->whereKey((int) $batch)->value('count'));
        if ($files->isNotEmpty()) {
            // The nearest: the day of its payouts closest to the line (the candidates come nearest first), the newer file first.
            $nearest = $files->map(fn (Collection $file) => $file->values()->all())
                ->sortBy(fn (array $file, int|string $batch) => [abs((int) $file[0]['entry']->date->diffInDays($line->booked_on, false)), -(int) $batch]);
            $batch = (int) $nearest->keys()->first();
            /** @var Collection<int, array{entry: JournalEntry, cents: int, iban: string|null, tokens: list<string>, batch: int|null, numbers: list<string>, names: list<string>}> $file */
            $file = $files->get($batch);
            $single = $candidates->contains(fn (array $c) => $c['cents'] === $amount && $c['batch'] !== $batch);
            // Only the amount speaks for the file: a line that names somebody else – the IBAN of a payee who is not in the
            // file (e.g. a direct debit of the same amount), Kasmin's transfers of none of its payouts, or another file – is
            // only a suggestion.
            $other = ($iban !== '' && $file->doesntContain(fn (array $c) => $c['iban'] !== null && Iban::normalise($c['iban']) === $iban))
                || ($tokens !== [] && $file->doesntContain(fn (array $c) => array_intersect($c['tokens'], $tokens) !== []))
                || self::fileIds($reference) !== [];

            return [$ids($file), $files->count() === 1 && ! $single && ! $other];
        }

        // 5. The amount alone.
        $equal = $candidates->filter(fn (array $c) => $c['cents'] === $amount);

        return $equal->isEmpty() ? [[], false] : [[$this->best($equal, $line)], false];
    }

    /**
     * Bookings a line could confirm: not reversed, not confirmed by another line, money out of the bank account of the
     * line, dated from 60 days before to 7 days after it ($wide, for matching by hand: a year before to a month after) –
     * the nearest first. With the amount taken out of the account and what Kasmin knows about the payee.
     *
     * @return Collection<int, array{entry: JournalEntry, cents: int, iban: string|null, tokens: list<string>, batch: int|null, numbers: list<string>, names: list<string>}>
     */
    public function candidates(OutgoingPayment $line, bool $wide = false): Collection
    {
        $entries = JournalEntry::query()->with('lines')->whereNull('reverses_id')->whereDoesntHave('reversal')->whereNotIn('kind', self::NEVER)
            ->whereDate('date', '>=', $line->booked_on->copy()->subDays($wide ? self::MANUAL_DAYS_BEFORE : self::DAYS_BEFORE)->toDateString())
            ->whereDate('date', '<=', $line->booked_on->copy()->addDays($wide ? self::MANUAL_DAYS_AFTER : self::DAYS_AFTER)->toDateString())
            ->whereHas('lines', fn ($query) => $query->where('account_id', $line->account_id)->where('credit_cents', '>', 0))
            ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('outgoing_payment_entries')->whereColumn('outgoing_payment_entries.journal_entry_id', 'journal_entries.id'))
            ->get()->filter(fn (JournalEntry $entry) => self::out($entry, $line->account_id) > 0)->values();
        $batches = DB::table('transfer_batch_entries')->whereIn('journal_entry_id', $entries->pluck('id')->all())->pluck('transfer_batch_id', 'journal_entry_id');
        $payees = $this->payees($entries);

        return $entries->map(function (JournalEntry $entry) use ($line, $batches, $payees): array {
            $payee = $payees[$entry->id] ?? ['iban' => null, 'tokens' => [], 'numbers' => [], 'names' => []];
            $cents = self::out($entry, $line->account_id);

            return ['entry' => $entry, 'cents' => $cents, 'iban' => $payee['iban'], 'tokens' => $payee['tokens'],
                'batch' => isset($batches[$entry->id]) ? (int) $batches[$entry->id] : null, 'numbers' => $payee['numbers'], 'names' => $payee['names']];
        })->sortBy(fn (array $c) => [abs((int) $c['entry']->date->diffInDays($line->booked_on, false)), $c['entry']->number])->values();
    }

    /**
     * Confirms the suggestion of a line ($entryIds empty), or links bookings by hand: they must take exactly the amount
     * of the line out of its bank account and must not be reversed or confirmed by another line. Nothing is booked.
     *
     * @param  list<int>  $entryIds
     */
    public function match(OutgoingPayment $line, array $entryIds, ?Person $by = null): OutgoingPayment
    {
        $confirming = $entryIds === [];
        DB::transaction(function () use ($line, $entryIds, $confirming, $by) {
            $this->lock($line);
            $ids = $confirming ? array_map(intval(...), (array) $line->suggestion) : $entryIds;
            $this->linkChecked($line, $ids, $confirming ? 'confirmed' : 'manual', $by);
        });
        $this->refreshSuggestions($line);

        return $line->refresh();
    }

    /**
     * Books a line that has no booking yet, on its day and from its bank account, and the line then confirms it:
     * - account: a typed booking on an account – bank fees, something paid by card, money taken to the cash box – with
     *   account_id, cost_center_id and text;
     * - supplier_invoice: the payment of an open supplier invoice, e.g. a direct debit (supplier_invoice_id);
     * - expense_claims: the payout of approved expense claims that were transferred in online banking (expense_claim_ids;
     *   together exactly the amount; no SEPA file);
     * - refund: a proposed refund paid back in online banking (refund_id; the same amount);
     * - overpaid (Q15): more money went to a person than Kasmin booked (e.g. 80.00 transferred for a claim of 50.00): the
     *   bookings that are part of the line (entry_ids, e.g. the payout; may be none) and the difference as an advance to the
     *   person (person_id, text as its purpose). The person gives it back or it is settled with the next receipts.
     *
     * @param  array{kind?: string|null, account_id?: int|string|null, cost_center_id?: int|string|null, text?: string|null, supplier_invoice_id?: int|string|null, expense_claim_ids?: list<int|string>|null, refund_id?: int|string|null, person_id?: int|string|null, entry_ids?: list<int|string>|null}  $data
     */
    public function book(OutgoingPayment $line, array $data, ?Person $by = null): OutgoingPayment
    {
        $kind = (string) ($data['kind'] ?? match (true) {
            filled($data['supplier_invoice_id'] ?? null) => 'supplier_invoice',
            filled($data['expense_claim_ids'] ?? null) => 'expense_claims',
            filled($data['refund_id'] ?? null) => 'refund',
            default => 'account',
        });
        if (! in_array($kind, self::BOOK_KINDS, true)) {
            throw AccountingException::because('bank_kind');
        }
        DB::transaction(function () use ($line, $data, $by, $kind) {
            $this->lock($line);
            if (! in_array($line->status, OutgoingPayment::OPEN, true)) {
                throw AccountingException::because('bank_line_done');
            }
            $first = Period::query()->min('starts_on');
            if ($first === null || $line->booked_on->toDateString() < Carbon::parse((string) $first)->toDateString()) {
                throw AccountingException::because('bank_before_start');
            }
            $bank = Account::query()->findOrFail($line->account_id);
            $entries = match ($kind) {
                'supplier_invoice' => $this->bookSupplierPayment($line, $bank, (int) ($data['supplier_invoice_id'] ?? 0), $by),
                'expense_claims' => $this->bookPayout($line, $bank, array_map(intval(...), (array) ($data['expense_claim_ids'] ?? [])), $by),
                'refund' => $this->bookRefund($line, $bank, (int) ($data['refund_id'] ?? 0)),
                'overpaid' => $this->bookOverpaid($line, $bank, $data, $by),
                default => [$this->bookOnAccount($line, $bank, $data, $by)],
            };
            $this->linkChecked($line, array_map(fn (JournalEntry $e) => $e->id, $entries), 'booked', $by);
        });
        $this->refreshSuggestions($line);

        return $line->refresh();
    }

    /** A line that needs no booking in Kasmin (e.g. from before the accounting): out of the list, with the reason. */
    public function ignore(OutgoingPayment $line, string $reason, ?Person $by = null): OutgoingPayment
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw AccountingException::because('reason');
        }
        DB::transaction(function () use ($line, $reason, $by) {
            $this->lock($line);
            if (! in_array($line->status, OutgoingPayment::OPEN, true)) {
                throw AccountingException::because('bank_line_done');
            }
            $line->forceFill(['status' => 'ignored', 'note' => mb_substr($reason, 0, 250), 'suggestion' => null, 'matched_by_id' => $by?->id, 'matched_at' => now()])->save();
            $this->settle($line, $by); // off "Unclear payments" again (Q29)
        });
        Audit::record('bank_line.ignored', $line, null, ['reason' => mb_substr($reason, 0, 250), 'by' => $by?->id]);

        return $line;
    }

    /**
     * Makes a matched or ignored line open again (a wrong match). Its bookings stay as they are – a booking made from the
     * line is reversed in the journal if it was wrong. The line is then only suggested, never matched by itself again.
     */
    public function reset(OutgoingPayment $line, ?Person $by = null): OutgoingPayment
    {
        DB::transaction(function () use ($line, $by) {
            $this->lock($line);
            if (in_array($line->status, OutgoingPayment::OPEN, true)) {
                throw AccountingException::because('bank_line_open');
            }
            DB::table('outgoing_payment_entries')->where('outgoing_payment_id', $line->id)->delete();
            $line->forceFill(['status' => 'unmatched', 'match' => null, 'note' => null, 'suggestion' => null, 'matched_by_id' => null, 'matched_at' => null, 'auto_match' => false])->save();
            $this->settle($line, $by); // open again: on "Unclear payments" again (Q29)
        });
        Audit::record('bank_line.reset', $line, null, ['by' => $by?->id]);
        $this->matchLine($line, certain: false);

        return $line->refresh();
    }

    /** A text in the language of the installation (texts of bookings), whoever triggers it. */
    public static function text(string $key): string
    {
        $locale = Settings::get('default_locale');

        return (string) trans('accounting.bank.'.$key, [], in_array($locale, ['de', 'en'], true) ? $locale : app()->getLocale());
    }

    /**
     * Whether a statement line confirms the booking. $locked: read with a lock, i.e. what is committed now – inside a
     * transaction that decides by it (a plain read on MariaDB/MySQL sees the snapshot of its first read).
     */
    public static function confirms(JournalEntry $entry, bool $locked = false): bool
    {
        $query = DB::table('outgoing_payment_entries')->where('journal_entry_id', $entry->id);

        return $locked ? $query->sharedLock()->value('outgoing_payment_id') !== null : $query->exists(); // no lock inside EXISTS (MariaDB)
    }

    /**
     * A booking that is reversed (or deleted with its cost centre) no longer confirms a line: the line is open again –
     * also when it confirmed further bookings, because together they no longer make its amount. Called inside the
     * transaction that reverses or deletes the booking.
     */
    public static function released(JournalEntry $entry): void
    {
        $lines = DB::table('outgoing_payment_entries')->where('journal_entry_id', $entry->id)->pluck('outgoing_payment_id')->map(fn ($id) => (int) $id)->all();
        if ($lines === []) {
            return;
        }
        DB::table('outgoing_payment_entries')->whereIn('outgoing_payment_id', $lines)->delete();
        OutgoingPayment::query()->whereKey($lines)->update(['status' => 'unmatched', 'match' => null, 'suggestion' => null, 'matched_by_id' => null, 'matched_at' => null, 'updated_at' => now()]);
        Audit::record('bank_line.released', null, null, ['booking' => $entry->number, 'lines' => $lines]);
        // Open again: on "Unclear payments" again (Q29) – if that day has no open period, the backfill books it later.
        $reconciliation = app(self::class);
        OutgoingPayment::query()->whereKey($lines)->orderBy('id')->lockForUpdate()->get()->each(fn (OutgoingPayment $line) => $reconciliation->settleQuietly($line));
    }

    /**
     * Q29: an open line is booked on "Unclear payments" ("Unclear payments to bank", the money left the account and whose it
     * is, is open), like an incoming payment that is not assigned (R18) – so the bank in Kasmin follows the statement. Once
     * it is matched, booked or ignored, it is booked back ("bank to Unclear payments"): what it paid is in the bookings it
     * confirms (or, ignored, nothing). Reset or released, it is booked there again. Works out what is missing from what is
     * booked, so it is safe to call again; on the day of the line while its period is open, else today. A line from before
     * the start of the accounting, or of a day without a period yet, waits (the backfill books it once the period exists).
     * Inside a transaction with the line locked (or just created). Throws when the day has no open period.
     */
    public function settle(OutgoingPayment $line, ?Person $by = null): ?JournalEntry
    {
        if (! Accounting::used()) {
            return null;
        }
        $suspense = Account::system('suspense');
        // The bookings of the line first (index on the source), then their lines: not every line of "Unclear payments" each time.
        $entries = JournalEntry::query()->where('source_type', $line->getMorphClass())->where('source_id', $line->id)->where('kind', self::UNCLEAR)->pluck('id')->all();
        $have = $entries === [] ? 0 : (int) JournalLine::query()->where('account_id', $suspense->id)->whereIn('journal_entry_id', $entries)
            ->selectRaw('COALESCE(SUM(debit_cents), 0) - COALESCE(SUM(credit_cents), 0) AS balance')->value('balance');
        $delta = (self::waits($line) ? $line->amount_cents : 0) - $have;
        if ($delta === 0) {
            return null;
        }
        $bank = Account::query()->findOrFail($line->account_id);
        $day = Period::of($line->booked_on)?->isClosed() === false ? $line->booked_on->copy() : LocalTime::today();
        $date = $line->booked_on->copy();
        $date->locale(self::locale());
        $text = self::text($delta > 0 ? 'entry.unclear' : ($line->status === 'ignored' ? 'entry.ignored' : 'entry.cleared')).': '.self::defaultText($line);
        $cents = abs($delta);

        return $this->journal->post([
            'date' => $day, 'text' => mb_substr($text.($day->isSameDay($line->booked_on) ? '' : ' ('.$date->isoFormat('L').')'), 0, 250),
            'kind' => self::UNCLEAR, 'source' => $line, 'once' => false, 'created_by_id' => $by?->id,
        ], $delta > 0
            ? [['account' => $suspense, 'debit' => $cents], ['account' => $bank, 'credit' => $cents]]
            : [['account' => $bank, 'debit' => $cents], ['account' => $suspense, 'credit' => $cents]]);
    }

    /**
     * Whether a line waits on "Unclear payments" (Q29): open, from the start of the accounting on, and its day lies in an open
     * period – or it was there before (then it goes back there today, e.g. reset after its period was closed). A line of a
     * closed period that was never there (an old statement imported late, a line from before 0.41) is not booked into it.
     */
    public static function waits(OutgoingPayment $line): bool
    {
        if (! in_array($line->status, OutgoingPayment::OPEN, true)) {
            return false;
        }
        $first = Period::query()->min('starts_on');
        $period = Period::of($line->booked_on);
        if ($first === null || $period === null || $line->booked_on->toDateString() < Carbon::parse((string) $first)->toDateString()) {
            return false;
        }

        return ! $period->isClosed() || JournalEntry::query()->where('kind', self::UNCLEAR)->where('source_type', $line->getMorphClass())->where('source_id', $line->id)->exists();
    }

    /**
     * Books what is missing on "Unclear payments" for every line (Q29) – the open lines of the time before this was built,
     * lines whose period was created later, a booking that failed. Safe to run again. Returns the number of bookings made.
     */
    public function backfill(): int
    {
        $this->failures = [];
        $first = Period::query()->min('starts_on');
        if ($first === null || ! Accounting::used()) {
            return 0;
        }
        $made = 0;
        $type = (new OutgoingPayment)->getMorphClass();
        $booked = fn ($query) => $query->selectRaw('1')->from('journal_entries')->where('journal_entries.kind', self::UNCLEAR)
            ->where('journal_entries.source_type', $type)->whereColumn('journal_entries.source_id', 'outgoing_payments.id');
        // What is on "Unclear payments" per line, read once: a line whose balance is what it should be is left alone (the
        // nightly run would otherwise lock and read every line ever imported). settle() decides again under the lock.
        $c = DB::getQueryGrammar()->wrap(...); // 96A: names in raw SQL with the prefix of the tables
        $have = DB::table('journal_lines')->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
            ->where('journal_entries.kind', self::UNCLEAR)->where('journal_entries.source_type', $type)
            ->where('journal_lines.account_id', Account::system('suspense')->id)->groupBy('journal_entries.source_id')
            ->selectRaw("{$c('journal_entries.source_id')} AS line, SUM({$c('journal_lines.debit_cents')}) AS debit, SUM({$c('journal_lines.credit_cents')}) AS credit")->get()
            ->mapWithKeys(fn ($row) => [(int) $row->line => (int) $row->debit - (int) $row->credit])->all();
        $periods = Period::query()->get(['starts_on', 'ends_on', 'status']);
        $wanted = function (OutgoingPayment $line) use ($have, $periods): int {
            $day = $line->booked_on->toDateString();
            $period = $periods->first(fn (Period $p) => $p->starts_on->toDateString() <= $day && $p->ends_on->toDateString() >= $day);
            $waits = in_array($line->status, OutgoingPayment::OPEN, true) && $period !== null && (! $period->isClosed() || array_key_exists($line->id, $have));

            return $waits ? $line->amount_cents : 0;
        };
        OutgoingPayment::query()->whereDate('booked_on', '>=', Carbon::parse((string) $first)->toDateString())
            ->where(fn ($query) => $query->whereIn('status', OutgoingPayment::OPEN)->orWhereExists($booked))
            ->lazyById(200)->each(function (OutgoingPayment $line) use (&$made, $have, $wanted) { // in the order of the ids only: lazyById pages by the id
                if (($have[$line->id] ?? 0) === $wanted($line)) {
                    return; // nothing missing
                }
                try {
                    $made += DB::transaction(function () use ($line) {
                        $this->lock($line);

                        return $this->settle($line) !== null ? 1 : 0;
                    });
                } catch (AccountingException $e) {
                    $this->failures[] = self::text('default_text').' '.$line->booked_on->toDateString().' '.Money::format($line->amount_cents).': '.$e->getMessage();
                }
            });

        return $made;
    }

    /**
     * settle(), but a missing period does not stop the change: the backfill books it once the period exists. The line is
     * locked and read again first, as everywhere else: a backfill at the same moment (e.g. the nightly run during an
     * import) would otherwise book it on "Unclear payments" a second time.
     */
    private function settleQuietly(OutgoingPayment $line): void
    {
        try {
            DB::transaction(function () use ($line) {
                $this->lock($line);
                $this->settle($line);
            });
        } catch (AccountingException) {
            // No open period on the day of the line or today: booked by the backfill later.
        }
    }

    private static function locale(): string
    {
        $locale = Settings::get('default_locale');

        return in_array($locale, ['de', 'en'], true) ? $locale : app()->getLocale();
    }

    /**
     * Payouts and typed bookings that took money out of a bank account but that no imported statement shows – within the
     * days the imported lines of that account cover (from a week before the first to the last one). The newest first.
     *
     * @return Collection<int, array{entry: JournalEntry, account: Account, cents: int, days: int}> days: before the last imported line
     */
    public function unconfirmed(?Account $bank = null): Collection
    {
        $rows = collect();
        $accounts = $bank !== null ? collect([$bank]) : Account::query()->where('money', 'bank')->orderBy('sort')->get();
        foreach ($accounts as $account) {
            $first = OutgoingPayment::query()->where('account_id', $account->id)->min('booked_on');
            $last = OutgoingPayment::query()->where('account_id', $account->id)->max('booked_on');
            if ($first === null || $last === null) {
                continue;
            }
            $lastDay = Carbon::parse((string) $last);
            JournalEntry::query()->with('lines')->whereIn('kind', self::PAYOUTS)->whereNull('reverses_id')->whereDoesntHave('reversal')
                ->whereDate('date', '>=', Carbon::parse((string) $first)->subDays(7)->toDateString())->whereDate('date', '<=', $lastDay->toDateString())
                ->whereHas('lines', fn ($query) => $query->where('account_id', $account->id)->where('credit_cents', '>', 0))
                ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('outgoing_payment_entries')->whereColumn('outgoing_payment_entries.journal_entry_id', 'journal_entries.id'))
                ->orderByDesc('date')->orderByDesc('number')->get()
                ->each(function (JournalEntry $entry) use ($rows, $account, $lastDay) {
                    $cents = self::out($entry, $account->id);
                    if ($cents > 0) {
                        $rows->push(['entry' => $entry, 'account' => $account, 'cents' => $cents, 'days' => (int) $entry->date->diffInDays($lastDay, true)]);
                    }
                });
        }

        return $rows->values();
    }

    /**
     * Remembers a SEPA file and the payouts in it, so that a statement line with its total or its identifier is recognised.
     *
     * @param  list<JournalEntry>  $entries
     */
    public static function recordFile(string $messageId, Account $from, Carbon $executionOn, string $kind, array $entries, ?Person $by = null): void
    {
        if ($entries === []) {
            return; // nothing booked (before the start of the accounting): nothing to confirm
        }
        $total = array_sum(array_map(fn (JournalEntry $e) => self::out($e, $from->id), $entries));
        $batch = TransferBatch::query()->create(['message_id' => mb_substr($messageId, 0, 35), 'account_id' => $from->id, 'execution_on' => $executionOn->toDateString(),
            'total_cents' => $total, 'count' => count($entries), 'kind' => $kind, 'created_by_id' => $by->id ?? (auth()->id() !== null ? (int) auth()->id() : null)]);
        $batch->entries()->attach(array_map(fn (JournalEntry $e) => $e->id, $entries));
    }

    /**
     * Kasmin's own transfers named in a reference: the parts of the end-to-end ids of its SEPA transfers, A = expense
     * claim (KASMIN-A12, or KASMIN-P3-12-13 for one transfer per person), S = supplier payment (KASMIN-S7-8). Read with
     * the spaces of the statement and without them, because banks break long references into lines.
     *
     * @return list<string> e.g. ['A12', 'S7']
     */
    public static function tokens(string $reference): array
    {
        $tokens = [];
        $upper = Str::upper($reference);
        foreach ([(string) preg_replace('/\s+/', ' ', $upper), (string) preg_replace('/\s+/', '', $upper)] as $text) {
            if (preg_match_all('/KASMIN-?([AS])(\d+(?:-\d+)*)/', $text, $found, PREG_SET_ORDER) > 0) {
                foreach ($found as $m) {
                    foreach (explode('-', $m[2]) as $id) {
                        $tokens[] = $m[1].$id;
                    }
                }
            }
            if (preg_match_all('/KASMIN-?P\d+-(\d+(?:-\d+)*)/', $text, $found, PREG_SET_ORDER) > 0) {
                foreach ($found as $m) {
                    foreach (explode('-', $m[1]) as $id) {
                        $tokens[] = 'A'.$id;
                    }
                }
            }
        }

        return array_values(array_unique($tokens));
    }

    /**
     * Identifiers of Kasmin's SEPA files named in a reference (also as the payment information, with "-1" at the end).
     *
     * @return list<string> e.g. ['KASMIN-20270705101530-K3X9QZ']
     */
    public static function fileIds(string $reference): array
    {
        $ids = [];
        $upper = Str::upper($reference);
        foreach ([$upper, (string) preg_replace('/\s+/', '', $upper)] as $text) {
            if (preg_match_all('/KASMIN-?(\d{14})-?([A-Z0-9]{6})/', $text, $found, PREG_SET_ORDER) > 0) {
                foreach ($found as $m) {
                    $ids[] = 'KASMIN-'.$m[1].'-'.$m[2];
                }
            }
        }

        return array_values(array_unique($ids));
    }

    /**
     * Whether a reference names one of the numbers (as a whole word; numbers of at least three characters).
     *
     * @param  list<string>  $numbers
     */
    private static function mentions(string $reference, array $numbers): bool
    {
        $text = Str::upper((string) preg_replace('/\s+/', ' ', $reference));
        foreach ($numbers as $number) {
            $number = Str::upper(trim($number));
            if (mb_strlen($number) >= 3 && preg_match('/(^|[^A-Z0-9])'.preg_quote($number, '/').'($|[^A-Z0-9])/u', $text) === 1) {
                return true;
            }
        }

        return false;
    }

    /** What a booking takes out of the account: credit minus debit on its lines of that account. */
    public static function out(JournalEntry $entry, int $accountId): int
    {
        return (int) $entry->lines->where('account_id', $accountId)->sum(fn (JournalLine $l) => $l->credit_cents - $l->debit_cents);
    }

    /**
     * Inside a transaction, with the line locked: links it with the bookings after reading them again with locks – the
     * line still open, every booking not reversed, not confirmed by another line and taking money out of the bank account
     * of the line, together exactly its amount. Throws otherwise.
     *
     * @param  list<int>  $ids
     */
    private function linkChecked(OutgoingPayment $line, array $ids, string $how, ?Person $by): void
    {
        if (! in_array($line->status, OutgoingPayment::OPEN, true)) {
            throw AccountingException::because('bank_line_done');
        }
        $ids = array_values(array_unique(array_map(intval(...), $ids)));
        if ($ids === []) {
            throw AccountingException::because('bank_no_bookings');
        }
        $entries = JournalEntry::query()->with('lines')->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get();
        if ($entries->count() !== count($ids) || $entries->contains(fn (JournalEntry $e) => $e->reverses_id !== null || in_array($e->kind, self::NEVER, true)
            || $e->reversal()->exists() || self::out($e, $line->account_id) <= 0)) {
            throw AccountingException::because('bank_no_bookings');
        }
        if (DB::table('outgoing_payment_entries')->whereIn('journal_entry_id', $ids)->exists()) {
            throw AccountingException::because('bank_entry_taken');
        }
        $cents = (int) $entries->sum(fn (JournalEntry $e) => self::out($e, $line->account_id));
        if ($cents !== $line->amount_cents) {
            throw AccountingException::because('bank_amount', ['sum' => Money::format($cents), 'amount' => Money::format($line->amount_cents)]);
        }
        $this->link($line, $ids, $how, $by);
    }

    /** Matches one line: certain matches are confirmed (unless $certain is false or the line was reset), the others suggested. */
    private function matchLine(OutgoingPayment $line, bool $certain = true): bool
    {
        [$ids, $sure] = $this->find($line);
        if ($ids !== [] && $sure && $certain && $line->auto_match) {
            try {
                DB::transaction(function () use ($line, $ids) {
                    $this->lock($line);
                    $this->linkChecked($line, $ids, 'auto', null);
                });

                return true;
            } catch (AccountingException|QueryException) {
                // Matched, taken or reversed at the same moment: what is left is only a suggestion.
                $line->refresh();
                [$ids] = $this->find($line);
            }
        }
        OutgoingPayment::query()->whereKey($line->id)->whereIn('status', OutgoingPayment::OPEN)->update([
            'status' => $ids === [] ? 'unmatched' : 'suggested', 'suggestion' => $ids === [] ? null : json_encode($ids), 'updated_at' => now(),
        ]);

        return false;
    }

    /** After a line was matched: other lines whose suggestion it took get a new one. */
    private function refreshSuggestions(OutgoingPayment $line): void
    {
        $taken = DB::table('outgoing_payment_entries')->where('outgoing_payment_id', $line->id)->pluck('journal_entry_id')->map(fn ($id) => (int) $id)->all();
        if ($taken === []) {
            return;
        }
        OutgoingPayment::query()->where('status', 'suggested')->whereKeyNot($line->id)->get()
            ->filter(fn (OutgoingPayment $other) => array_intersect(array_map(intval(...), (array) $other->suggestion), $taken) !== [])
            ->each(fn (OutgoingPayment $other) => $this->matchLine($other, certain: false));
    }

    /** @param  list<int>  $ids */
    private function link(OutgoingPayment $line, array $ids, string $how, ?Person $by): void
    {
        DB::table('outgoing_payment_entries')->insert(array_map(fn (int $id) => ['outgoing_payment_id' => $line->id, 'journal_entry_id' => $id], $ids));
        $line->forceFill(['status' => 'matched', 'match' => $how, 'suggestion' => null, 'matched_by_id' => $by?->id, 'matched_at' => now()])->save();
        $this->settle($line, $by); // what it paid is in the bookings now: off "Unclear payments" (Q29)
        Audit::record('bank_line.matched', $line, null, ['bookings' => $ids, 'how' => $how]);
    }

    /**
     * Money that went to a person beyond what Kasmin booked (Q15): the difference between the line and the bookings that
     * are part of it becomes an advance to the person, handed out on the day of the line from its bank account. The line
     * then confirms the bookings and the advance together.
     *
     * @param  array<string, mixed>  $data
     * @return list<JournalEntry>
     */
    private function bookOverpaid(OutgoingPayment $line, Account $bank, array $data, ?Person $by): array
    {
        $person = Person::query()->whereNull('anonymised_at')->find((int) ($data['person_id'] ?? 0)) ?? throw AccountingException::because('expense_person');
        $ids = array_values(array_unique(array_map(intval(...), (array) ($data['entry_ids'] ?? []))));
        $entries = JournalEntry::query()->with('lines')->whereIn('id', $ids)->get();
        if ($entries->count() !== count($ids)) {
            throw AccountingException::because('bank_no_bookings');
        }
        $rest = $line->amount_cents - (int) $entries->sum(fn (JournalEntry $e) => self::out($e, $line->account_id));
        if ($rest <= 0) {
            throw AccountingException::because('overpaid_none');
        }
        $what = trim((string) ($data['text'] ?? '')) !== '' ? trim((string) $data['text']) : self::defaultText($line);
        $advance = app(Advances::class)->handOut($person, $rest, $bank, self::bookingDay($line), ExpenseClaims::text('entry.overpaid', ['what' => $what]), $by);
        $entry = JournalEntry::query()->where('kind', 'advance')->where('source_type', $advance->getMorphClass())->where('source_id', $advance->id)->firstOrFail();

        return [...$entries->all(), $entry];
    }

    /** @param  array<string, mixed>  $data */
    private function bookOnAccount(OutgoingPayment $line, Account $bank, array $data, ?Person $by): JournalEntry
    {
        $account = self::bookableAccounts($bank->id)->firstWhere('id', (int) ($data['account_id'] ?? 0)) ?? throw AccountingException::because('bank_account');
        $text = trim((string) ($data['text'] ?? ''));
        $center = $account->isResult() && filled($data['cost_center_id'] ?? null) ? (int) $data['cost_center_id'] : null;
        $day = self::bookingDay($line);
        $text = $text !== '' ? $text : self::defaultText($line);
        if (! $day->isSameDay($line->booked_on)) {
            $date = $line->booked_on->copy();
            $date->locale(self::locale());
            $text = mb_substr($text, 0, 235).' ('.$date->isoFormat('L').')';
        }

        return $this->journal->post(['date' => $day, 'text' => $text, 'kind' => 'manual', 'created_by_id' => $by?->id], [
            ['account' => $account, 'debit' => $line->amount_cents, 'cost_center' => $center],
            ['account' => $bank, 'credit' => $line->amount_cents],
        ]);
    }

    /** @return list<JournalEntry> */
    private function bookSupplierPayment(OutgoingPayment $line, Account $bank, int $invoiceId, ?Person $by): array
    {
        $invoice = SupplierInvoice::query()->find($invoiceId) ?? throw AccountingException::because('bank_choose_supplier_invoice');
        $payment = $this->suppliers->pay([$invoice], $bank, self::bookingDay($line), false, false, $by, $line->amount_cents)['payments'][0];

        return [$this->suppliers->bookedPayment($payment) ?? throw AccountingException::because('bank_no_bookings')];
    }

    /**
     * @param  list<int>  $ids
     * @return list<JournalEntry>
     */
    private function bookPayout(OutgoingPayment $line, Account $bank, array $ids, ?Person $by): array
    {
        $ids = array_values(array_unique($ids));
        $claims = ExpenseClaim::query()->with('person')->whereIn('id', $ids)->get();
        if ($ids === [] || $claims->count() !== count($ids)) {
            throw AccountingException::because('bank_choose_expense_claims');
        }
        $sum = (int) $claims->sum('amount_cents');
        if ($sum !== $line->amount_cents) {
            throw AccountingException::because('bank_amount', ['sum' => Money::format($sum), 'amount' => Money::format($line->amount_cents)]);
        }
        $this->claims->pay($claims, $bank, self::bookingDay($line), false, $by, sepa: false);

        return array_values(JournalEntry::query()->with('lines')->where('kind', 'expense_payout')->where('source_type', (new ExpenseClaim)->getMorphClass())->whereIn('source_id', $ids)
            ->whereNull('reverses_id')->whereDoesntHave('reversal')->orderBy('id')->get()->all());
    }

    /** @return list<JournalEntry> */
    private function bookRefund(OutgoingPayment $line, Account $bank, int $refundId): array
    {
        $refund = Refund::query()->find($refundId);
        if ($refund === null || $refund->status !== 'proposed') {
            throw AccountingException::because('bank_choose_refund');
        }
        if ($refund->amount_cents !== $line->amount_cents) {
            throw AccountingException::because('bank_amount', ['sum' => Money::format($refund->amount_cents), 'amount' => Money::format($line->amount_cents)]);
        }
        try {
            app(Credits::class)->markRefunded($refund, self::bookingDay($line));
        } catch (RuntimeException $e) {
            throw $e instanceof AccountingException ? $e : new AccountingException($e->getMessage());
        }
        // Booked now and not only after the transaction, so that the line can confirm it (booked once: the later call finds it).
        $entry = app(DocumentBookings::class)->bookRefund($refund) ?? throw AccountingException::because('bank_no_bookings');
        if (self::out($entry, $bank->id) <= 0) {
            throw AccountingException::because('bank_refund_account', ['account' => (string) Account::query()->whereKey($entry->lines->firstWhere('credit_cents', '>', 0)?->account_id)->value('name')]);
        }

        return [$entry];
    }

    /**
     * The day a booking made from a line gets: the day of the line – today when its period is closed (e.g. a line that waited
     * on "Unclear payments" over the closing of its year, Q29), as when it is booked back from there. A day without a period
     * stays and is refused like every booking.
     */
    private static function bookingDay(OutgoingPayment $line): Carbon
    {
        return Period::of($line->booked_on)?->isClosed() === true ? LocalTime::today() : $line->booked_on->copy();
    }

    /** The text of a booking made from a line: the payee and the reference of the statement. */
    public static function defaultText(OutgoingPayment $line): string
    {
        $text = trim(collect([$line->name, $line->reference])->filter(fn ($v) => trim((string) $v) !== '')->implode(': '));

        return $text !== '' ? mb_substr($text, 0, 250) : self::text('default_text');
    }

    /**
     * Who the bookings paid, as far as Kasmin knows, read for all of them at once: the IBAN copied at the payout, the parts
     * of the end-to-end ids of their SEPA transfers, the numbers of the supplier invoices and the names of the payees.
     *
     * @param  Collection<int, JournalEntry>  $entries
     * @return array<int, array{iban: string|null, tokens: list<string>, numbers: list<string>, names: list<string>}>
     */
    private function payees(Collection $entries): array
    {
        $types = ['claim' => (new ExpenseClaim)->getMorphClass(), 'payment' => (new SupplierPayment)->getMorphClass(), 'refund' => (new Refund)->getMorphClass(), 'advance' => (new Advance)->getMorphClass()];
        $ids = fn (string $type) => $entries->where('source_type', $type)->pluck('source_id')->map(fn ($id) => (int) $id)->unique()->values()->all();
        $claims = ExpenseClaim::query()->with('person')->whereIn('id', $ids($types['claim']))->get()->keyBy('id');
        $payments = SupplierPayment::query()->with('invoice.supplier')->whereIn('id', $ids($types['payment']))->get()->keyBy('id');
        $refunds = Refund::query()->whereIn('id', $ids($types['refund']))->get()->keyBy('id');
        $advances = Advance::query()->with('person')->whereIn('id', $ids($types['advance']))->get()->keyBy('id');
        $payees = [];
        foreach ($entries as $entry) {
            $id = (int) $entry->source_id;
            $claim = $entry->source_type === $types['claim'] ? $claims->get($id) : null;
            $payment = $entry->source_type === $types['payment'] ? $payments->get($id) : null;
            $refund = $entry->source_type === $types['refund'] ? $refunds->get($id) : null;
            $advance = $entry->source_type === $types['advance'] ? $advances->get($id) : null;
            $payees[$entry->id] = match (true) {
                $claim !== null => ['iban' => $claim->iban ?? $claim->person->payout_iban, 'tokens' => ['A'.$id], 'numbers' => [],
                    'names' => array_values(array_filter([$claim->person->fullName(), (string) $claim->account_holder]))],
                $payment !== null => ['iban' => $payment->iban ?? $payment->invoice->supplier->iban, 'tokens' => ['S'.$id], 'numbers' => [$payment->invoice->number],
                    'names' => [$payment->invoice->supplier->name]],
                $refund !== null => ['iban' => $refund->iban, 'tokens' => [], 'numbers' => [], 'names' => array_filter([(string) $refund->payer_name])],
                $advance !== null => ['iban' => $advance->person->payout_iban, 'tokens' => [], 'numbers' => [], 'names' => [$advance->person->fullName()]],
                default => ['iban' => null, 'tokens' => [], 'numbers' => [], 'names' => []],
            };
        }

        return $payees;
    }

    /**
     * Of several bookings with the amount of a line: the one whose payee the line names, else the nearest in time.
     *
     * @param  Collection<int, covariant array{entry: JournalEntry, cents: int, iban: string|null, tokens: list<string>, batch: int|null, numbers: list<string>, names: list<string>}>  $candidates
     */
    private function best(Collection $candidates, OutgoingPayment $line): int
    {
        $name = Str::lower(Str::ascii($line->name.' '.$line->reference));
        $named = $candidates->filter(fn (array $c) => collect($c['names'])->contains(function (string $payee) use ($name) {
            $payee = Str::lower(Str::ascii(trim($payee)));
            $last = (string) Str::afterLast($payee, ' ');

            return $payee !== '' && (Str::contains($name, $payee) || (mb_strlen($last) >= 3 && Str::contains($name, $last)));
        }));
        /** @var array{entry: JournalEntry} $first */
        $first = ($named->isNotEmpty() ? $named : $candidates)->first(); // the candidates come nearest first

        return $first['entry']->id;
    }

    /** Inside a transaction: the line read again and locked, so that two people cannot match or book it at once. */
    private function lock(OutgoingPayment $line): void
    {
        $fresh = OutgoingPayment::query()->whereKey($line->id)->lockForUpdate()->firstOrFail();
        $line->setRawAttributes($fresh->getAttributes(), true);
    }
}
