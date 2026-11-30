<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Money handed to a person in advance (Vorschuss, E1d.3/E1f, R37): in cash or by transfer; settled with receipts, the
 * rest is given back – in one go or in parts – or written off as an expense with a reason.
 *
 * @property int $id
 * @property int $person_id
 * @property-read Person $person the person always exists (deleting is restricted)
 * @property int $amount_cents
 * @property Carbon $paid_on
 * @property int $account_id
 * @property string|null $purpose
 * @property int $returned_cents the sum of all returns
 * @property int $written_off_cents the rest booked as an expense at the settlement
 * @property string|null $write_off_reason
 * @property Carbon|null $settled_on
 * @property Carbon|null $cancelled_on handed out by mistake and cancelled (F7): closed, nothing open
 * @property int|null $created_by_id
 */
class Advance extends Model
{
    use Auditable;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['paid_on' => 'date', 'settled_on' => 'date', 'cancelled_on' => 'date', 'returned_cents' => 'integer', 'written_off_cents' => 'integer'];
    }

    /** @return BelongsTo<Person, $this> */
    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }

    /** @return BelongsTo<Account, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    /** @return HasMany<ExpenseClaim, $this> */
    public function claims(): HasMany
    {
        return $this->hasMany(ExpenseClaim::class);
    }

    /**
     * What the person still has to account for: handed out minus the receipts settled against it minus what came back
     * minus what was written off, plus what the organisation took over as an open expense when the receipts were more
     * (negative while that is not done yet).
     */
    public function openCents(): int
    {
        if ($this->cancelled_on !== null) {
            return 0; // cancelled (F7): the handing out is booked the other way round
        }
        $rest = (int) $this->claims()->where('advance_rest', true)->whereNot('status', 'rejected')->sum('amount_cents');

        // A new advance has the defaults of the columns only after it is read again.
        return $this->amount_cents - $this->receiptsCents() - (int) $this->getAttribute('returned_cents') - (int) $this->getAttribute('written_off_cents') + $rest;
    }

    /** The receipts approved against the advance. */
    public function receiptsCents(): int
    {
        return (int) $this->claims()->where('advance_rest', false)->where('status', 'settled')->sum('amount_cents');
    }

    /**
     * The returns of the person, oldest first: the bookings into a bank or cash account – without those cancelled (Q15)
     * and their counter-bookings.
     *
     * @return Collection<int, JournalEntry>
     */
    public function returns(): Collection
    {
        return JournalEntry::query()->where('kind', 'advance_return')->where('source_type', $this->getMorphClass())->where('source_id', $this->id)
            ->whereNull('reverses_id')->whereDoesntHave('reversal')->with('lines.account')->orderBy('date')->orderBy('id')->get();
    }

    /** The booking of the write-off at the settlement, while it is not cancelled (Q15). */
    public function writeOffEntry(): ?JournalEntry
    {
        return JournalEntry::query()->where('kind', 'write_off')->where('source_type', $this->getMorphClass())->where('source_id', $this->id)
            ->whereNull('reverses_id')->whereDoesntHave('reversal')->with('lines')->latest('id')->first();
    }

    public function isSettled(): bool
    {
        return $this->settled_on !== null;
    }
}
