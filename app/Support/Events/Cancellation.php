<?php

namespace App\Support\Events;

use App\Models\Event;
use App\Models\Invoice;
use App\Models\JournalEntry;
use App\Models\MailTemplate;
use App\Models\Participation;
use App\Models\Person;
use App\Support\Accounting\Accounting;
use App\Support\Accounting\AccountingException;
use App\Support\Accounting\Deferrals;
use App\Support\Audit\Audit;
use App\Support\Finance\Invoices;
use App\Support\Finance\Reminders;
use App\Support\Mail\Composer;
use App\Support\Mail\Letters;
use App\Support\Mail\Routing;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Cancelling an event (V14) and its deposits (0.42, Q36). The event gets the status "cancelled"; Kasmin holds what is
 * deferred for it (Event::booted: it is no longer moved into the result of the period of the event), and the deposits
 * ticked are booked into the result now – on their real account and cost centre, on the day given (e.g. a deposit for the
 * camp house that is lost). The others stay deferred and held, e.g. until the camp house pays them back. One transaction:
 * a deposit that cannot be booked (a day without an open period) leaves the event as it was.
 * "Take place after all" takes the hold back; what was booked into the result stays there.
 * Since the feedback round 02e the people registered (also on the waitlist or with an offer) get the mail "Event
 * cancelled" in the same step, unless the caller says not to; the dialog and the API name the number before.
 */
