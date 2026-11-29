<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Support\Accounting\FourEyes;
use App\Support\Auth\Logins;
use App\Support\Auth\Permissions;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * E-mail address or phone number of a person, with purposes (login, information, invoices, emergency). An e-mail address
 * with the purpose login is an address the person logs in with (App\Support\Auth\Logins); verified_at says since when
 * it is confirmed.
 *
 * @property string $type
 * @property string $value
 * @property list<string>|null $purposes
 * @property Carbon|null $bounced_at
 * @property string|null $bounce_reason
 */
class ContactPoint extends Model
{
    use Auditable;

    public const PURPOSES = ['login', 'information', 'invoices', 'emergency'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['purposes' => 'array', 'is_primary' => 'boolean', 'verified_at' => 'datetime', 'bounced_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::saving(function (ContactPoint $point) {
            if ($point->type === 'email') {
                $point->value = mb_strtolower(trim($point->value));
            }
            if ($point->isDirty('value')) {
                $point->forceFill(['bounced_at' => null, 'bounce_reason' => null]);
            }
            Permissions::guardContact($point);
            // An address is the login of one person only (0.34): who logs in with it is never a matter of chance.
            if ($point->type === 'email' && in_array('login', $point->purposes ?? [], true) && $point->isDirty(['value', 'purposes', 'person_id'])
                && Logins::takenByOther($point->value, (int) $point->person_id, $point->exists ? (int) $point->getKey() : null)) {
                throw ValidationException::withMessages(['value' => __('people.login.address_taken', ['address' => $point->value])]);
            }
        });
        static::deleting(fn (ContactPoint $point) => Permissions::guardContact($point, true));
        // A login address that comes or goes can change who approves expense claims (R34), as a login did before 0.34.
        $login = fn (ContactPoint $point) => $point->type === 'email' && (in_array('login', $point->purposes ?? [], true) || in_array('login', (array) json_decode((string) ($point->getRawOriginal('purposes') ?? '[]'), true), true));
        static::saved(fn (ContactPoint $point) => $login($point) ? FourEyes::checkAfterCommit() : null);
        static::deleted(fn (ContactPoint $point) => $login($point) ? FourEyes::checkAfterCommit() : null);
    }

    /** @return BelongsTo<Person, $this> */
    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }
}
