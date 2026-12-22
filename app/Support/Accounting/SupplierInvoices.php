<?php

namespace App\Support\Accounting;

use App\Models\Account;
use App\Models\Event;
use App\Models\FixedAsset;
use App\Models\JournalEntry;
use App\Models\Organisation;
use App\Models\Period;
use App\Models\Person;
use App\Models\SupplierInvoice;
use App\Models\SupplierPayment;
use App\Support\Audit\Audit;
use App\Support\Files\StoredFiles;
use App\Support\Finance\Iban;
use App\Support\LocalTime;
use App\Support\Settings;
use App\Support\System\DatabaseErrors;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Supplier invoices (Eingangsrechnungen, 0.33):
 * - entered with the number of the supplier, invoice date, due date, amount, account, cost centre, the event it is for
 *   (optional, 0.33), text and receipt; booked on the invoice date: expense (cost centre, event) to the payables of the
 *   supplier;
 * - paid in one or more payments from a bank or cash account – several at once with a SEPA file, or recorded after a
 *   transfer elsewhere (online banking, direct debit): payables to the money account on the day of the payment. As for
 *   expense claims, a payment counts as made when it is recorded; the bank import later confirms it;
 * - what is still open can be cancelled (a credit note or a cash discount of the supplier): payables back to the
 *   expense. That is final;
 * - a payment that did not happen is reversed (a counter-booking), while it is not confirmed by the bank statement.
 * Everything that books or pays locks its rows and checks the state again inside the transaction. Invoices dated before
 * the first period are not booked (they belong into the opening booking); their payments are.
 */
class SupplierInvoices
{
    public const RECEIPTS = 'supplier-invoices';

    public const RECEIPT_TYPES = ExpenseClaims::RECEIPT_TYPES;

    public const RECEIPT_MAX_KB = 10240;

    /** @var list<string> documents the last backfill could not book, with the reason */
    public array $failures = [];

    public function __construct(private readonly Journal $journal) {}

    /**
     * The accounts an invoice can be booked on: active expense accounts without a system key, and the asset accounts of
     * fixed assets – an invoice on one of them buys a fixed asset.
     *
     * @return Collection<int, Account>
     */
    public static function accounts(): Collection
    {
        return ExpenseClaims::expenseAccounts()->concat(Accounting::balanceSheet() ? FixedAssets::assetAccounts() : [])->values();
    }

