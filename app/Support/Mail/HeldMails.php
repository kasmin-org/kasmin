<?php

namespace App\Support\Mail;

use App\Filament\Resources\HeldMails\HeldMailResource;
use App\Models\ApiToken;
use App\Models\Invoice;
use App\Models\OutgoingMail;
use App\Models\Participation;
use App\Models\Person;
use App\Support\Api\ApiContext;
use App\Support\Audit\Audit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Mails that wait for an approval (N11, F43). Whatever a request with a token "Send mails only after approval" would send – an invoice,
 * a place offered, a confirmation, the mail of an automation it sets off – is held at the one place where every mail and letter comes
 * into being:
 *
 *   request with the token ─► mail or letter ─► held ─► Communication → Mails to approve ─┬─► approved: sent, or to print
 *                                                                                        └─► discarded: never sent
 *
 * Not held: mailings (they have an approval of their own), notifications to the team (they tell what happened), and the mails of
 * logins and confirmations, which never go through the mail log.
 */
final class HeldMails
{
    /** How many mails the current request holds, for its answer. */
    private static int $inRequest = 0;

    /** Called for every new entry of the mail log, before it is stored. */
    public static function hold(OutgoingMail $mail): void
    {
        $token = ApiContext::token();
        if ($token?->hold_mails === true && $mail->getAttribute('mailing_id') === null && $mail->getAttribute('kind') !== 'notification' && in_array($mail->status, ['queued', 'print'], true)) {
            $mail->status = 'held';
            $mail->held_by_token_id = $token->id;
        }
    }

    /** Tells the team when the first mail waits – not again for every further one. */
    public static function announce(OutgoingMail $mail): void
    {
        if ($mail->held_by_token_id === null || $mail->status !== 'held') {
            return;
        }
        self::$inRequest++;
        if (self::waiting()->count() === 1) {
            app(Notifier::class)->event('held_mails', (string) __('mail.held.notify', ['token' => $mail->heldBy->name ?? '']), HeldMailResource::getUrl());
        }
    }

    /** The number of mails held since the last call: what the answer of the request says. */
    public static function take(): int
    {
        $held = self::$inRequest;
        self::$inRequest = 0;

        return $held;
    }

    /** @return Builder<OutgoingMail> the mails and letters that wait, the oldest first */
    public static function waiting(): Builder
    {
        return self::onlyWaiting(OutgoingMail::query());
    }

    /**
     * Everything held that is not held with its mailing – also when the token was deleted meanwhile, so that no mail is forgotten.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $mails
     * @return Builder<TModel>
     */
    public static function onlyWaiting(Builder $mails): Builder
    {
        return $mails->where('status', 'held')->whereNull('mailing_id')->orderBy('id');
    }

    /** Whether there is anything to approve now or later: a token that holds mails, or a mail that waits. */
    public static function used(): bool
    {
        return ApiToken::query()->where('hold_mails', true)->whereNull('revoked_at')->exists() || self::waiting()->exists();
    }

    /** Sends a waiting mail, or puts a letter to print; false when somebody decided meanwhile. */
    public static function approve(OutgoingMail $mail): bool
    {
        return self::decide($mail, $mail->isLetter() ? 'print' : 'queued');
    }

    /** A waiting mail that is never sent. */
    public static function discard(OutgoingMail $mail): bool
    {
        return self::decide($mail, 'cancelled');
    }

    private static function decide(OutgoingMail $mail, string $status): bool
    {
        return DB::transaction(function () use ($mail, $status): bool {
            $fresh = self::waiting()->whereKey($mail->id)->lockForUpdate()->first();
            if ($fresh === null) {
                return false;
            }
            $fresh->forceFill(['status' => $status])->save();
            $meta = ['subject' => $fresh->subject, 'token' => $fresh->heldBy->name ?? null];
            $status === 'cancelled' ? Audit::record('mail.discarded', $fresh, null, $meta) : Audit::record('mail.approved', $fresh, null, $meta);

            return true;
        });
    }

    /**
     * What has changed since the mail was written, so that nobody approves one that is no longer right: the registrations it is
     * about, its invoices, and the address it goes to.
     *
     * @return list<string>
     */
    public static function changed(OutgoingMail $mail): array
    {
        $since = $mail->created_at;
        $notes = [];
        if ($mail->event_id !== null && $mail->person !== null) {
            $people = [$mail->person->id, ...$mail->person->wards()->pluck('people.id')->all()];
            foreach (Participation::query()->where('event_id', $mail->event_id)->whereIn('person_id', $people)->where('updated_at', '>', $since)->with('person')->get() as $participation) {
                $notes[] = (string) __('mail.held.registration_changed', ['name' => $participation->person?->fullName() ?? '', 'status' => __('events.status.'.$participation->status)]);
            }
        }
        $invoices = array_filter(array_column($mail->attachments ?? [], 'invoice_id'), is_int(...));
        // Paid (in part), cancelled or replaced by a corrected one: an open invoice that was only touched says nothing.
        foreach (Invoice::query()->whereKey($invoices)->whereNotIn('status', ['draft', 'issued'])->where('updated_at', '>', $since)->get() as $invoice) {
            $notes[] = (string) __('mail.held.invoice_changed', ['number' => $invoice->number, 'status' => __('finance.status.'.$invoice->status)]);
        }
        $recipient = $mail->person ?? $mail->organisation;
        $address = $recipient instanceof Person ? $recipient->primaryEmail() : $recipient?->email;
        if ($recipient !== null && ! $mail->isLetter() && Str::lower((string) $address) !== Str::lower($mail->to_address)) {
            $notes[] = filled($address) ? (string) __('mail.held.address_changed', ['address' => $address]) : (string) __('mail.held.address_gone');
        }

        return $notes;
    }
}
