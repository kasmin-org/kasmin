<?php

namespace App\Support\Events;

use App\Models\Event;
use App\Models\JournalEntry;
use App\Models\Person;
use App\Support\Accounting\Accounting;
use App\Support\Accounting\AccountingException;
use App\Support\Accounting\Deferrals;
use App\Support\Audit\Audit;
use Illuminate\Support\Facades\DB;

/**
 * Cancelling an event (V14) and its deposits (0.42, Q36). The event gets the status "cancelled"; Kasmin holds what is
 * deferred for it (Event::booted: it is no longer moved into the result of the period of the event), and the deposits
 * ticked are booked into the result now – on their real account and cost centre, on the day given (e.g. a deposit for the
 * camp house that is lost). The others stay deferred and held, e.g. until the camp house pays them back. One transaction:
 * a deposit that cannot be booked (a day without an open period) leaves the event as it was.
 * "Take place after all" takes the hold back; what was booked into the result stays there.
 */
final class Cancellation
{
    public function __construct(private readonly Deferrals $deferrals) {}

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
     * Cancels the event; the deposits in $intoResult (keys) are booked into the result on $date with $reason.
     *
     * @param  list<string>  $intoResult
     * @return array{event: Event, held: bool, booking: JournalEntry|null}
     */
    public function cancel(Event $event, array $intoResult = [], \DateTimeInterface|string|null $date = null, ?string $reason = null, ?Person $by = null): array
    {
        $intoResult = array_values(array_unique($intoResult));

        return DB::transaction(function () use ($event, $intoResult, $date, $reason, $by) {
            $locked = Event::query()->whereKey($event->id)->lockForUpdate()->firstOrFail();
            if ($locked->status === 'cancelled') {
                throw AccountingException::because('event_cancelled_already', ['event' => $locked->title]);
            }
            $locked->update(['status' => 'cancelled']); // holds the deposits (Event::booted)
            $booking = null;
            if ($intoResult !== []) {
                $booking = $this->deferrals->writeOff($locked, $date, (string) $reason, $by, $intoResult);
            }
            Audit::record('event.cancelled', $locked, null, ['deposits_into_result' => $intoResult, 'booking' => $booking?->number]);
            $event->setRawAttributes($locked->refresh()->getAttributes(), true);

            return ['event' => $event, 'held' => (bool) $event->deferrals_held, 'booking' => $booking];
        });
    }
}