    /**
     * Enters an invoice of a supplier and books it on its date (from the first period on).
     *
     * @param  array{number?: string|null, issued_on: \DateTimeInterface|string, due_on?: \DateTimeInterface|string|null, amount_cents?: int|null, account_id?: int|string|null, cost_center_id?: int|string|null, event_id?: int|string|null, text?: string|null, receipt?: UploadedFile|string|null, asset?: array{name?: string|null, useful_life_years?: int|string|null, depreciation_account_id?: int|string|null}|null}  $data  event_id: the event it is for; its expense books on the cost centre of the event  receipt: an upload, or the path of a file already stored in the folder of the supplier invoices; asset: for an invoice on an asset account, the fixed asset it buys
     */
    public function enter(Organisation $supplier, array $data, ?Person $by = null): SupplierInvoice
    {
        if (! Accounting::started()) {
            throw AccountingException::because('no_accounting');
        }
        $number = mb_substr(trim((string) ($data['number'] ?? '')), 0, 60);
        if ($number === '') {
            throw AccountingException::because('supplier_number');
        }
        $issued = Carbon::parse($data['issued_on'])->startOfDay();
        if ($issued->isAfter(LocalTime::today())) {
            throw AccountingException::because('supplier_date');
        }
        $due = filled($data['due_on'] ?? null) ? Carbon::parse($data['due_on'])->startOfDay() : $issued->copy();
        if ($due->lt($issued)) {
            throw AccountingException::because('supplier_due');
        }
        $cents = (int) ($data['amount_cents'] ?? 0);
        if ($cents <= 0) {
            throw AccountingException::because('expense_amount');
        }
        $text = mb_substr(trim((string) ($data['text'] ?? '')), 0, 250);
        if ($text === '') {
            throw AccountingException::because('supplier_text');
        }
        $account = $this->account($data['account_id'] ?? null);
        $event = filled($data['event_id'] ?? null) ? (Event::query()->find((int) $data['event_id']) ?? throw AccountingException::because('event')) : null;
        $center = app(ExpenseClaims::class)->costCenterFor($event, $data['cost_center_id'] ?? null);
        $path = $this->storeReceipt($data['receipt'] ?? null);

        try {
            return DB::transaction(function () use ($supplier, $number, $issued, $due, $cents, $account, $center, $event, $text, $path, $by, $data) {
                // The supplier is locked: the same invoice entered twice at the same moment is refused the second time.
                $locked = Organisation::query()->whereKey($supplier->id)->lockForUpdate()->firstOrFail();
                if (! $locked->active) {
                    throw AccountingException::because('supplier_inactive');
                }
                // One invoice per number and supplier, without case (as MariaDB/MySQL compare); a cancelled one can be entered again.
                if (SupplierInvoice::query()->where('supplier_id', $locked->id)->whereRaw('LOWER(number) = ?', [mb_strtolower($number)])->where('status', '!=', 'cancelled')->exists()) {
                    throw AccountingException::because('supplier_twice', ['number' => $number, 'supplier' => $locked->name]);
                }
                if (! $locked->is_supplier) {
                    $locked->forceFill(['is_supplier' => true])->save(); // an organisation of the address book that sends an invoice is a supplier
                }
                $invoice = SupplierInvoice::query()->create([
                    'supplier_id' => $locked->id, 'number' => $number, 'issued_on' => $issued->toDateString(), 'due_on' => $due->toDateString(),
                    'amount_cents' => $cents, 'account_id' => $account->id, 'cost_center_id' => $center, 'event_id' => $event?->id, 'text' => $text, 'receipt_path' => $path,
                    'status' => 'open', 'created_by_id' => $by?->id,
                ]);
                if ($account->type === 'asset') {
                    app(FixedAssets::class)->fromInvoice($invoice, (array) ($data['asset'] ?? []), $by); // the register entry of what it buys
                }
                $this->bookInvoice($invoice, $by);

                return $invoice;
            });
        } catch (Throwable $e) {
            if ($path !== null && ! is_string($data['receipt'] ?? null)) {
                Storage::disk('local')->delete($path); // an upload of an invoice that was not saved is not kept
            }
            throw $e;
        }
    }

    /**
     * Changes what books nothing: the due date and the receipt file. The receipt of a booked invoice is part of its booking:
     * a missing one can be added (the booking gets it too), one that is there is not replaced – the booking would show
     * another file than the invoice.
     *
     * @param  array{due_on?: \DateTimeInterface|string|null, receipt?: UploadedFile|string|null}  $data
     */
    public function update(SupplierInvoice $invoice, array $data): SupplierInvoice
    {
        $values = [];
        if (array_key_exists('due_on', $data)) {
            $due = filled($data['due_on']) ? Carbon::parse($data['due_on'])->startOfDay() : $invoice->issued_on->copy();
            if ($due->lt($invoice->issued_on)) {
                throw AccountingException::because('supplier_due');
            }
            $values['due_on'] = $due->toDateString();
        }
        DB::transaction(function () use ($invoice, $data, $values) {
            $this->lock($invoice);
            $booking = $this->booking($invoice);
            $receipt = $data['receipt'] ?? null;
            if ($receipt !== null && $receipt !== '' && ! $this->receiptReplaceable($invoice)) {
                throw AccountingException::because('supplier_receipt_booked');
            }
            if (($path = $this->storeReceipt($receipt)) !== null) {
                $values['receipt_path'] = $path;
                if ($booking !== null) {
                    JournalEntry::query()->whereKey($booking->id)->update(['receipt_path' => $path, 'updated_at' => now()]);
                }
            }
            if ($values !== []) {
                $invoice->forceFill($values)->save();
            }
        });

        return $invoice;
    }

