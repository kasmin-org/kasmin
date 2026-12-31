<?php

namespace App\Support\People;

use App\Models\ContactPoint;
use App\Models\Person;
use App\Support\Auth\Logins;
use App\Support\Input\EmailAddress;
use App\Support\Input\PhoneNumber;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * The contact data of a person: exactly one e-mail address and one mobile number, used for the login,
 * information and invoices. Special cases need no second address: invoices go to the paying person or the legal guardian,
 * a child gets its own address, further numbers are emergency contacts.
 *
 * Every way in writes through here – the person form, the portal, REST/MCP, the import, public forms – usually by setting
 * Person::$email / Person::$mobile and saving the person. The checks sit in the model ContactPoint, so they hold for all of
 * them: one person per e-mail address, a confirmed address only by the person or an administrator, no new address of
 * somebody with an administrative role by a token.
 */
final class ContactDetails
{
    /** Field outside => type of the contact point. */
    public const array TYPES = ['email' => 'email', 'mobile' => 'phone'];

    /**
     * The rules of a mobile number in a request or a form (PhoneNumber, the one rule for every telephone number), with the message at the field.
     *
     * @param  string|null  $stored  the number the person has already: never refused, whatever it looks like
     * @return list<mixed>
     */
    public static function mobileRules(?string $stored = null): array
    {
        return ['nullable', 'string', new PhoneNumber($stored)];
    }

    /** Sets (or with null/'' removes) the e-mail address or the mobile number of a saved person. */
    public static function set(Person $person, string $field, ?string $value): void
    {
        $type = self::TYPES[$field];
        $value = trim((string) $value);
        $value = $type === 'email' ? EmailAddress::normalise($value) : PhoneNumber::normalise($value);
        DB::transaction(function () use ($person, $type, $value): void {
            /** @var ContactPoint|null $point */
            $point = $person->contactPoints()->where('type', $type)->lockForUpdate()->first();
            if ($value === '') {
                $point?->delete();
            } elseif ($point === null) {
                $person->contactPoints()->create(['type' => $type, 'value' => $value]);
            } elseif ($point->value !== $value) {
                $point->update(['value' => $value]);
            }
        });
        $person->unsetRelation('contactPoints');
    }

    /**
     * The rule for the e-mail address in a form of the administration (and REST): not the address of another person, and a
     * confirmed address is changed or removed only by the person itself (portal) or by an administrator while its login is
     * locked – the same as ContactPoint checks, as a message at the field. Implicit: also an emptied field is checked.
     */
    public static function emailRule(?Person $person): ValidationRule
    {
        return new class($person) implements ValidationRule
        {
            public bool $implicit = true;

            public function __construct(private readonly ?Person $person) {}

            public function validate(string $attribute, mixed $value, Closure $fail): void
            {
                $value = EmailAddress::normalise(is_scalar($value) ? (string) $value : '');
                if ($value !== '' && Logins::takenByOther($value, $this->person?->id)) {
                    $fail(__('people.login.address_taken', ['address' => $value]));
                }
                $locked = ContactDetails::confirmedAddressLocked($this->person);
                if ($locked !== null && $locked !== $value) {
                    $fail(__('admin.person.confirmed_address_locked', ['address' => $locked]));
                }
            }
        };
    }

    /**
     * The confirmed address of the person if the logged-in person may not change it, else null. Nobody logged in (cron,
     * update) may; an administrator only while the login of the person is locked. The person itself neither: it changes its
     * address in the portal, where the new address is confirmed and the old one told (Addresses) – a session or a token
     * of the person in wrong hands must not move the login to another mailbox without either.
     */
    public static function confirmedAddressLocked(?Person $person): ?string
    {
        $user = Auth::user();
        if ($person === null || ! $person->exists || ! $user instanceof Person) {
            return null;
        }
        if ($user->isAdministrator() && $person->login_locked_at !== null) {
            return null;
        }
        $confirmed = $person->contactPoints()->where('type', 'email')->whereNotNull('verified_at')->value('value');

        return is_string($confirmed) ? $confirmed : null;
    }

    /**
     * Appends lines to the notes of the person (e.g. what a merge did not take over), with an empty line before.
     *
     * @param  list<string>  $lines
     */
    public static function note(Person $person, string $title, array $lines): void
    {
        if ($lines === []) {
            return;
        }
        $text = $title."\n".implode("\n", array_map(fn (string $line) => '- '.$line, $lines));
        $person->forceFill(['notes' => trim(($person->notes)."\n\n".$text)])->save();
    }
}
