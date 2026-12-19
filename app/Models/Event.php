<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\NormalisesEmails;
use App\Support\Accounting\Accounting;
use App\Support\Accounting\AccountingException;
use App\Support\Accounting\Deferrals;
use App\Support\Events\EventStatus;
use App\Support\Events\Organisers;
use App\Support\Lists\EventFolderJobs;
use App\Support\People\EventMemberships;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * @property int $id
 * @property string $public_id
 * @property string $title
 * @property Carbon $starts_at
 * @property Carbon $ends_at
 * @property string $status
 * @property bool $registration_binding
 * @property Carbon|null $age_reference_date
 * @property Carbon|null $answers_until
 * @property int|null $forms_confirm_days
 * @property bool $is_template
 * @property bool $public_page
 * @property Carbon|null $announce_at
 * @property Carbon|null $registration_opens_at
 * @property Carbon|null $registration_closes_at
 * @property Carbon|null $status_checked_at
 * @property Carbon|null $created_at
 * @property string|null $image_path
 * @property int $cancellation_fee_cents
 * @property string|null $cancellation_text
 * @property int|null $bus_seats seats of the bus; null: no bus is booked (Bus)
 * @property string $sibling_mode
 * @property int $sibling_amount_cents
 * @property int|null $sibling_cap_position
 * @property int $sibling_min_children
 * @property list<int>|null $reminder_days_before
 * @property string $membership_fee included or extra: the fee of a membership for the duration of the event (V3)
 * @property bool $deferrals_held deposits for the event are not moved into its period by Kasmin (e.g. it is cancelled)
 * @property int|null $organiser_id the person who organises the event (V14)
 * @property int|null $recurrence_id the recurring dates the event is one of (V14)
 * @property Carbon|null $recurrence_date its day by the rule of the recurrence; stays when the date is moved
 */
class Event extends BaseModel
{
    use Auditable, HasUlids, NormalisesEmails;

    /** Folder of the images of events on the private disk; the public page serves only files of it. */
    public const IMAGE_DIRECTORY = 'event-images';

    /** cancelled (V14): the event does not take place; it stays in lists and calendars, marked as cancelled. */
    public const STATUSES = ['draft', 'announced', 'open', 'closed', 'running', 'finished', 'archived', 'cancelled'];

    protected $guarded = ['id', 'public_id'];

    /** Whether the end of the registration was entered in this change: then it stays as entered (closeWithStart()). */
    private bool $closingEntered = false;

    /** Defaults like in the database, also before the model is reloaded. */
    protected $attributes = ['status' => 'draft', 'is_template' => false, 'public_page' => false, 'registration_binding' => true, 'sibling_mode' => 'none', 'sibling_amount_cents' => 0, 'sibling_min_children' => 2, 'deferrals_held' => false, 'membership_fee' => 'included'];

    protected static function booted(): void
    {
        // Templates (ET01) are never shown or used as events.
        static::addGlobalScope('template', fn (Builder $query) => $query->where('events.is_template', static::class === EventTemplate::class));
        // Who is entered as organiser (V14): only itself, unless the person may edit all events.
        static::saving(fn (Event $event) => Organisers::guard($event));
        static::saving(fn (Event $event) => $event->closeWithStart());
        static::updating(function (Event $event) {
            // 105A (package 15): an event set back by hand from a status the status by date skips (finished, archived,
            // cancelled) to an active one counts as checked now – otherwise every date that passed meanwhile would act at the
            // next run of the cron job and override the status chosen (as Cancellation::reinstate() since 0.65.1).
            if ($event->isDirty('status') && ! $event->isDirty('status_checked_at')
                && in_array($event->getOriginal('status'), EventStatus::STOPPED, true) && ! in_array($event->status, EventStatus::STOPPED, true)) {
                $event->status_checked_at = now();
            }
        });
        // A deposit follows the event (0.33): moved to a period that has begun, it is moved into it; moved back into a later
        // one, the move is taken back. After the change is saved; a failure waits for the nightly run.
        // An event that bookings name stays (0.33): the deposits deferred for it and its statistics need it. So does one that
        // supplier invoices or expense claims name that are not booked yet (before the start of the accounting, while it is
        // switched off, a claim not decided): they book with it later.
        static::deleting(function (Event $event) {
            if (JournalLine::query()->where('event_id', $event->id)->exists()) {
                throw AccountingException::because('event_booked', ['event' => $event->title]);
            }
            if (self::namedByDocuments($event->id)) {
                throw AccountingException::because('event_documents', ['event' => $event->title]);
            }
            EventFolderJobs::deleting($event);
        });
        // The files of its event folders go at once with the event (review 0.49 / 9B), not at the next run of the cron job.
        static::deleted(fn (Event $event) => EventFolderJobs::deleted($event));
        static::updated(function (Event $event) {
            if ($event->wasChanged('starts_at') && ! $event->is_template) {
                DB::afterCommit(fn () => app(Deferrals::class)->safelyFor($event));
            }
        });
        // Cancelled (0.42, Q36): Kasmin holds its deposits (no longer moves them into the result of its period); taking place
        // after all takes the hold back. On a fresh model, so the changes of this save stay as they are for the other listeners.
        static::updated(function (Event $event) {
            if ($event->wasChanged('status') && ! $event->is_template && Accounting::used()
                && ($event->status === 'cancelled' || $event->getOriginal('status') === 'cancelled')) {
                $fresh = self::query()->find($event->id);
                $deferrals = app(Deferrals::class);
                if ($fresh !== null && ($event->status !== 'cancelled' || $deferrals->balances([$event->id])->isNotEmpty())) {
                    $deferrals->hold($fresh, $event->status === 'cancelled');
                    $event->setRawAttributes(['deferrals_held' => $fresh->deferrals_held] + $event->getAttributes());
                }
            }
        });
        // Memberships for the duration of the event move with it (V3).
        static::updated(function (Event $event) {
            if ($event->wasChanged(['starts_at', 'ends_at']) && ! $event->is_template) {
                app(EventMemberships::class)->moved($event);
            }
        });
    }