    /**
     * Why "Change several" gives an invoice no new due date (null: it gets it): only open invoices, and never a day before the
     * invoice date.
     */
    public static function whyNoNewDueDate(SupplierInvoice $invoice, \DateTimeInterface|string|null $due): ?string
    {
        return match (true) {
            ! in_array($invoice->status, SupplierInvoice::OPEN, true) => (string) __('accounting.suppliers.not_open'),
            filled($due) && Carbon::parse($due)->startOfDay()->lt($invoice->issued_on) => (string) __('accounting.errors.supplier_due'),
            default => null,
        };
    }

    /**
     * "Change several" (admin interface, REST and MCP): the due date of many open invoices at once, each through update() in a
     * transaction of its own; the others stay as they are and are named.
     *
     * @param  list<int>  $ids
     * @return array{changed: int, refused: array<string, list<int>>} with $dryRun: what would change
     *
     * @throws AccountingException for too many invoices
     */
    public function changeDueDates(array $ids, \DateTimeInterface|string $due, bool $dryRun = false): array
    {
        if (count(array_unique($ids)) > RowChanges::MAX) {
            throw new AccountingException((string) __('admin.bulk_edit.too_many', ['max' => RowChanges::MAX]));
        }
        $invoices = SupplierInvoice::query()->whereKey(array_values(array_unique($ids)))->orderBy('id')->get();

        return RowChanges::run($invoices, fn (SupplierInvoice $invoice) => self::whyNoNewDueDate($invoice, $due),
            $dryRun ? null : fn (SupplierInvoice $invoice) => $this->update($invoice, ['due_on' => $due]));
    }

    /** Whether a receipt file can be given now: always before the invoice is booked, afterwards only while it has none. */
    public function receiptReplaceable(SupplierInvoice $invoice): bool
    {
        return $invoice->receipt_path === null || $this->booking($invoice) === null;
    }

    /** The booking of the invoice itself (not of its payments), if it is booked. */
    private function booking(SupplierInvoice $invoice): ?JournalEntry
    {
        return JournalEntry::query()->where('kind', 'supplier_invoice')->where('source_type', $invoice->getMorphClass())->where('source_id', $invoice->id)
            ->whereNull('reverses_id')->whereDoesntHave('reversal')->first();
    }

    /**
     * Pays open invoices from a bank or cash account on a day: payables of the supplier to the money account, one
     * payment and one booking per invoice. Every invoice is paid with what is still open – or, for one invoice, with
     * the amount given (a part). From a bank account with $sepa the answer holds the SEPA file (one transfer per
     * invoice); every supplier then needs an IBAN, which is copied into the payment.
     *
     * @param  iterable<SupplierInvoice>  $invoices
     * @return array{payments: list<SupplierPayment>, sepa: string|null}
     */
    public function pay(iterable $invoices, Account $from, \DateTimeInterface|string $on, bool $sepa = true, ?Person $by = null, ?int $amount = null): array
    {
        $list = collect($invoices)->values();
        if ($list->isEmpty()) {
            throw AccountingException::because('supplier_none');
        }
        if ($from->money === null || ! $from->active) {
            throw AccountingException::because('money_account');
        }
        if ($amount !== null && ($list->count() !== 1 || $amount <= 0)) {
            throw AccountingException::because('supplier_amount', ['open' => Money::format((int) $list->sum(fn (SupplierInvoice $i) => $i->openCents()))]);
        }
        $date = Carbon::parse($on)->startOfDay();
        $sepa = $sepa && $from->money === 'bank';
        $method = $from->money === 'cash' ? 'cash' : ($sepa ? 'sepa' : 'transfer');
        if ($sepa) {
            $missing = $list->reject(fn (SupplierInvoice $i): bool => Iban::valid((string) $i->supplier->iban))->map(fn (SupplierInvoice $i) => $i->supplier->name)->unique();
            if ($missing->isNotEmpty()) {
                throw AccountingException::because('supplier_no_iban', ['names' => $missing->implode(', ')]);
            }
        }

        $result = DB::transaction(function () use ($list, $from, $date, $sepa, $by, $amount, $method) {
            // All invoices locked first, in the order of their ids, then checked and paid: two payments at once never wait
            // for each other in a circle, and the second one finds the invoices paid.
            foreach ($list->sortBy('id') as $invoice) {
                $this->lock($invoice);
            }
            $payments = [];
            $entries = [];
            foreach ($list as $invoice) {
                $open = $invoice->openCents();
                if ($open <= 0 || ! in_array($invoice->status, SupplierInvoice::OPEN, true)) {
                    throw AccountingException::because('supplier_not_open', ['number' => $invoice->number, 'status' => __('accounting.suppliers.status.'.$invoice->status)]);
                }
                $cents = $amount ?? $open;
                if ($cents > $open) {
                    throw AccountingException::because('supplier_amount', ['open' => Money::format($open)]);
                }
                if ($date->lt($invoice->issued_on)) {
                    throw AccountingException::because('supplier_paid_before', ['date' => $invoice->issued_on->isoFormat('L')]);
                }
                $payment = SupplierPayment::query()->create([
                    'supplier_invoice_id' => $invoice->id, 'amount_cents' => $cents, 'paid_on' => $date->toDateString(), 'account_id' => $from->id,
                    'method' => $method, 'iban' => $sepa ? Iban::normalise((string) $invoice->supplier->iban) : null, 'created_by_id' => $by?->id,
                ]);
                $invoice->paid_cents += $cents;
                $invoice->forceFill(['paid_cents' => $invoice->paid_cents, 'status' => $invoice->statusFromAmounts()])->save();
                if (($entry = $this->bookPayment($payment, $by)) !== null) {
                    $entries[] = $entry;
                }
                $payments[] = $payment;
            }

            return ['payments' => $payments, 'sepa' => $sepa ? $this->sepa(collect($payments), $from, $date, $entries, $by) : null];
        });
        Audit::record('supplier_invoices.paid', null, null, ['count' => count($result['payments']), 'total' => array_sum(array_map(fn (SupplierPayment $p) => $p->amount_cents, $result['payments'])), 'account' => $from->id, 'method' => $method]);

        return $result;
    }

