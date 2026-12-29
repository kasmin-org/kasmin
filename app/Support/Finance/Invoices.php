<?php

namespace App\Support\Finance;

use App\Models\Account;
use App\Models\ArchivedInvoice;
use App\Models\CostCenter;
use App\Models\Event;
use App\Models\EventInstallment;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\Organisation;
use App\Models\Participation;
use App\Models\Person;
use App\Support\Accounting\DocumentBookings;
use App\Support\Api\Presenter;
use App\Support\Audit\Audit;
use App\Support\Language;
use App\Support\LocalTime;
use App\Support\People\EventMemberships;
use App\Support\People\Families;
use App\Support\Settings;
use App\Support\Webhooks\Webhooks;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Invoice runs per paying person and instalment (One invoice for everything a person pays for), issuing with number and RF reference,
 * cancellation by credit note.
 */
class Invoices
{
    public function __construct(private readonly Billing $billing, private readonly DocumentBookings $bookings) {}

    /**
     * Creates draft invoices for all paying people with occupying participations that have no invoice for this
     * instalment yet. Returns the number of invoices created.
     */
    public function draftRun(Event $event, EventInstallment $installment): int
    {
        return EventMemberships::remembering(fn () => $this->runDrafts($event, $installment));
    }

    private function runDrafts(Event $event, EventInstallment $installment): int
    {
        $created = 0;
        $groups = $this->pendingGroups($event, $installment);
        if ($groups->isEmpty()) {
            return 0;
        }
        [$all, $keys] = $this->billed($event);
        foreach ($groups as $group) {
            $created += $this->draftFor($event, $installment, $group, $all, $keys) !== null ? 1 : 0;
        }

        return $created;
    }

    /**
     * The invoiced participations of the event and the family keys of their people, for a run that drafts the invoices of
     * many paying people: loaded once, not again for every paying person.
     *
     * @return array{0: Collection<int, Participation>, 1: array<int, int>}
     */
    public function billed(Event $event): array
    {
        $all = Participation::query()->where('event_id', $event->id)->whereIn('status', Billing::BILLED)->with('person')->get()
            ->each(fn (Participation $p) => $p->setRelation('event', $event))->toBase();

        return [$all, Families::keys($all->pluck('person_id')->all(), $event->starts_at)];
    }

    /**
     * Participations grouped by the paying person that are not invoiced for this instalment yet, for people who have
     * no invoice for it yet. A participation that comes later for somebody who already has one is added by a
     * correction of that invoice.
     *
     * @return Collection<string, Collection<int, Participation>>
     */
    public function pendingGroups(Event $event, EventInstallment $installment): Collection
    {
        return EventMemberships::remembering(fn () => $this->findPendingGroups($event, $installment));
    }

    /** @return Collection<string, Collection<int, Participation>> */
    private function findPendingGroups(Event $event, EventInstallment $installment): Collection
    {
        $event->loadMissing('roles', 'installments');
        $participations = Participation::query()->where('event_id', $event->id)
            ->whereIn('status', Billing::BILLED)->with(['person.guardians'])->get()->each(fn (Participation $p) => $p->setRelation('event', $event));
        $valid = Invoice::query()->where('installment_id', $installment->id)->where('type', 'invoice')->whereNotIn('status', ['cancelled', 'corrected']);
        $billed = InvoiceLine::query()->whereIn('invoice_id', (clone $valid)->select('id'))->whereNotNull('participation_id')->pluck('participation_id')->map(fn ($id) => (int) $id)->all();
        $paying = (clone $valid)->whereNotNull('payer_id')->pluck('payer_id')->map(fn ($id) => (int) $id)->all();
        $keys = Families::keys($participations->pluck('person_id')->all(), $event->starts_at);

        /** @var Collection<string, Collection<int, Participation>> $groups */
        $groups = collect($participations->reject(fn (Participation $p) => in_array($p->id, $billed, true))->groupBy(fn (Participation $p) => Billing::groupKey($p))->all());

        return $groups->filter(function (Collection $group) use ($event, $installment, $participations, $keys, $paying) {
            $first = $group->first();
            if ($first === null || in_array(Billing::payer($first)->id ?? 0, $paying, true)) {
                return false; // corrected instead: one invoice per person and instalment
            }

            return array_sum(array_column($this->billing->lines($event, $installment, $group, 'en', $participations->toBase(), $keys), 'amount_cents')) > 0; // no invoice over 0
        });
    }