    public function setAttribute($key, $value)
    {
        $this->closingEntered = $this->closingEntered || $key === 'registration_closes_at';

        return parent::setAttribute($key, $value);
    }

    /**
     * The registration closes at the start unless another time is entered (41) – the same for the form, REST, MCP, copies, recurring
     * dates and events from templates:
     *
     *   no end                                                   ─► the start
     *   the end was the start, and only the start is moved       ─► the new start
     *   a template (it has no date yet, only distances of dates)  ─► an end that is the start is left empty
     */
    public function closeWithStart(): void
    {
        $closedWithStart = $this->getRawOriginal('starts_at') !== null && $this->getRawOriginal('starts_at') === $this->getRawOriginal('registration_closes_at');
        if ($this->is_template) {
            if ($this->registration_closes_at?->equalTo($this->starts_at) === true) {
                $this->registration_closes_at = null;
            }
        } elseif ($this->registration_closes_at === null || ($closedWithStart && ! $this->closingEntered)) {
            $this->registration_closes_at = $this->starts_at;
        }
        $this->closingEntered = false;
    }

    /** Whether people can still register after the event has begun: allowed (late registrations), but worth a warning. */
    public function closesAfterStart(): bool
    {
        return $this->registration_closes_at?->gt($this->starts_at) === true;
    }

    /** Whether bookings, supplier invoices or expense claims name the event: then it is archived, never deleted. */
    public static function namedByAccounting(int $id): bool
    {
        return JournalLine::query()->where('event_id', $id)->exists() || self::namedByDocuments($id);
    }

    private static function namedByDocuments(int $id): bool
    {
        return DB::table('supplier_invoices')->where('event_id', $id)->exists() || DB::table('expense_claims')->where('event_id', $id)->exists();
    }

    /** @return list<string> */
    public function uniqueIds(): array
    {
        return ['public_id'];
    }

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'ends_at' => 'datetime', 'registration_binding' => 'boolean', 'bus_seats' => 'integer', 'age_reference_date' => 'date', 'is_template' => 'boolean', 'public_page' => 'boolean', 'announce_at' => 'datetime', 'registration_opens_at' => 'datetime', 'registration_closes_at' => 'datetime', 'status_checked_at' => 'datetime', 'answers_until' => 'date', 'reminder_days_before' => 'array', 'deferrals_held' => 'boolean', 'recurrence_date' => 'date'];
    }

    /** @return BelongsTo<EventSeries, $this> */
    public function series(): BelongsTo
    {
        return $this->belongsTo(EventSeries::class, 'event_series_id');
    }

    /** @return BelongsTo<Person, $this> the person who organises the event (V14) */
    public function organiser(): BelongsTo
    {
        return $this->belongsTo(Person::class, 'organiser_id');
    }

    /** @return BelongsTo<EventRecurrence, $this> the recurring dates the event is one of (V14) */
    public function recurrence(): BelongsTo
    {
        return $this->belongsTo(EventRecurrence::class, 'recurrence_id');
    }

    /** @return HasMany<EventRole, $this> in their order (V4) */
    public function roles(): HasMany
    {
        return $this->hasMany(EventRole::class)->orderBy('sort')->orderBy('id');
    }

    /** @return HasMany<EventInstallment, $this> */
    public function installments(): HasMany
    {
        return $this->hasMany(EventInstallment::class)->orderBy('sort');
    }

    /** @return HasMany<Participation, $this> */
    public function participations(): HasMany
    {
        return $this->hasMany(Participation::class);
    }

    /** @return HasMany<EventPrice, $this> */
    public function prices(): HasMany
    {
        return $this->hasMany(EventPrice::class)->orderBy('sort')->orderBy('id');
    }

    /** @return HasMany<EventDocument, $this> */
    public function documents(): HasMany
    {
        return $this->hasMany(EventDocument::class)->orderBy('sort')->orderBy('id');
    }

    /**
     * The cost centre the event books on: the one of its series – there is no cost centre per event (0.33). Null: the
     * next rule applies (the account's standard cost centre, else the standard cost centre).
     */
    public function costCenterId(): ?int
    {
        $id = $this->series?->cost_center_id;

        return $id !== null ? (int) $id : null;
    }

    /** Date at which ages are calculated (EE04, default: event start). */
    public function ageReferenceDate(): Carbon
    {
        return $this->age_reference_date ?? $this->starts_at;
    }

    public function isOpenForRegistration(): bool
    {
        return $this->status === 'open';
    }

    /** Whether everybody who registers now goes to the waitlist, in every role people can register for themselves (EventRole::directLeft()). */
    public function waitlistOnly(): bool
    {
        $roles = $this->roles->where('registered_by', '!=', 'admin');

        return $roles->isNotEmpty() && $roles->every(fn (EventRole $role) => $role->directLeft() === 0);
    }

    /** @return list<string> */
    public function emailAttributes(): array
    {
        return ['contact_email'];
    }
}
