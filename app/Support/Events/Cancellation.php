<?php

namespace App\Support\Events;

use App\Models\Event;
use App\Models\JournalEntry;
use App\Models\MailTemplate;
use App\Models\Participation;
use App\Models\Person;
use App\Support\Accounting\Accounting;
use App\Support\Accounting\AccountingException;
use App\Support\Accounting\Deferrals;
use App\Support\Audit\Audit;
use App\Support\Finance\Reminders;
use App\Support\Mail\Composer;
use App\Support\Mail\Routing;
use Illuminate\Support\Facades\DB;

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
                $way = $recipient->postal_mail && $recipient->getAttribute('anonymised_at') === null ? 'letter' : ($recipient->primaryEmail() !== null ? 'mail' : null);
                if ($way !== null) {
                    $notices[] = ['participation' => $participation, 'person' => $person, 'recipient' => $recipient, 'way' => $way];
                }
            }
        }

        return $notices;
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
     * the people registered get the notice "Event cancelled" (queued in the same transaction: all or nothing).
     *
     * @param  list<string>  $intoResult
     * @return array{event: Event, held: bool, booking: JournalEntry|null, mails: int, letters: int}
     */
    public function cancel(Event $event, array $intoResult = [], \DateTimeInterface|string|null $date = null, ?string $reason = null, ?Person $by = null, bool $notify = false): array
    {
        $intoResult = array_values(array_unique($intoResult));

        return DB::transaction(function () use ($event, $intoResult, $date, $reason, $by, $notify) {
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
            Audit::record('event.cancelled', $locked, null, ['deposits_into_result' => $intoResult, 'booking' => $booking?->number, 'mails' => $sent['mail'], 'letters' => $sent['letter']]);
            $event->setRawAttributes($locked->refresh()->getAttributes(), true);

            return ['event' => $event, 'held' => (bool) $event->deferrals_held, 'booking' => $booking, 'mails' => $sent['mail'], 'letters' => $sent['letter']];
        });
    }
}
