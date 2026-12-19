<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class BankImport extends BaseModel
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['mapping' => 'array'];
    }

    /** @return HasMany<Payment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /** @return HasMany<OutgoingPayment, $this> */
    public function outgoing(): HasMany
    {
        return $this->hasMany(OutgoingPayment::class);
    }
}
