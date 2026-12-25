<?php

namespace App\Support\Finance;

use App\Models\Account;
use App\Models\BankImport;
use App\Models\CostCenter;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Period;
use App\Models\Person;
use App\Support\Accounting\Accounting;
use App\Support\Accounting\AccountingException;
use App\Support\Accounting\BankReconciliation;
use App\Support\Accounting\DocumentBookings;
use App\Support\Accounting\Periods;
use App\Support\Api\Presenter;
use App\Support\Audit\Audit;
use App\Support\Documents\SwissQr;
use App\Support\Input\TrimInput;
use App\Support\LocalTime;
use App\Support\Mail\Notifier;
use App\Support\Settings;
use App\Support\Webhooks\Webhooks;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use OpenSpout\Reader\CSV\Options as CsvOptions;
use OpenSpout\Reader\CSV\Reader as CsvReader;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;
use RuntimeException;

/**
 * Payments: manual booking, bank import from CSV/XLSX with saved column mapping, matching by reference.
 * A fully paid invoice triggers the payment confirmation (with the paid invoice attached, configurable). A payment that
 * is not assigned yet is an unclear payment: booked from the bank to "Unclear payments" until it is assigned,
 * becomes a credit, is booked on another account (a donation, a grant, a transfer between own accounts) or is ignored.
 */
class Payments
{
    /** The columns that say whether a line of a statement was taken in before. */
    private const array RECOGNISED_BY = ['date', 'amount', 'reference', 'name', 'iban', 'date_format'];

    /** @var Collection<int, Invoice>|null the open invoices while a statement is imported, read once (not again per row) */
    private ?Collection $open = null;

    /** While a statement is imported with $quiet: a fully paid invoice sends no payment confirmation. */
    private bool $quiet = false;

    public function __construct(private readonly DocumentBookings $bookings) {}

    /**
     * Records a payment of an invoice. $quiet: a fully paid invoice sends no payment confirmation (a payment of the past, e.g. taken
     * over from another system); everything else happens as usual.
     */
    public function record(Invoice $invoice, int $amountCents, Carbon $paidOn, string $method = 'bank', ?string $note = null, string $match = 'manual', bool $quiet = false): Payment
    {
        // One step: a payment that cannot be assigned (the invoice is no longer open) is not left behind as unclear.
        return DB::transaction(function () use ($invoice, $amountCents, $paidOn, $method, $note, $match, $quiet) {
            $payment = Payment::query()->create([
                'amount_cents' => $amountCents, 'paid_on' => $paidOn->toDateString(), 'method' => $method, 'note' => $note, 'match' => 'unmatched', 'created_by_id' => auth()->id(),
            ]);
            $this->assign($payment, $invoice, $match, $quiet);

            return $payment->refresh();
        });
    }

    /**
     * Assigns a payment to an invoice. More than the open amount is split off as a credit of the payer with a refund
     * proposal. The payment is locked and read again first (then the invoice): of two people assigning it at the
     * same moment, the second one is refused instead of moving it – the first invoice would count it as paid.
     */
    public function assign(Payment $payment, Invoice $invoice, string $match = 'manual', bool $quiet = false, ?string $refundReason = null): void
    {
        DB::transaction(function () use ($payment, $invoice, $match, $quiet, $refundReason) {
            $this->lockUnassigned($payment);
            $invoice = Invoice::query()->whereKey($invoice->id)->lockForUpdate()->firstOrFail();
            if ($invoice->type !== 'invoice' || ! in_array($invoice->status, ['issued', 'partially_paid'], true)) {
                throw new RuntimeException(__('finance.not_open'));
            }
            $over = $payment->amount_cents - $invoice->openCents();
            if ($over > 0) {
                $credit = $this->part($payment, $over);
                $credit->forceFill(['match' => 'credit', 'payer_id' => $invoice->payer_id, 'organisation_id' => $invoice->organisation_id])->save();
                app(Credits::class)->proposeRefund($credit, $refundReason ?? __('finance.overpaid', ['number' => $invoice->number]), $invoice->payer_id);
            }
            $payment->forceFill(['invoice_id' => $invoice->id, 'payer_id' => $invoice->payer_id, 'organisation_id' => $invoice->organisation_id, 'match' => $match, 'suggested_invoice_id' => null]
                + self::NOT_ELSEWHERE)->save();
            $this->apply($invoice, $quiet);
            $this->bookings->paymentChanged($payment); // with the part that became a credit
        });
    }

