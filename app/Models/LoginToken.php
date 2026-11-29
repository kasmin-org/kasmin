<?php

namespace App\Models;

use App\Support\Auth\LegacyLogins;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One-time login link and code of a person. Only SHA-256 hashes are stored; sent_to is the address of a login mail,
 * which counts as confirmed after a login with it (App\Support\Auth\Logins).
 *
 * @property int $id
 * @property int $person_id
 * @property string $purpose
 * @property string $scope
 * @property string|null $sent_to
 * @property Carbon $expires_at
 * @property Carbon|null $used_at
 * @property int $failed_attempts
 * @property int|null $event_id
 * @property Carbon $created_at
 */
class LoginToken extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'used_at' => 'datetime'];
    }

    /** @return BelongsTo<Person, $this> */
    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }

    /** The person of the link, also while the upgrade to 0.34 is pending (old accounts, LegacyLogins). */
    public function owner(): ?Person
    {
        if (array_key_exists('user_id', $this->getAttributes())) {
            return LegacyLogins::personOf(is_numeric($this->getAttribute('user_id')) ? (int) $this->getAttribute('user_id') : null);
        }

        return $this->person;
    }

    public function isUsable(): bool
    {
        return $this->used_at === null && $this->expires_at->isFuture() && $this->failed_attempts < 5;
    }
}