    /**
     * The draft of one paying person, or null if it was invoiced meanwhile: under a lock of the paying person, participations
     * invoiced for the instalment are left out, and a person who has an invoice for it gets none more (a correction adds to
     * it). So a run started twice, or two runs at the same moment, never invoice twice.
     *
     * @param  Collection<int, Participation>  $participations  all of one paying person
     * @param  Collection<int, Participation>|null  $all  the invoiced participations of the event, if a run loaded them already
     * @param  array<int, int>|null  $keys  family keys of their people, if a run computed them already
     */
    public function draftFor(Event $event, EventInstallment $installment, Collection $participations, ?Collection $all = null, ?array $keys = null): ?Invoice
    {
        $first = $participations->first();
        $payer = $first !== null ? Billing::payer($first) : null;

        return DB::transaction(function () use ($event, $installment, $participations, $payer, $all, $keys) {
            if ($payer !== null) {
                Person::query()->whereKey($payer->id)->lockForUpdate()->first();
            }
            $valid = Invoice::query()->where('installment_id', $installment->id)->where('type', 'invoice')->whereNotIn('status', ['cancelled', 'corrected']);
            if ($payer !== null && (clone $valid)->where('payer_id', $payer->id)->exists()) {
                return null;
            }
            $billed = InvoiceLine::query()->whereIn('invoice_id', (clone $valid)->select('id'))->whereIn('participation_id', $participations->pluck('id'))->pluck('participation_id')->map(fn ($id) => (int) $id)->all();
            $participations = $participations->reject(fn (Participation $p) => in_array($p->id, $billed, true))->values();
            if ($participations->isEmpty()) {
                return null;
            }
            $invoice = Invoice::query()->create([
                'payer_id' => $payer?->id, 'event_id' => $event->id,
                'installment_id' => $installment->id, 'installment_key' => $installment->key, 'created_by_id' => auth()->id(),
                'payer_name' => $payer?->fullName(), 'payer_address' => $payer?->addressLines() ?: null,
            ]);
            $total = 0;
            $sort = 0;
            $locale = Language::current();
            foreach ($this->billing->lines($event, $installment, $participations, $locale, $all, $keys) as $line) {
                $invoice->lines()->create($line + ['sort' => $sort++]);
                $total += $line['amount_cents'];
            }
            $invoice->forceFill(['total_cents' => $total])->save();

            return $invoice;
        });
    }

    /**
     * A draft for one person or one organisation of the address book, independent of events. Every line is
     * booked on its own income account and cost centre. An organisation must be active; it becomes a customer.
     *
     * @param  list<array{description: string, amount_cents: int, person_id?: int|null, revenue_account_id?: int|null, cost_center_id?: int|null}>  $lines
     */
    public function single(Person|Organisation $payer, array $lines): Invoice
    {
        $lines = array_map(self::accountsOf(...), $lines);

        return DB::transaction(function () use ($payer, $lines) {
            $recipient = $payer instanceof Organisation ? $this->customer($payer) : [
                'payer_id' => $payer->id, 'payer_name' => $payer->fullName(), 'payer_address' => $payer->addressLines() ?: null,
            ];
            $invoice = Invoice::query()->create($recipient + ['created_by_id' => auth()->id(), 'total_cents' => array_sum(array_column($lines, 'amount_cents'))]);
            foreach ($lines as $sort => $line) {
                $invoice->lines()->create($line + ['discount_cents' => 0, 'sort' => $sort]);
            }

            return $invoice;
        });
    }

    /**
     * What an invoice to an organisation says of its recipient: name, address with the contact person and the VAT
     * number, as they are now – an issued invoice keeps them. Under a lock of the organisation: one switched off at the
     * same moment gets no invoice.
     *
     * @return array{organisation_id: int, payer_id: null, payer_name: string, payer_address: string|null, payer_vat_id: string|null}
     */
    public function customer(Organisation $organisation): array
    {
        $locked = Organisation::query()->whereKey($organisation->id)->lockForUpdate()->firstOrFail();
        if (! $locked->active) {
            throw new RuntimeException((string) __('organisations.errors.inactive'));
        }
        if (! $locked->is_customer) {
            $locked->forceFill(['is_customer' => true])->save(); // who gets an invoice is a customer
        }

        return ['organisation_id' => $locked->id, 'payer_id' => null, 'payer_name' => $locked->name, 'payer_address' => $locked->addressLines() ?: null, 'payer_vat_id' => $locked->vat_id];
    }