    /**
     * A payment that did not happen (e.g. a SEPA file never uploaded, a transfer the bank refused): its booking is
     * reversed – on its own date while that period is open, else today – and the amount is open again.
     */
    public function reversePayment(SupplierPayment $payment, string $reason, ?Person $by = null): SupplierPayment
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw AccountingException::because('reason');
        }
        DB::transaction(function () use ($payment, $reason, $by) {
            $invoice = SupplierInvoice::query()->whereKey($payment->supplier_invoice_id)->lockForUpdate()->firstOrFail();
            $fresh = SupplierPayment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();
            $payment->setRawAttributes($fresh->getAttributes(), true);
            if ($payment->isReversed()) {
                throw AccountingException::because('supplier_reversed');
            }
            if ($invoice->cancelled_cents > 0) {
                throw AccountingException::because('supplier_final');
            }
            // The booking locked first, before anything else is read, and the statement read with a lock: a line matched with
            // it at the same moment is seen (or waits) – a plain read could come from the snapshot of before (MariaDB/MySQL).
            $entry = $this->bookedPayment($payment, true);
            if ($entry !== null && BankReconciliation::confirms($entry, true)) {
                throw AccountingException::because('supplier_confirmed');
            }
            $original = Period::of($payment->paid_on);
            $date = $original !== null && ! $original->isClosed() ? $payment->paid_on->copy() : LocalTime::today();
            if ($entry !== null) {
                $lines = Journal::mirror($entry);
                $reversal = $this->journal->post([
                    'date' => $date, 'text' => self::text('entry.reversal', ['supplier' => $invoice->supplier->name, 'number' => $invoice->number, 'reason' => $reason]),
                    'receipt' => mb_substr($invoice->number, 0, 120), 'kind' => 'supplier_payment', 'source' => $payment, 'once' => false, 'reversal' => true,
                    'created_by_id' => $this->userId($by),
                ], $lines);
                $reversal->forceFill(['reverses_id' => $entry->id])->save();
                BankReconciliation::released($entry); // as every reversed booking: it confirms no line of the statement
            }
            $payment->forceFill(['reversed_on' => $date->toDateString(), 'reversal_reason' => mb_substr($reason, 0, 1000)])->save();
            $invoice->paid_cents -= $payment->amount_cents;
            $invoice->forceFill(['paid_cents' => $invoice->paid_cents, 'status' => $invoice->statusFromAmounts()])->save();
        });
        Audit::record('supplier_payment.reversed', $payment, null, ['reason' => $reason]);

        return $payment;
    }

    /**
     * Cancels what is still open of an invoice – a credit note or a cash discount of the supplier: payables of the
     * supplier back to the account of the invoice, on the cost centre its expense is on now (a series of the
     * event that changed its cost centre since moved the expense; the series is locked first). Final: the invoice is
     * settled afterwards.
     */
    public function cancel(SupplierInvoice $invoice, \DateTimeInterface|string $on, string $reason, ?Person $by = null): SupplierInvoice
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw AccountingException::because('reason');
        }
        $date = Carbon::parse($on)->startOfDay();
        DB::transaction(function () use ($invoice, $date, $reason, $by) {
            $this->lock($invoice);
            $open = $invoice->openCents();
            if ($open <= 0) {
                throw AccountingException::because('supplier_nothing_open');
            }
            if ($date->lt($invoice->issued_on)) {
                throw AccountingException::because('supplier_cancel_date');
            }
            $this->lowerAsset($invoice, $open);
            $invoice->cancelled_cents = $open;
            $invoice->forceFill(['cancelled_cents' => $open, 'cancelled_on' => $date->toDateString(), 'cancel_reason' => mb_substr($reason, 0, 1000), 'status' => $invoice->statusFromAmounts()])->save();
            $this->bookCancellation($invoice, $by);
        });
        Audit::record('supplier_invoice.cancelled', $invoice, null, ['cents' => $invoice->cancelled_cents, 'reason' => $reason]);

        return $invoice;
    }

    /**
     * Books what is missing from $start on – after the first period was created or starts earlier. Safe to run again. Three
     * steps of the walk of the backfill (DocumentBookings::backfill()); without one, everything at once.
     *
     * @return int number of bookings made
     */
    public function backfill(Carbon $start, ?BackfillWalk $walk = null): int
    {
        $this->failures = [];
        $walk ??= new BackfillWalk;
        $made = 0;
        $count = function (?JournalEntry $entry) use (&$made): void {
            $made += $entry !== null && $entry->wasRecentlyCreated ? 1 : 0;
        };
        $walk->each(SupplierInvoice::query()->whereDate('issued_on', '>=', $start->toDateString())->with('supplier'), 'issued_on',
            fn (SupplierInvoice $i) => $count($this->safely(self::text('failed', ['number' => $i->number, 'supplier' => $i->supplier->name]), fn () => $this->bookInvoice($i, null), $walk)));
        // A payment reversed later nets to nothing: neither it nor its reversal is booked afterwards.
        $walk->each(SupplierPayment::query()->whereNull('reversed_on')->whereDate('paid_on', '>=', $start->toDateString())->with('invoice.supplier'), 'paid_on',
            fn (SupplierPayment $p) => $count($this->safely(self::text('failed_payment', ['date' => $p->paid_on->isoFormat('L'), 'supplier' => $p->invoice->supplier->name]), fn () => $this->bookPayment($p, null), $walk)));
        $walk->each(SupplierInvoice::query()->where('cancelled_cents', '>', 0)->whereDate('cancelled_on', '>=', $start->toDateString())->with('supplier'), 'cancelled_on',
            fn (SupplierInvoice $i) => $count($this->safely(self::text('failed', ['number' => $i->number, 'supplier' => $i->supplier->name]), fn () => $this->bookCancellation($i, null), $walk)));

        return $made;
    }

    /** The booking of a payment, if it has one that is not reversed. */
    public function bookedPayment(SupplierPayment $payment, bool $lock = false): ?JournalEntry
    {
        return JournalEntry::query()->with('lines')->where('kind', 'supplier_payment')->where('source_type', $payment->getMorphClass())->where('source_id', $payment->id)
            ->whereNull('reverses_id')->whereDoesntHave('reversal')->when($lock, fn ($query) => $query->lockForUpdate())->first();
    }

    /**
     * Texts of bookings and transfers are in the language of the installation, whoever triggers them.
     *
     * @param  array<string, string|int|null>  $values
     */
    public static function text(string $key, array $values = []): string
    {
        $locale = Settings::get('default_locale');

        return (string) trans('accounting.suppliers.'.$key, $values, in_array($locale, ['de', 'en'], true) ? $locale : app()->getLocale());
    }

    private function bookInvoice(SupplierInvoice $invoice, ?Person $by): ?JournalEntry
    {
        if (! $this->covers($invoice->issued_on)) {
            return null; // before the accounting: its open amount belongs into the opening booking
        }
        $supplier = $invoice->supplier;

        return $this->journal->post([
            'date' => $invoice->issued_on, 'text' => self::text('entry.invoice', ['number' => $invoice->number, 'supplier' => $supplier->name, 'text' => $invoice->text]),
            'receipt' => mb_substr($invoice->number, 0, 120), 'receipt_path' => $invoice->receipt_path, 'kind' => 'supplier_invoice', 'source' => $invoice,
            'created_by_id' => $this->userId($by),
        ], [
            ['account' => $invoice->account_id, 'debit' => $invoice->amount_cents, 'cost_center' => $invoice->cost_center_id, 'text' => $invoice->text, 'event' => $invoice->event_id],
            ['account' => 'supplier_payables', 'credit' => $invoice->amount_cents, 'supplier_id' => $invoice->supplier_id, 'text' => $supplier->name, 'event' => $invoice->event_id],
        ]);
    }

    private function bookPayment(SupplierPayment $payment, ?Person $by): ?JournalEntry
    {
        if (! $this->covers($payment->paid_on)) {
            return null;
        }
        $invoice = $payment->invoice;
        $supplier = $invoice->supplier;

        return $this->journal->post([
            'date' => $payment->paid_on, 'text' => self::text('entry.payment', ['supplier' => $supplier->name, 'number' => $invoice->number]),
            'receipt' => mb_substr($invoice->number, 0, 120), 'kind' => 'supplier_payment', 'source' => $payment, 'created_by_id' => $this->userId($by),
        ], [
            ['account' => 'supplier_payables', 'debit' => $payment->amount_cents, 'supplier_id' => $invoice->supplier_id, 'text' => $supplier->name, 'event' => $invoice->event_id],
            ['account' => $payment->account_id, 'credit' => $payment->amount_cents, 'event' => $invoice->event_id],
        ]);
    }

    private function bookCancellation(SupplierInvoice $invoice, ?Person $by): ?JournalEntry
    {
        if ($invoice->cancelled_on === null || $invoice->cancelled_cents <= 0 || ! $this->covers($invoice->cancelled_on)) {
            return null;
        }

        // The cost centre the expense is on now is read and booked in one transaction.
        return DB::transaction(function () use ($invoice, $by) {
            $this->lock($invoice);
            if ($invoice->cancelled_on === null || $invoice->cancelled_cents <= 0) {
                return null;
            }
            $supplier = $invoice->supplier;

            return $this->journal->post([
                'date' => $invoice->cancelled_on, 'text' => self::text('entry.cancel', ['number' => $invoice->number, 'supplier' => $supplier->name, 'reason' => (string) $invoice->cancel_reason]),
                'receipt' => mb_substr($invoice->number, 0, 120), 'kind' => 'supplier_cancel', 'source' => $invoice, 'created_by_id' => $this->userId($by),
            ], [
                ['account' => 'supplier_payables', 'debit' => $invoice->cancelled_cents, 'supplier_id' => $invoice->supplier_id, 'text' => $supplier->name, 'event' => $invoice->event_id],
                ['account' => $invoice->account_id, 'credit' => $invoice->cancelled_cents, 'cost_center' => $this->costCenterNow($invoice), 'text' => $invoice->text, 'event' => $invoice->event_id],
            ]);
        });
    }

    /** The cost centre the expense of the invoice is on now: the one of its booking, else the invoice's. */
    private function costCenterNow(SupplierInvoice $invoice): ?int
    {
        $entry = $this->booking($invoice);
        $line = $entry?->lines()->where('debit_cents', '>', 0)->whereNotNull('cost_center_id')->orderBy('id')->first();

        return $line !== null ? $line->cost_center_id : $invoice->cost_center_id;
    }

    /**
     * A credit note or a cash discount on an invoice that bought a fixed asset lowers its cost – only before Kasmin has
     * booked depreciation for it; all of it cancelled, the asset leaves the register.
     */
    private function lowerAsset(SupplierInvoice $invoice, int $cents): void
    {
        $asset = FixedAsset::query()->where('supplier_invoice_id', $invoice->id)->lockForUpdate()->first();
        if ($asset === null) {
            return;
        }
        if (app(FixedAssets::class)->hasBookings($asset) || $asset->isDisposed()) {
            throw AccountingException::because('asset_cancel_booked', ['name' => $asset->name]);
        }
        $asset->cost_cents -= $cents;
        $asset->cost_cents > 0 ? $asset->save() : $asset->delete();
    }

    /**
     * @param  Collection<int, SupplierPayment>  $payments
     * @param  list<JournalEntry>  $entries  the bookings of the payments, remembered with the file for the bank reconciliation
     */
    private function sepa(Collection $payments, Account $from, Carbon $date, array $entries, ?Person $by): string
    {
        // One transfer per invoice: the bank statement then shows every invoice on a line of its own.
        $transfers = $payments->map(function (SupplierPayment $payment) {
            $supplier = $payment->invoice->supplier;
            $text = self::text('transfer_text', ['numbers' => $payment->invoice->number]);
            if (filled($supplier->customer_number)) {
                $text .= ', '.self::text('transfer_customer', ['number' => (string) $supplier->customer_number]);
            }

            return ['id' => SepaCreditTransfer::endToEndId('KASMIN-S', [$payment->id]), 'name' => $supplier->name, 'iban' => (string) $payment->iban, 'cents' => $payment->amount_cents, 'text' => $text];
        })->values()->all();

        $messageId = SepaCreditTransfer::messageId();
        $execution = $date->lte(LocalTime::today()) ? LocalTime::today() : $date;
        $xml = app(SepaCreditTransfer::class)->render(SepaCreditTransfer::debtor($from), array_values($transfers), $execution, $messageId);
        BankReconciliation::recordFile($messageId, $from, $execution, 'supplier_invoices', $entries, $by);

        return $xml;
    }

    /** Inside a transaction: the invoice read again and locked, so that two people cannot pay or cancel it at the same time. */
    private function lock(SupplierInvoice $invoice): void
    {
        $fresh = SupplierInvoice::query()->whereKey($invoice->id)->lockForUpdate()->firstOrFail();
        $invoice->setRawAttributes($fresh->getAttributes(), true);
    }

    private function account(mixed $id): Account
    {
        if ($id === null || $id === '') {
            return ExpenseClaims::defaultAccount() ?? throw AccountingException::because('supplier_account');
        }

        return self::accounts()->firstWhere('id', (int) $id) ?? throw AccountingException::because('supplier_account');
    }

    private function storeReceipt(UploadedFile|string|null $receipt): ?string
    {
        if ($receipt instanceof UploadedFile) {
            $path = $receipt->store(self::RECEIPTS, 'local');

            return is_string($path) ? $path : null;
        }

        // Only files that the upload of the admin interface put into the folder of the supplier invoices.
        return StoredFiles::isIn($receipt, self::RECEIPTS) ? $receipt : null;
    }

    /** The accounting covers the day: there is a period on or before it. Earlier documents belong to the opening. */
    private function covers(\DateTimeInterface $date): bool
    {
        $first = Period::query()->min('starts_on');

        return $first !== null && Carbon::parse($date)->toDateString() >= Carbon::parse((string) $first)->toDateString();
    }

    private function userId(?Person $by): ?int
    {
        return $by->id ?? Journal::author();
    }

    /** @param  \Closure(): ?JournalEntry  $book */
    private function safely(string $document, \Closure $book, ?BackfillWalk $walk = null): ?JournalEntry
    {
        try {
            return $book();
        } catch (Throwable $e) {
            $walk?->unlessBusy($e); // in a block of the backfill a locked database is no failure: the next block books it
            $this->failures[] = $document.': '.DatabaseErrors::describe($e);
            if (! $e instanceof AccountingException) {
                report($e);
            }

            return null;
        }
    }
}
