<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Carbon;

/**
 * A SEPA file Kasmin made (0.33): many banks show it on the statement as one line with its total, so the bank
 * reconciliation needs to know which payouts were in it.
 *
 * @property int $id
 * @property string $message_id
 * @property int $account_id
 * @property Carbon $execution_on
 * @property int $total_cents
 * @property int $count
 * @property string $kind expense_claims, supplier_invoices
 * @property int|null $created_by_id
 */
class TransferBatch extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['execution_on' => 'date'];
    }

    /** @return BelongsToMany<JournalEntry, $this> */
    public function entries(): BelongsToMany
    {
        return $this->belongsToMany(JournalEntry::class, 'transfer_batch_entries');
    }
}