    /**
     * The income account and the cost centre a line of a single invoice is booked on: the ones given, by default
     * "Other income" and the standard cost centre of that account, else the standard cost centre.
     *
     * @param  array{description: string, amount_cents: int, person_id?: int|null, revenue_account_id?: int|null, cost_center_id?: int|null}  $line
     * @return array{description: string, amount_cents: int, person_id?: int|null, revenue_account_id: int, cost_center_id: int}
     */
    public static function accountsOf(array $line): array
    {
        $accountId = $line['revenue_account_id'] ?? null;
        $account = $accountId !== null ? Account::query()->find((int) $accountId) : Account::system('other_income');
        if ($account === null || $account->type !== 'income' || $account->system_key === 'discounts') {
            throw new RuntimeException('The income account of a line must be an income account.');
        }
        $centerId = $line['cost_center_id'] ?? null;
        if ($centerId !== null && ! CostCenter::query()->whereKey((int) $centerId)->exists()) {
            throw new RuntimeException('Unknown cost centre.');
        }
        $line['revenue_account_id'] = $account->id;
        $line['cost_center_id'] = $centerId !== null ? (int) $centerId : CostCenter::default()->id;

        return $line;
    }

    /** @throws NoDraft */
    private static function lockDraft(Invoice $invoice): Invoice
    {
        $locked = Invoice::query()->whereKey($invoice->id)->lockForUpdate()->first();

        return $locked !== null && $locked->status === 'draft' ? $locked : throw new NoDraft;
    }

    /** Deletes a draft, unless somebody issues it at this moment. */
    public function deleteDraft(Invoice $invoice): void
    {
        DB::transaction(fn () => self::lockDraft($invoice)->delete());
    }

    /** Issues a draft and sends it: whether it could be sent; null when it is no draft (any more). */
    public function issueAndSend(Invoice $invoice): ?bool
    {
        try {
            $this->issue($invoice);
        } catch (NoDraft) {
            return null;
        }

        return $this->send($invoice);
    }

    /**
     * Assigns number, reference, dates; status issued. The draft is locked and read again: issued twice at the same moment (two
     * people, a double click) it gets one number, and the second request is refused.
     *
     * @throws NoDraft
     */
    public function issue(Invoice $invoice): Invoice
    {
        return DB::transaction(function () use ($invoice) {
            $invoice->setRawAttributes(self::lockDraft($invoice)->getAttributes(), true);
            $now = LocalTime::now(); // read once: whoever waits for a number over midnight on New Year's Eve gets number, year and day of the same year
            $today = LocalTime::date($now);
            $number = self::takeNumber($now->format('Y'));

            $installment = $invoice->installment;
            // Membership fees and joining fees by the days of their types (else the setting of the invoices).
            $fees = $invoice->event_id === null && ($invoice->installment_key === 'joining-fee' || str_starts_with((string) $invoice->installment_key, 'membership-')) ? MembershipFees::dueDays($invoice) : null;
            $due = $installment->due_date ?? $today->copy()->addDays($installment->due_days ?? $fees ?? Settings::int('invoice_due_days'));
            $invoice->forceFill([
                'number' => $number, 'reference' => self::creditorReference($number), 'status' => $invoice->total_cents > 0 ? 'issued' : 'paid',
                'issued_on' => $today->toDateString(), 'due_on' => $due->toDateString() < $today->toDateString() ? $today->copy()->addDays(14)->toDateString() : $due->toDateString(),
            ])->save();
            app(Webhooks::class)->emit('invoice.issued', Presenter::invoice($invoice));
            $this->bookings->invoiceIssued($invoice);

            return $invoice;
        }, 3); // the first invoice of a range, twice at the same moment: one of them begins again
    }

    /** Whether the numbers start anew every year: the number format has {year} in it. */
    public static function perYear(): bool
    {
        return str_contains((string) Settings::get('invoice_number_format'), '{year}');
    }

    /** Whether a number format can number invoices: it needs {number}; with {year} in it the numbers start anew every year. */
    public static function validNumberFormat(string $format): bool
    {
        return str_contains($format, '{number}');
    }

    /**
     * The next number as the settings show it – of the current year when the numbers start anew every year, else of the one
     * range. The settings of the invoices and PATCH /settings show and change the same one.
     */
    public static function nextNumber(): int
    {
        return max(1, (int) Settings::get(self::perYear() ? self::yearRange() : 'invoice_next_number'));
    }

    /**
     * Sets the next number: of the current year when the numbers start anew every year (the ranges of other years stay), else
     * of the one range. A number an invoice or an archived invoice has already is skipped all the same (takeNumber()).
     * $format: the number format saved together with it (default: the stored one).
     */
    public static function setNextNumber(int $next, ?string $format = null): void
    {
        $perYear = str_contains($format ?? (string) Settings::get('invoice_number_format'), '{year}');
        Settings::set($perYear ? self::yearRange() : 'invoice_next_number', (string) max(1, $next));
    }