    /**
     * One transfer for several invoices: invoice id => cents. What is left stays unassigned.
     *
     * @param  array<int, int>  $amounts
     */
    public function split(Payment $payment, array $amounts, string $match = 'manual', bool $quiet = false): void
    {
        $amounts = array_filter($amounts, fn (int $cents) => $cents > 0);
        if ($payment->invoice_id !== null || $amounts === [] || array_sum($amounts) > $payment->amount_cents) {
            throw new RuntimeException(__('finance.split_invalid'));
        }
        DB::transaction(function () use ($payment, $amounts, $match, $quiet) {
            $this->lockUnassigned($payment);
            if (array_sum($amounts) > $payment->amount_cents) {
                throw new RuntimeException(__('finance.split_invalid'));
            }
            foreach ($amounts as $invoiceId => $cents) {
                $invoice = Invoice::query()->findOrFail($invoiceId);
                $part = $cents === $payment->amount_cents ? $payment : $this->part($payment, $cents);
                $this->assign($part, $invoice, $match, $quiet);
            }
        });
    }

    /** What a payment booked on another account forgets when it is assigned after all. */
    public const NOT_ELSEWHERE = ['booked_account_id' => null, 'booked_cost_center_id' => null, 'booked_on' => null, 'booked_text' => null];

    /**
     * System accounts a payment is never booked on instead of an invoice: those Kasmin keeps by itself per person or
     * supplier, for the closing and for deposits (they need their document or event), and the fixed assets (they need an
     * entry of the asset register).
     */
    public const NOT_ELSEWHERE_ACCOUNTS = ['receivables', 'credits', 'open_expenses', 'suspense', 'funds', 'discounts', 'allocations',
        'supplier_payables', 'prepaid_expenses', 'deferred_income', 'fixed_assets'];

    /**
     * Accounts a payment can be booked on instead of an invoice: income (e.g. donations), expenses (e.g. a refund of a
     * supplier), another own bank or cash account, liabilities and other assets – not the accounts Kasmin keeps by itself
     * (NOT_ELSEWHERE_ACCOUNTS), and not the money account the payment came in on.
     *
     * @return Collection<int, Account>
     */
    public static function elsewhereAccounts(?Payment $payment = null): Collection
    {
        $own = $payment !== null ? app(DocumentBookings::class)->moneyAccountOf($payment)->id : null;

        return Account::query()->where('active', true)
            ->where(fn ($q) => $q->whereNull('system_key')->orWhereNotIn('system_key', self::NOT_ELSEWHERE_ACCOUNTS))
            ->when($own !== null, fn ($q) => $q->whereKeyNot($own))->orderBy('sort')->orderBy('name')->get();
    }

    /**
     * Books a payment that is no invoice payment on another account, e.g. a donation, a grant or a transfer from an
     * own savings account: from "Unclear payments" to that account (for income and expenses on a cost centre) on the day
     * given – by default the day of the payment, or today when its period is closed. The day needs an open period once
     * the accounting has started. Assigning it to an invoice later books it back.
     */
    public function bookElsewhere(Payment $payment, Account $account, mixed $costCenterId = null, ?string $text = null, \DateTimeInterface|string|null $on = null): Payment
    {
        DB::transaction(function () use ($payment, $account, $costCenterId, $text, $on) {
            $fresh = Payment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();
            if ($fresh->invoice_id !== null || ! in_array($fresh->match, [...Payment::UNCLEAR, 'other'], true)) {
                throw new RuntimeException(__('finance.not_unclear'));
            }
            if (self::elsewhereAccounts($fresh)->doesntContain('id', $account->id)) {
                throw new RuntimeException(__('finance.elsewhere_account'));
            }
            $day = $on !== null && $on !== '' ? Carbon::parse($on)->startOfDay() : (Period::of($fresh->paid_on)?->isClosed() === false ? $fresh->paid_on->copy() : LocalTime::today());
            if ($day->lt($fresh->paid_on)) {
                throw new RuntimeException(__('finance.elsewhere_before_paid', ['date' => $fresh->paid_on->isoFormat('L')]));
            }
            if (Period::query()->exists()) {
                app(Periods::class)->open($day); // refused at once, with the period in the way
            }
            // The cost centre chosen, else the standard one, is kept with the payment and booked.
            $chosen = $costCenterId !== null && $costCenterId !== '' && CostCenter::query()->whereKey((int) $costCenterId)->exists() ? (int) $costCenterId : null;
            $center = $account->isResult() ? ($chosen ?? CostCenter::default()->id) : null;
            $fresh->forceFill(['match' => 'other', 'suggested_invoice_id' => null, 'booked_account_id' => $account->id, 'booked_cost_center_id' => $center,
                'booked_on' => $day->toDateString(), 'booked_text' => $text !== null && trim($text) !== '' ? mb_substr(trim($text), 0, 250) : null])->save();
            Audit::record('payment.booked_elsewhere', $fresh, null, ['account' => $account->id, 'cost_center' => $center, 'on' => $day->toDateString()]);
            $this->bookings->paymentChanged($fresh);
            $payment->setRawAttributes($fresh->getAttributes(), true);
        });

        return $payment;
    }

