<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Support\Finance\Iban;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Carbon;

/**
 * An outgoing line of an imported bank statement (0.33): money that left a bank account. Matched, it confirms the
 * bookings that paid it (a payout of an expense claim, a payment of a supplier invoice, a refund, an advance, a typed
 * booking) – nothing is booked a second time. Not matched, it is booked by hand from the list or ignored.
 *
 * @property int $id
 * @property int|null $bank_import_id
 * @property int $account_id
 * @property Carbon $booked_on
 * @property int $amount_cents positive: what left the account
 * @property string|null $reference
 * @property string|null $name
 * @property string|null $iban encrypted
 * @property string $hash
 * @property string $status unmatched, suggested, matched, ignored
 * @property string|null $match auto, confirmed, manual, booked
 * @property bool $auto_match false after a reset: the line is only given suggestions, never matched by itself again
 * @property list<int>|null $suggestion ids of the suggested bookings
 * @property string|null $note
 * @property int|null $matched_by_id
 * @property Carbon|null $matched_at
 */
class OutgoingPayment extends Model
{
    use Auditable;

    public const STATUSES = ['unmatched', 'suggested', 'matched', 'ignored'];

    /** Lines still to look at. */
    public const OPEN = ['unmatched', 'suggested'];

    protected $guarded = ['id'];

    /** The IBAN of the payee is confidential: never in arrays, JSON or the audit log. */
    protected $hidden = ['iban'];

    protected function casts(): array
    {
        return ['booked_on' => 'date', 'iban' => 'encrypted', 'suggestion' => 'array', 'matched_at' => 'datetime', 'auto_match' => 'boolean'];
    }

    /** @return BelongsTo<Account, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    /** @return BelongsTo<BankImport, $this> */
    public function bankImport(): BelongsTo
    {
        return $this->belongsTo(BankImport::class);
    }

    /** @return BelongsToMany<JournalEntry, $this> the bookings this line confirms */
    public function entries(): BelongsToMany
    {
        return $this->belongsToMany(JournalEntry::class, 'outgoing_payment_entries');
    }

    public function maskedIban(): ?string
    {
        return Iban::mask($this->iban);
    }
}