    /** The setting of the range of the numbers of the current year (takeNumber()). */
    private static function yearRange(): string
    {
        return 'invoice_next_number_'.LocalTime::now()->format('Y');
    }

    /**
     * The next invoice number: one range, or one per year (a format with {year}). Its row stays locked until the invoice is saved, so the numbers have
     * no gaps. The row is only inserted while it is missing, for the same reason as in Journal::lockNumbering(): two requests at
     * once waited for each other, and one failed.
     *
     * A number an invoice or an archived invoice has already is never given again, whatever the settings say by now: the next number was
     * set back, {year} was added to the format in the middle of a year, or old invoices of this year were imported into the archive. Then
     * it goes on after the highest one of this format.
     */
    private static function takeNumber(string $year): string
    {
        $range = self::perYear() ? 'invoice_next_number_'.$year : 'invoice_next_number';
        $row = fn () => DB::table('system_meta')->where('key', $range);
        $stored = $row()->lockForUpdate()->value('value');
        if ($stored === null) {
            DB::table('system_meta')->insertOrIgnore(['key' => $range, 'value' => $range === 'invoice_next_number' ? Settings::get($range) : '1', 'created_at' => now(), 'updated_at' => now()]);
            $stored = $row()->lockForUpdate()->value('value');
        }
        $next = max(1, is_numeric($stored) ? (int) $stored : 1);
        $format = str_replace('{year}', $year, (string) Settings::get('invoice_number_format'));
        $number = fn (int $next): string => str_replace('{number}', (string) $next, $format);
        // Read as it is now, also when this request has waited.
        $taken = fn (string $candidate): bool => Invoice::query()->where('number', $candidate)->lockForUpdate()->exists()
            || ArchivedInvoice::query()->where('number', $candidate)->exists();
        while (str_contains($format, '{number}') && $taken($number($next))) {
            $next = max($next, self::highestNumber($format)) + 1;
        }
        Settings::set($range, (string) ($next + 1));

        return $number($next);
    }

    /** The highest number given out in this format, by Kasmin or in the archive: 12 for "2027-{number}" after 2027-1 … 2027-12. */
    private static function highestNumber(string $format): int
    {
        $pattern = '/^'.str_replace(preg_quote('{number}', '/'), '(\d{1,15})', preg_quote($format, '/')).'$/D';

        return (int) Invoice::query()->whereNotNull('number')->pluck('number')->concat(ArchivedInvoice::query()->pluck('number'))
            ->max(fn (mixed $number): int => is_string($number) && preg_match($pattern, $number, $found) === 1 ? (int) $found[1] : 0);
    }

    /** Queues the invoice mail with the PDF to the payer or the organisation it is to. */
    public function send(Invoice $invoice): bool
    {
        if ($invoice->status === 'draft') {
            return false;
        }

        return InvoiceMail::queue($invoice, 'invoice', [['invoice_id' => $invoice->id, 'paid' => false]]);
    }