    /**
     * "Ignore": a row that is no payment of this account (e.g. imported from the wrong statement) is removed. If it was
     * booked already, the booking is booked back first, so the bank matches the statement again; that needs an open
     * period (the day of the payment, else today). Money that did come in is booked elsewhere instead.
     */
    public function ignore(Payment $payment): void
    {
        DB::transaction(function () use ($payment) {
            $fresh = Payment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();
            if ($fresh->invoice_id !== null || $fresh->parent_id !== null || ! in_array($fresh->match, Payment::UNCLEAR, true)
                || Payment::query()->where('parent_id', $fresh->id)->exists()) {
                throw new RuntimeException(__('finance.not_unclear'));
            }
            $this->bookings->removePayment($fresh);
            Audit::record('payment.ignored', $fresh, null, ['amount_cents' => $fresh->amount_cents, 'paid_on' => $fresh->paid_on->toDateString()]);
            $fresh->delete();
        });
    }

    /** Takes a part out of a payment as an own payment; the sum stays the same. */
    /** Inside a transaction: the payment read again and locked; refused when it was assigned in the meantime. */
    private function lockUnassigned(Payment $payment): void
    {
        $fresh = Payment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();
        $payment->setRawAttributes($fresh->getAttributes(), true);
        if ($payment->invoice_id !== null || $payment->match === Payment::RETURNED) {
            throw new RuntimeException(__($payment->invoice_id !== null ? 'finance.already_assigned' : 'finance.returned_payment'));
        }
    }

    private function part(Payment $payment, int $cents): Payment
    {
        $part = $payment->replicate(['hash']);
        $part->fill(['amount_cents' => $cents, 'parent_id' => $payment->parent_id ?? $payment->id, 'invoice_id' => null, 'suggested_invoice_id' => null, 'match' => 'unmatched'] + self::NOT_ELSEWHERE)->save();
        $payment->forceFill(['amount_cents' => $payment->amount_cents - $cents])->save();

        return $part;
    }

    /**
     * Recalculates the paid amount and status; triggers confirmation and follow-ups when fully paid. What was paid of an
     * invoice taken over in the system used before counts as paid.
     */
    public function apply(Invoice $invoice, bool $quiet = false): void
    {
        $wasPaid = $invoice->status === 'paid';
        $paid = $invoice->opening_paid_cents + (int) $invoice->payments()->sum('amount_cents');
        $status = $paid >= $invoice->total_cents ? 'paid' : ($paid > 0 ? 'partially_paid' : 'issued');
        $invoice->forceFill(['paid_cents' => $paid, 'status' => $status])->save();
        app(Webhooks::class)->emit('payment.received', Presenter::invoice($invoice));
        if ($status === 'paid' && ! $wasPaid) {
            app(Webhooks::class)->emit('invoice.paid', Presenter::invoice($invoice));
            $this->followUps($invoice);
            if (! $quiet) {
                $this->confirm($invoice);
            }
        }
    }