final readonly class Cancellation
{
    /** The mail template of the notice to the people registered. */
    public const string TEMPLATE = 'event_cancelled';

    /** Registrations that are told: everybody still in the event, also on the waitlist or with an open offer. */
    public const array TOLD = ['requested', 'registered', 'confirmed', 'waitlist', 'offered'];

    public function __construct(private Deferrals $deferrals) {}

    /**
     * 45B: the status "cancelled" comes only with cancelling (the action *Cancel the event*, POST /events/{id}/cancel, MCP
     * cancel_event), which tells the people registered and asks about the deposits – never by setting the status in the form
     * of the event or with PATCH. An event that is cancelled already may keep the status.
     */
    public static function statusRefused(?Event $event, mixed $status): bool
    {
        if ($status === null || $status === '') {
            return false; // the status is not changed
        }

        return ($status === 'cancelled') !== ($event?->status === 'cancelled');
    }

    /**
     * 88B: back from "cancelled" only with the action *Take place after all* (POST /events/{id}/reinstate, MCP reinstate_event),
     * like cancelling (45B) – never by setting another status in the form of the event or with PATCH. The event gets $status
     * (any status but "cancelled"), its deposits are no longer held (Event::booted) and the reminders of its open invoices go on;
     * registrations and invoices cancelled with the event stay cancelled, and nobody gets a mail – the people are told by the
     * organisation (e.g. a mailing). Recorded in the audit log as event.reinstated.
     */
    public function reinstate(Event $event, string $status): Event
    {
        $statuses = array_keys((array) __('events.event_status'));
        if ($status === 'cancelled' || ! in_array($status, $statuses, true)) {
            throw ValidationException::withMessages(['status' => [(string) __('events.reinstate_status')]]);
        }

        return DB::transaction(function () use ($event, $status) {
            $locked = Event::query()->whereKey($event->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'cancelled') {
                throw ValidationException::withMessages(['event' => [(string) __('events.reinstate_not_cancelled', ['event' => $locked->title])]]);
            }
            // Takes the hold of the deposits back (Event::booted). Review after 0.65: checked by date now – the status by date
            // (EventStatus) skips cancelled events, so the dates that passed meanwhile (e.g. registration opens) would otherwise
            // act at its next run and override the status chosen here.
            $locked->update(['status' => $status, 'status_checked_at' => now()]);
            Audit::record('event.reinstated', $locked, null, ['status' => $status]);
            $event->setRawAttributes($locked->refresh()->getAttributes(), true);

            return $event;
        });
    }

    /**
     * What cancelling the event does, with the real numbers (for the dialog and the API): the registrations still in it,
     * the mails and letters the notice becomes (none without an active template "Event cancelled") and the open invoices
     * whose reminders stop.
     *
     * @return array{registrations: int, mails: int, letters: int, open_invoices: int}
     */
    public function consequences(Event $event): array
    {
        $plan = $this->notices($event);

        return [
            'registrations' => $event->participations()->whereIn('status', self::TOLD)->count(),
            'mails' => count(array_filter($plan, fn (array $n) => $n['way'] === 'mail')),
            'letters' => count(array_filter($plan, fn (array $n) => $n['way'] === 'letter')),
            'open_invoices' => Reminders::heldFor($event),
        ];
    }

    /**
     * Who gets the notice, and how: one message per registration and recipient (as the registration mails are routed: the
     * legal guardians of a minor, the person itself for its own registration), by post for a recipient who wants letters.
     * Recipients without an address and anonymised people get nothing.
     *
     * @return list<array{participation: Participation, person: Person, recipient: Person, way: 'mail'|'letter'}>
     */
    public function notices(Event $event): array
    {
        if (! MailTemplate::query()->where('key', self::TEMPLATE)->where('active', true)->exists()) {
            return [];
        }
        $notices = [];
        $participations = $event->participations()->whereIn('status', self::TOLD)->with('person')->orderBy('id')->get();
        foreach ($participations as $participation) {
            $person = $participation->person;
            if ($person === null || $person->getAttribute('anonymised_at') !== null) {
                continue;
            }
            foreach (Routing::recipients(self::TEMPLATE, $person, $participation) as $recipient) {
                $way = Letters::used() && $recipient->postal_mail && $recipient->getAttribute('anonymised_at') === null ? 'letter' : ($recipient->primaryEmail() !== null ? 'mail' : null);
                if ($way !== null) {
                    $notices[] = ['participation' => $participation, 'person' => $person, 'recipient' => $recipient, 'way' => $way];
                }
            }
        }

        return $notices;
    }

    /**
     * K2: the registrations still in the event become "cancelled" (the memberships for its duration follow them), and its open
     * invoices are cancelled with a credit note. No mail "Cancellation confirmed" and no place offered: the event is cancelled.
     *
     * @return array{0: int, 1: int} registrations and invoices cancelled
     */
    private function cancelRegistrations(Event $event): array
    {
        $why = (string) __('calendar.recurrence.cancelled_reason');
        $registrations = 0;
        foreach ($event->participations()->whereIn('status', self::TOLD)->orderBy('id')->get() as $participation) {
            $participation->fill(['status' => 'cancelled', 'offer_expires_at' => null, 'cancelled_at' => now(), 'cancel_reason' => $why])->save();
            $registrations++;
        }
        $invoices = 0;
        foreach (Invoice::query()->where('event_id', $event->id)->where('type', 'invoice')->whereIn('status', ['issued', 'partially_paid'])->orderBy('id')->get() as $invoice) {
            app(Invoices::class)->cancel($invoice, $why);
            $invoices++;
        }

        return [$registrations, $invoices];
    }

    /**
     * The deposits deferred for the event, for the list with ticks: key "real account:cost centre" (Deferrals::key()),
     * the accounts, the cost centre and the amount (prepaid positive, deferred income negative).
     *
     * @return list<array{key: string, deferral_id: int, account_id: int, cost_center_id: int|null, balance: int}>
     */
    public function deposits(Event $event): array
    {
        if (! Accounting::used()) {
            return [];
        }
        $rows = [];
        foreach ($this->deferrals->balances([$event->id])->get($event->id, []) as $key) {
            if ($key['balance'] !== 0) {
                $rows[] = ['key' => Deferrals::key($key), 'deferral_id' => $key['deferral_id'], 'account_id' => $key['account_id'],
                    'cost_center_id' => $key['cost_center_id'], 'balance' => $key['balance']];
            }
        }

        return $rows;
    }

    /**
     * Cancels the event; the deposits in $intoResult (keys) are booked into the result on $date with $reason. With $notify
     * the people registered get the notice "Event cancelled" (queued in the same transaction: all or nothing). With
     * $cancelRegistrations (review 0.35, K2) the registrations still in the event are cancelled as well – without the mail
     * "Cancellation confirmed", the notice says it – and its open invoices (issued or partly paid) are cancelled with a credit
     * note; what was paid becomes a credit with a proposal of a refund, as for every cancelled invoice.
     *
     * @param  list<string>  $intoResult
     * @return array{event: Event, held: bool, booking: JournalEntry|null, mails: int, letters: int, registrations_cancelled: int, invoices_cancelled: int}
     */
    public function cancel(Event $event, array $intoResult = [], \DateTimeInterface|string|null $date = null, ?string $reason = null, ?Person $by = null, bool $notify = false,
        bool $cancelRegistrations = false): array
    {
        $intoResult = array_values(array_unique($intoResult));

        return DB::transaction(function () use ($event, $intoResult, $date, $reason, $by, $notify, $cancelRegistrations) {
            $locked = Event::query()->whereKey($event->id)->lockForUpdate()->firstOrFail();
            if ($locked->status === 'cancelled') {
                throw AccountingException::because('event_cancelled_already', ['event' => $locked->title]);
            }
            $locked->update(['status' => 'cancelled']); // holds the deposits (Event::booted)
            $booking = null;
            if ($intoResult !== []) {
                $booking = $this->deferrals->writeOff($locked, $date, (string) $reason, $by, $intoResult);
            }
            $sent = ['mail' => 0, 'letter' => 0];
            if ($notify) {
                $composer = app(Composer::class);
                foreach ($this->notices($locked) as $notice) {
                    $about = ['event' => $locked, 'participation' => $notice['participation'], 'children' => [$notice['person']]];
                    if ($composer->queue(self::TEMPLATE, $notice['recipient'], $about) !== null) {
                        $sent[$notice['way']]++;
                    }
                }
            }
            [$registrations, $invoices] = $cancelRegistrations ? $this->cancelRegistrations($locked) : [0, 0];
            Audit::record('event.cancelled', $locked, null, ['deposits_into_result' => $intoResult, 'booking' => $booking?->number, 'mails' => $sent['mail'], 'letters' => $sent['letter'],
                'registrations_cancelled' => $registrations, 'invoices_cancelled' => $invoices]);
            $event->setRawAttributes($locked->refresh()->getAttributes(), true);

            return ['event' => $event, 'held' => (bool) $event->deferrals_held, 'booking' => $booking, 'mails' => $sent['mail'], 'letters' => $sent['letter'],
                'registrations_cancelled' => $registrations, 'invoices_cancelled' => $invoices];
        });
    }
}