    /**
     * Cancels an issued invoice with a credit note. The credit note mirrors the invoice: every line with its
     * amount before the discount and the reason, then its discount as its own position with the opposite sign – it reads
     * like the invoice, and its total is the total of the invoice, negative. The invoice is locked and checked again, so
     * that two cancellations at once give one credit note. With $waive an invoice of membership fees waives the
     * fee – its periods (and instalments of a joining fee) count as paid and are never invoiced again; without it they are owed
     * again and invoiced again.
     */
    public function cancel(Invoice $invoice, string $reason, string $status = 'cancelled', bool $proposeRefund = true, bool $waive = false): Invoice
    {
        if ($waive && ! self::isMembershipFee($invoice)) {
            throw new RuntimeException((string) __('finance.waive_only_fees'));
        }
        $cancellable = fn (Invoice $i) => $i->type === 'invoice' && in_array($i->status, ['issued', 'partially_paid', 'paid'], true);
        if (! $cancellable($invoice)) {
            throw new RuntimeException('Only issued invoices can be cancelled.');
        }

        return DB::transaction(function () use ($invoice, $reason, $status, $proposeRefund, $cancellable, $waive) {
            $locked = Invoice::query()->whereKey($invoice->id)->lockForUpdate()->firstOrFail();
            if (! $cancellable($locked)) {
                throw new RuntimeException('Only issued invoices can be cancelled.');
            }
            // A credit note is always one of Kasmin's own, also for an invoice taken over from the system used before.
            $credit = $locked->replicate(['number', 'reference', 'issued_on', 'due_on', 'paid_cents', 'opening', 'opening_paid_cents', 'original_pdf_path']);
            $credit->fill(['type' => 'credit_note', 'status' => 'draft', 'total_cents' => -$locked->total_cents, 'corrects_id' => $locked->id])->save();
            $suffix = ' ('.$reason.')';
            foreach ($locked->lines as $line) {
                // Every amount with the opposite sign, the discount as its own position again; with what the line is booked
                // on, so that the credit note's own lines book the mirror of the invoice. The text with the reason fits the
                // column (255): a long text is shortened, the reason stays.
                $credit->lines()->create([
                    'person_id' => $line->person_id, 'participation_id' => $line->participation_id,
                    'description' => Str::limit($line->description, 254 - mb_strlen($suffix), '…').$suffix,
                    'amount_cents' => -$line->amount_cents, 'discount_cents' => -$line->discount_cents,
                    'discount_label' => $line->discount_label, 'discount_position' => $line->discount_position, 'sort' => $line->getAttribute('sort'),
                    'member_discount_cents' => -(int) $line->member_discount_cents, 'member_discount_label' => $line->member_discount_label,
                    'kind' => $line->kind, 'membership_type_id' => $line->membership_type_id, 'period' => $line->period,
                    'period_starts_on' => $line->period_starts_on?->toDateString(), 'period_ends_on' => $line->period_ends_on?->toDateString(),
                    'revenue_account_id' => $line->revenue_account_id, 'cost_center_id' => $line->cost_center_id,
                ]);
            }
            $this->issue($credit);
            $locked->forceFill(['status' => $status] + ($waive ? ['fee_waived' => true] : []))->save();
            $invoice->setRawAttributes($locked->getAttributes(), true);
            $this->release($locked, $proposeRefund ? $reason : null);

            return $credit;
        });
    }

    /**
     * Extend deadline: the new due date of an open invoice. A due date moved later resets the reminders after
     * the due date – they are sent again from the new date, and ending a membership on non-payment counts from a real new last
     * reminder. An earlier date keeps them.
     */
    public function extendDue(Invoice $invoice, string $dueOn): Invoice
    {
        return DB::transaction(function () use ($invoice, $dueOn) {
            $locked = Invoice::query()->whereKey($invoice->id)->lockForUpdate()->firstOrFail();
            if ($locked->type !== 'invoice' || ! in_array($locked->status, ['issued', 'partially_paid'], true)) {
                throw new RuntimeException((string) __('finance.extend_not_open'));
            }
            $was = $locked->due_on?->toDateString();
            $new = Carbon::parse($dueOn)->toDateString();
            $locked->forceFill(['due_on' => $new])->save();
            $reset = $was !== null && $new > $was
                ? DB::table('invoice_reminders')->where('invoice_id', $locked->id)->where('kind', 'overdue')->delete()
                : 0;
            Audit::record('invoice.due_extended', $locked, ['due_on' => [$was, $new]], ['reminders_reset' => $reset]);
            $invoice->setRawAttributes($locked->getAttributes(), true);

            return $invoice;
        });
    }

    /** An invoice of the fee runs (membership-…) or of a joining fee, not of an event. */
    public static function isMembershipFee(Invoice $invoice): bool
    {
        return $invoice->type === 'invoice' && $invoice->event_id === null
            && ($invoice->installment_key === 'joining-fee' || str_starts_with((string) $invoice->installment_key, 'membership-'));
    }

    /** Payments of an invoice that is no longer valid become a credit of its payer, with a refund proposal. */
    private function release(Invoice $invoice, ?string $refundReason): void
    {
        foreach ($invoice->payments()->get() as $payment) {
            $payment->forceFill(['invoice_id' => null, 'payer_id' => $invoice->payer_id ?? $payment->payer_id, 'organisation_id' => $invoice->organisation_id ?? $payment->organisation_id, 'match' => 'credit'])->save();
            $this->bookings->paymentChanged($payment);
            if ($refundReason !== null) {
                app(Credits::class)->proposeRefund($payment, $refundReason, $invoice->payer_id);
            }
        }
    }

    /**
     * Structured creditor reference (ISO 11649), e.g. "RF18 R123" → "RF18R123", used in the EPC QR code.
     */
    public static function creditorReference(string $number): string
    {
        $ref = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $number));
        $numeric = '';
        foreach (str_split($ref.'RF00') as $char) {
            $numeric .= ctype_alpha($char) ? (string) (ord($char) - 55) : $char;
        }
        $check = 98 - (int) bcmod($numeric, '97');

        return 'RF'.str_pad((string) $check, 2, '0', STR_PAD_LEFT).$ref;
    }
}