    /** After the payment, as configured in the payment plan: place confirmed, groups changed. */
    private function followUps(Invoice $invoice): void
    {
        $installment = $invoice->installment;
        if ($installment === null) {
            return;
        }
        foreach ($invoice->lines()->with('participation.person')->get() as $line) {
            $participation = $line->participation;
            $person = $participation?->person;
            if ($participation === null || $person === null || ! in_array($participation->status, Billing::BILLED, true)) {
                continue;
            }
            if ($installment->confirms_place && in_array($participation->status, ['registered', 'offered'], true)) {
                $participation->fill(['status' => 'confirmed', 'offer_expires_at' => null])->save();
                Audit::record('participation.confirmed_by_payment', $participation, null, ['invoice' => $invoice->id], 'system');
            }
        }
    }

    /**
     * Imports a CSV or XLSX bank export. $mapping: column numbers (0-based) for date, amount, reference, name, iban;
     * optional "skip_rows" (header lines), "delimiter", "date_format". $account: the IBAN or name of the bank account.
     * Incoming lines become payments; outgoing lines (negative amounts) go to the bank reconciliation, which matches
     * them with the payouts already booked (0.33) – not while the accounting is switched off: there is nothing to match
     * them with, and importing the file again after switching it on takes them in. Returns the counts of both. The same
     * row imported again is skipped; identical rows within one file are all imported (e.g. two fees of the same amount
     * on one day).
     *
     * $seconds: a web hoster stops a request after 30 s, a statement of 2,000 lines takes longer. With
     * a limit, the import stops after the row at which it is reached and "remaining" counts the rows not looked at; the
     * same file imported again goes on where it stopped (the rows done are recognised as already imported).
     *
     * @param  array<string, mixed>  $mapping
     * @return array{imported: int, matched: int, suggested: int, duplicates: int, outgoing: int, outgoing_matched: int, remaining: int, ambiguous: int}
     *
     * $quiet: an invoice the statement pays in full sends no payment confirmation (payments of the past).
     *
     * @throws AccountingException when the same file was taken in with other columns
     */
    public function import(string $path, string $fileName, array $mapping, ?string $account = null, ?float $seconds = null, bool $quiet = false): array
    {
        $file = (string) hash_file('sha256', $path);
        self::sameColumns($file, $mapping, $account);
        $import = BankImport::query()->create(['account' => $account, 'file_name' => $fileName, 'file_hash' => $file, 'mapping' => $mapping, 'created_by_id' => auth()->id()]);
        $result = ['imported' => 0, 'matched' => 0, 'suggested' => 0, 'duplicates' => 0, 'outgoing' => 0, 'outgoing_matched' => 0, 'remaining' => 0, 'ambiguous' => 0];
        $skip = (int) ($mapping['skip_rows'] ?? 1);
        $reconciliation = app(BankReconciliation::class);
        $outgoing = Accounting::used();
        // A statement of another bank account than the standard one: the same row there is another payment (the hashes
        // of the standard bank stay as before, so its older imports are still recognised).
        $bank = BankReconciliation::accountOf($import);
        $own = $bank->system_key === 'bank' ? '' : '|'.$bank->id;
        $seen = []; // identical rows of this file, counted
        $this->open = $this->openInvoices();
        $this->quiet = $quiet;
        try {
            $this->importRows($import, $path, $fileName, $mapping, $skip, $reconciliation, $outgoing, $own, $seen, $result, $seconds !== null ? microtime(true) + $seconds : null);
        } finally {
            $this->open = null;
            $this->quiet = false;
        }
        $import->forceFill(['rows' => $result['imported'] + $result['outgoing']])->save();
        // The bell: an incomplete file stays there until it is imported completely; only the number is kept.
        $person = auth()->user();
        app(BankImportNotice::class)->record(BankImportNotice::ref($path, $account), $result['remaining'], $person instanceof Person ? $person : null);
        if ($result['outgoing'] > 0 && $result['remaining'] === 0) {
            $result['outgoing_matched'] += $reconciliation->matchOpen(exceptImport: $import->id); // older lines whose payout was recorded since
        }

        return $result;
    }

