<?php

namespace App\Support\People;

use App\Mail\AddressChangedMail;
use App\Mail\ConfirmAddressMail;
use App\Models\ContactPoint;
use App\Models\EmailChange;
use App\Models\Person;
use App\Support\Accounting\FourEyes;
use App\Support\Audit\Audit;
use App\Support\Auth\Logins;
use App\Support\Input\EmailAddress;
use App\Support\Mail\MailLinks;
use App\Support\Mail\PersonalMails;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/**
 * People change their own e-mail address (The one address of the person). The new address counts after it was
 * confirmed; the old one is always told.
 */
class Addresses
{
    public const HOURS = 24;

    /** The answer is always the same: whether another person logs in with the address is not revealed. */
    public function request(Person $person, string $email): void
    {
        $email = EmailAddress::normalise($email);
        PersonalMails::refuseUndeliverable($email);
        PersonalMails::answerFirst(function () use ($person, $email): void {
            EmailChange::query()->where('person_id', $person->id)->delete();
            if (Logins::takenByOther($email, $person->id)) {
                return;
            }
            $token = Str::random(48);
            $current = $person->contactPoints()->where('type', 'email')->first();
            EmailChange::query()->create(['person_id' => $person->id, 'contact_point_id' => $current?->id, 'token_hash' => hash('sha256', $token), 'email' => $email, 'expires_at' => now()->addHours(self::HOURS)]);
            Audit::record('address.change_requested', $person);
            PersonalMails::afterAnswer(new ConfirmAddressMail($person->fullName(), MailLinks::route('address.confirm', $token), $current?->value, $email), $email, now()->addHours(self::HOURS));
        });
    }

    public function find(string $token): ?EmailChange
    {
        return EmailChange::query()->where('token_hash', hash('sha256', $token))->where('expires_at', '>', now())->with('person')->first();
    }

    /**
     * The link of the mail proves the new address: it replaces the one address of the person. Whoever opens the link may be
     * logged in as somebody else (or nobody), so the checks of the model for the administration do not apply here; the
     * address is checked for another person once more.
     */
    public function confirm(EmailChange $change): void
    {
        $person = $change->person;
        if ($person === null || Logins::takenByOther($change->email, $person->id)) {
            $change->delete();

            return;
        }
        $old = $person->contactPoints()->where('type', 'email')->value('value');
        DB::transaction(function () use ($change, $person, $old) {
            $point = $person->contactPoints()->where('type', 'email')->lockForUpdate()->first();
            if ($point === null) {
                ContactPoint::withoutEvents(fn () => $person->contactPoints()->create(['type' => 'email', 'value' => $change->email, 'verified_at' => now()]));
            } else {
                ContactPoint::query()->whereKey($point->id)->update(['value' => $change->email, 'verified_at' => now(), 'bounced_at' => null, 'bounce_reason' => null, 'updated_at' => now()]);
            }
            if (is_string($old) && $old !== $change->email) {
                $person->loginTokens()->delete(); // links sent to the old login address end
            }
            EmailChange::query()->where('person_id', $person->id)->delete();
            Audit::record('address.changed', $person, is_string($old) && $old !== $change->email ? ['email' => ['old' => $old, 'new' => $change->email]] : null, null, 'person', $person->id);
        });
        FourEyes::checkAfterCommit();
        if (is_string($old) && $old !== $change->email) {
            // The change is done: whatever happens to this mail must not make it look as if it were not.
            PersonalMails::afterAnswer(new AddressChangedMail($person->fullName()), $old, now()->addHours(self::HOURS));
        }
    }

    public function expire(): int
    {
        return EmailChange::query()->where('expires_at', '<', now())->delete();
    }
}
