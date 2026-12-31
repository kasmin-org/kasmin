<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Support\Accounting\FourEyes;
use App\Support\Auth\Logins;
use App\Support\Auth\Permissions;
use App\Support\Input\EmailAddress;
use App\Support\Input\PhoneNumber;
use App\Support\People\ContactDetails;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * The e-mail address or the mobile number of a person: every person has at most one of each (type
 * "email" or "phone", unique per person in the database). The e-mail address is used for everything – login, information,
 * invoices – and is the login of this one person only (App\Support\Auth\Logins); verified_at says since when it is
 * confirmed. People write them through Person::$email and Person::$mobile (App\Support\People\ContactDetails).
 *
 * @property string $type
 * @property string $value
 * @property Carbon|null $verified_at
 * @property Carbon|null $bounced_at
 * @property string|null $bounce_reason
 */
class ContactPoint extends BaseModel
{
    use Auditable;

    /** The kinds: the e-mail address and the mobile number ("phone" in the database, "mobile" everywhere outside). */
    public const array TYPES = ['email', 'phone'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['verified_at' => 'datetime', 'bounced_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::saving(function (ContactPoint $point) {
            // Only a new or changed address is normalised: an address the update left as it was, because in small letters
            // it would be the address of another person, stays so when its confirmation or a bounce is saved.
            if ($point->type === 'email' && $point->isDirty(['value', 'type'])) {
                $point->value = EmailAddress::normalise($point->value);
            }
            if ($point->type === 'phone' && $point->isDirty(['value', 'type'])) {
                $point->value = PhoneNumber::normalise($point->value);
            }
            if ($point->isDirty('value')) {
                $point->forceFill(['bounced_at' => null, 'bounce_reason' => null]);
                // A new address is not confirmed because the old one was (only a confirmation sets both at once).
                if ($point->exists && ! $point->isDirty('verified_at')) {
                    $point->forceFill(['verified_at' => null]);
                }
            }
            Permissions::guardContact($point);
            if ($point->type === 'email' && $point->isDirty(['value', 'person_id'])) {
                self::guardConfirmed($point);
                // An address is the login of one person only (0.34): who logs in with it is never a matter of chance.
                if (Logins::takenByOther($point->value, (int) $point->person_id, $point->exists ? (int) $point->getKey() : null)) {
                    throw ValidationException::withMessages(['email' => __('people.login.address_taken', ['address' => $point->value])]);
                }
                // A token (REST, MCP, an import through the API) never gives somebody with a role for the admin interface a
                // new login address: whoever reads that mailbox would get into the admin interface. Only the admin interface does.
                if (! Logins::tokenMayAdd((int) $point->person_id)) {
                    throw new AuthorizationException(__('people.login.admin_address_by_token'));
                }
            }
        });
        static::deleting(function (ContactPoint $point) {
            Permissions::guardContact($point, true);
            if ($point->type === 'email') {
                self::guardConfirmed($point);
            }
        });
        // The login address that comes or goes can change who approves expense claims, as a login did before 0.34.
        static::saved(fn (ContactPoint $point) => $point->type === 'email' ? FourEyes::checkAfterCommit() : null);
        static::deleted(fn (ContactPoint $point) => $point->type === 'email' ? FourEyes::checkAfterCommit() : null);
        // Links and codes sent to an address end when it is removed or changed: they open the person whose address it was.
        $endLinks = fn (ContactPoint $point, mixed $person, mixed $address) => $point->type === 'email' && is_string($address) && is_numeric($person)
            ? LoginToken::query()->where('person_id', (int) $person)->where('sent_to', EmailAddress::normalise($address))->delete() : null;
        static::updated(fn (ContactPoint $point) => $point->wasChanged(['value', 'person_id']) ? $endLinks($point, $point->getOriginal('person_id'), $point->getOriginal('value')) : null);
        static::deleted(fn (ContactPoint $point) => $endLinks($point, $point->person_id, $point->value));
    }

    /**
     * A confirmed address is the way into the person's login: the administration cannot replace or remove it – the person
     * changes it in the portal with a confirmation of the new address (App\Support\People\Addresses). Administrators can
     * while the login of the person is locked, e.g. after the mailbox was taken over. Without anybody logged in (the
     * cron job, an update), nothing is checked here.
     */
    private static function guardConfirmed(ContactPoint $point): void
    {
        $owner = $point->getOriginal('person_id');
        $person = $point->exists && $point->getOriginal('verified_at') !== null && is_numeric($owner) ? Person::query()->find((int) $owner) : null;
        if (ContactDetails::confirmedAddressLocked($person) !== null) {
            throw ValidationException::withMessages(['email' => __('admin.person.confirmed_address_locked', ['address' => (string) $point->getOriginal('value')])]);
        }
    }

    /** @return BelongsTo<Person, $this> */
    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }
}