    /**
     * A line taken in before is recognised by what these columns say. The same file read with others would bring its payments a second
     * time, so it has to be read as before – while anything of it is there: a file read with the wrong columns is read properly once its payments
     * are deleted. The account is the same also when it was named only once.
     *
     * @param  array<string, mixed>  $mapping
     */
    private static function sameColumns(string $file, array $mapping, ?string $account): void
    {
        $bank = BankReconciliation::accountOf(new BankImport(['account' => $account]));
        $before = BankImport::query()->where('file_hash', $file)->where(fn ($q) => $q->whereHas('payments')->orWhereHas('outgoing'))->latest('id')->get()
            ->first(fn (BankImport $import): bool => BankReconciliation::accountOf($import)->is($bank));
        $columns = fn (mixed $layout): array => array_map(fn (string $key): ?string => is_array($layout) && is_scalar($layout[$key] ?? null) ? (string) $layout[$key] : null, array_combine(self::RECOGNISED_BY, self::RECOGNISED_BY));
        if ($before === null || $columns($before->mapping) === $columns($mapping)) {
            return;
        }
        $said = [];
        foreach ($columns($before->mapping) as $key => $value) {
            if ($value !== null) {
                $said[] = __('admin.finance.'.($key === 'date_format' ? $key : 'column_'.$key)).' '.($key === 'date_format' ? BankStatement::DATE_FORMATS[$value] ?? $value : (int) $value + 1);
            }
        }
        throw AccountingException::because('statement_other_columns', ['date' => $before->created_at?->isoFormat('L') ?? '', 'columns' => implode(', ', $said)]);
    }

    /**
     * The rows of the file, one by one; after $until (a microtime) the rest is only counted.
     *
     * @param  array<string, mixed>  $mapping
     * @param  array<string, int>  $seen
     * @param  array{imported: int, matched: int, suggested: int, duplicates: int, outgoing: int, outgoing_matched: int, remaining: int, ambiguous: int}  $result
     */
    private function importRows(BankImport $import, string $path, string $fileName, array $mapping, int $skip, BankReconciliation $reconciliation, bool $outgoing, string $own, array &$seen, array &$result, ?float $until = null): void
    {
        $stopped = false;
        foreach ($this->rows($path, $fileName, (string) ($mapping['delimiter'] ?? ';')) as $i => $row) {
            if ($i < $skip) {
                continue;
            }
            $text = (string) ($row[(int) $mapping['amount']] ?? '');
            $amount = $this->amount($text);
            if ($amount === null || $amount === 0) {
                // A number that is ambiguous (0.125) is counted and named, not guessed; a heading is no number.
                $result['ambiguous'] += $amount === null && AmountText::looksLikeNumber(str_replace(Currency::CODES, '', $text)) ? 1 : 0;

                continue;
            }
            if ($stopped || ($until !== null && microtime(true) > $until && $result['imported'] + $result['outgoing'] > 0)) {
                $stopped = true;
                $result['remaining']++; // looked at when the same file is imported again

                continue;
            }
            $date = $this->date($row[(int) $mapping['date']] ?? null, (string) ($mapping['date_format'] ?? 'd.m.Y'));
            $rawReference = (string) ($row[(int) ($mapping['reference'] ?? -1)] ?? '');
            $rawName = (string) ($row[(int) ($mapping['name'] ?? -1)] ?? '');
            // Purpose and name without spaces, line breaks and invisible characters at their ends …
            $reference = TrimInput::text($rawReference);
            $name = TrimInput::text($rawName);
            $iban = Str::upper(str_replace(' ', '', (string) ($row[(int) ($mapping['iban'] ?? -1)] ?? '')));
            // … but the key that recognises a row imported before stays as it was (trim()): a file that was imported before the cells were
            // trimmed must not bring its payments a second time.
            $key = implode('|', [$date?->toDateString(), $amount, trim($rawReference), trim($rawName), $iban]);
            $occurrence = $seen[$key] = ($seen[$key] ?? 0) + 1;
            if ($amount < 0 && ! $outgoing) {
                continue; // only invoicing: no bank reconciliation
            }
            if ($amount < 0) {
                // with the texts as they were before the cells were trimmed: they make the key of the line; record() trims what it stores
                $line = $reconciliation->record($import, $date ?? LocalTime::today(), -$amount, trim($rawReference), trim($rawName), $iban, $occurrence);
                $line === null ? $result['duplicates']++ : $result['outgoing']++;
                $result['outgoing_matched'] += $line?->status === 'matched' ? 1 : 0;

                continue;
            }
            $hash = hash('sha256', $key.$own);
            $hash = $occurrence > 1 ? hash('sha256', $hash.'#'.$occurrence) : $hash; // the second identical row of the file is a payment of its own
            if (Payment::query()->where('hash', $hash)->exists()) {
                $result['duplicates']++;

                continue;
            }
            try {
                $payment = Payment::query()->create([
                    'amount_cents' => $amount, 'paid_on' => ($date ?? LocalTime::today())->toDateString(), 'method' => 'bank', 'reference' => Str::limit($reference, 250),
                    'payer_name' => Str::limit($name, 250), 'iban' => $iban ?: null, 'bank_import_id' => $import->id, 'hash' => $hash, 'match' => 'unmatched',
                ]);
            } catch (UniqueConstraintViolationException) { // somebody else takes in the same file at this moment
                $result['duplicates']++;

                continue;
            }
            $result['imported']++;
            $several = $this->several($payment);
            if ($several !== null) {
                $this->split($payment, $several, 'auto', $this->quiet);
                $this->paid(array_keys($several));
                $result['matched']++;

                continue;
            }
            [$invoice, $certain] = $this->match($payment);
            if ($invoice !== null && $certain) {
                $this->assign($payment, $invoice, 'auto', $this->quiet);
                $this->paid([$invoice->id]);
                $result['matched']++;

                continue;
            }
            if ($invoice !== null) {
                $payment->forceFill(['match' => 'suggested', 'suggested_invoice_id' => $invoice->id])->save();
                $result['suggested']++;
            }
            // In the bank now, but whose it is, is open: from the bank to "Unclear payments" on the day it was paid.
            $this->bookings->paymentChanged($payment);
        }
    }

