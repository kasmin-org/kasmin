<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A device (browser) on which a person stays logged in after a full portal login (02b): 30 days from its last use
 * (App\Support\Auth\RememberedDevices). Only the SHA-256 hash of the secret in the cookie is stored.
 *
 * @property int $id
 * @property int $person_id
 * @property string $token_hash
 * @property string|null $previous_hash
 * @property string|null $session_id
 * @property string|null $device
 * @property string|null $ip_address
 * @property Carbon|null $renewed_at
 * @property Carbon|null $last_used_at
 * @property Carbon|null $expires_at
 * @property Carbon|null $created_at
 */
class RememberedDevice extends Model
{
    protected $guarded = ['id'];

    protected $hidden = ['token_hash', 'previous_hash'];

    protected function casts(): array
    {
        return ['renewed_at' => 'datetime', 'last_used_at' => 'datetime', 'expires_at' => 'datetime'];
    }

    /** @return BelongsTo<Person, $this> */
    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }
}
