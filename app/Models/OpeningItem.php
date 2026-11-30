<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A line of the start state of a document from before the start of the accounting (R21, R47, R36): how it would have
 * been booked when the opening was made. The lines on accounts kept per person (receivables, credits, unclear payments,
 * expenses to pay back) are in the opening booking; all lines of a document are what counts as already booked for it.
 *
 * @property int $id
 * @property string $source_type
 * @property int $source_id
 * @property int $account_id
 * @property int|null $person_id
 * @property int|null $organisation_id an organisation of the address book instead of a person (V11)
 * @property int|null $cost_center_id
 * @property int $cents debit positive, credit negative
 * @property string|null $text
 */
class OpeningItem extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['cents' => 'integer', 'source_id' => 'integer', 'account_id' => 'integer', 'person_id' => 'integer', 'organisation_id' => 'integer', 'cost_center_id' => 'integer'];
    }

    /** @return BelongsTo<Account, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    /** @return BelongsTo<Person, $this> */
    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }
}