    /** @return Collection<int, Invoice> the invoices a payment can pay, as they are now */
    private function openInvoices(): Collection
    {
        return Invoice::query()->where('type', 'invoice')->whereIn('status', ['issued', 'partially_paid'])->get();
    }

    /**
     * Invoices a row of the statement paid (part of): read again for the next rows, gone once they are paid.
     *
     * @param  list<int>  $ids
     */
    private function paid(array $ids): void
    {
        if ($this->open === null) {
            return;
        }
        $fresh = Invoice::query()->whereKey($ids)->where('type', 'invoice')->whereIn('status', ['issued', 'partially_paid'])->get()->keyBy('id');
        $this->open = $this->open->map(fn (Invoice $i) => in_array($i->id, $ids, true) ? $fresh->get($i->id) : $i)->filter()->values();
    }

    /**
     * Several references in one transfer, and the amount is exactly their sum: invoice id => cents, otherwise null.
     *
     * @return array<int, int>|null
     */
    private function several(Payment $payment): ?array
    {
        $open = ($this->open ?? $this->openInvoices())->filter(fn (Invoice $i) => $this->mentions($payment, $i));
        $amounts = $open->mapWithKeys(fn (Invoice $i) => [$i->id => $i->openCents()])->all();

        return count($amounts) > 1 && array_sum($amounts) === $payment->amount_cents ? $amounts : null;
    }

    /** @var array{0: string, 1: string, 2: string}|null the reference of the last payment looked at, as text and compact */
    private ?array $haystacks = null;

    private function mentions(Payment $payment, Invoice $invoice): bool
    {
        return $this->mention($payment, $invoice) > 0;
    }

    /**
     * How clearly the reference of a payment names the invoice: 0 not at all; the length of its number; above 1000 by its
     * RF or QR reference (made by Kasmin, with a check digit). The number of an invoice taken over from the system used
     * before counts only when it has a letter or at least 5 characters – such numbers are often plain numbers like 15 or
     * 2027, which stand in a reference as a day, a year or another invoice ("Membership fee 2027 R45").
     */
    private function mention(Payment $payment, Invoice $invoice): int
    {
        $reference = (string) $payment->reference;
        if ($this->haystacks === null || $this->haystacks[0] !== $reference) {
            $text = Str::upper((string) preg_replace('/\s+/', ' ', $reference));
            $this->haystacks = [$reference, $text, str_replace(' ', '', $text)];
        }
        [, $text, $compact] = $this->haystacks;
        $number = Str::upper(str_replace(' ', '', (string) $invoice->number));
        $numberCounts = ! $invoice->opening || preg_match('/[A-Z]/', $number) === 1 || strlen($number) >= 5;
        $best = 0;
        // A Swiss QR-bill to a QR-IBAN carries the 27-digit QR reference made from the invoice instead of the RF one.
        // Always looked for, also after the IBAN changed – invoices sent with the old QR-IBAN are still paid
        // with their QR reference (27 digits with a check digit, as a whole word: a wrong match is practically impossible).
        foreach ([[$invoice->reference, true], [$numberCounts ? $invoice->number : null, false], [SwissQr::qrReference($invoice), true]] as [$value, $isReference]) {
            $value = Str::upper(str_replace(' ', '', (string) $value));
            // A number that is not in the reference at all (the usual case) needs no pattern; spaces are left out of both.
            if ($value === '' || ! str_contains($compact, $value)) {
                continue;
            }
            $pattern = '/(^|[^A-Z0-9])'.preg_quote($value, '/').'($|[^A-Z0-9])/';
            if (preg_match($pattern, $text) === 1 || preg_match($pattern, $compact) === 1) {
                $best = max($best, ($isReference ? 1000 : 0) + strlen($value));
            }
        }

        return $best;
    }

    /**
     * Finds the invoice of a payment: certain when the reference contains the RF reference or invoice number and
     * the amount fits the open amount; a suggestion when only one of both fits. When the reference names several open
     * invoices, the clearest one counts (the RF reference, else the longest number); if two are named equally clearly, it
     * is only a suggestion.
     *
     * @return array{0: ?Invoice, 1: bool}
     */
    public function match(Payment $payment): array
    {
        $open = $this->open ?? $this->openInvoices();
        $named = [];
        foreach ($open as $invoice) {
            $score = $this->mention($payment, $invoice);
            if ($score > 0) {
                $named[] = [$invoice, $score];
            }
        }
        if ($named !== []) {
            usort($named, fn (array $a, array $b) => $b[1] <=> $a[1]);
            [$invoice, $score] = $named[0];
            $clear = count($named) === 1 || $named[1][1] < $score;

            return [$invoice, $clear && $payment->amount_cents <= $invoice->openCents()];
        }
        $byAmount = $open->filter(fn (Invoice $i) => $i->openCents() === $payment->amount_cents
            && $payment->payer_name && $i->payer_name && Str::contains(Str::lower($payment->payer_name), Str::lower((string) Str::afterLast($i->payer_name, ' '))));

        return [$byAmount->count() === 1 ? $byAmount->first() : null, false];
    }

    private function confirm(Invoice $invoice): void
    {
        InvoiceMail::queue($invoice, 'payment_confirmation', Settings::bool('invoice_attach_paid') ? [['invoice_id' => $invoice->id, 'paid' => true]] : null);
        app(Notifier::class)->event('payments', trans('finance.notify_paid', ['number' => $invoice->number, 'amount' => Invoice::money($invoice->total_cents, $invoice->currency)]), url('/admin/invoices/'.$invoice->id));
    }

    /** @return iterable<int, list<mixed>> */
    private function rows(string $path, string $fileName, string $delimiter): iterable
    {
        if (Str::endsWith(Str::lower($fileName), '.xlsx')) {
            $reader = new XlsxReader;
        } else {
            $options = new CsvOptions;
            $options->FIELD_DELIMITER = $delimiter;
            $reader = new CsvReader($options);
        }
        $reader->open($path);
        $i = 0;
        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                yield $i++ => array_map(fn ($c) => $c instanceof \DateTimeInterface ? $c->format('d.m.Y') : $c, $row->toArray());
            }
            break;
        }
        $reader->close();
    }

    /** The amount of a line of the bank file; ambiguous amounts like 0.125 are not guessed. */
    private function amount(string $value): ?int
    {
        return AmountText::cents(str_replace(Currency::CODES, '', $value));
    }

    private function date(mixed $value, string $format): ?Carbon
    {
        if ($value === null || $value === '') {
            return null;
        }
        try {
            return Carbon::createFromFormat($format, trim((string) $value)) ?: null;
        } catch (\Throwable) {
            try {
                return Carbon::parse((string) $value);
            } catch (\Throwable) {
                return null;
            }
        }
    }
}
