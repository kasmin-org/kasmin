<?php

namespace App\Support\Mail;

use App\Models\ContactPoint;
use App\Models\OutgoingMail;
use App\Support\Audit\Audit;
use App\Support\Mail\Direct\DirectDeliveryFailed;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Throwable;

/**
 * Addresses that cannot receive mails: marked after a permanent error or a bounce, until the address is
 * changed or somebody says that it works again.
 */
class BadAddresses
{
    public function mark(OutgoingMail $mail, string $reason): void
    {
        $points = ContactPoint::query()->where('type', 'email')->where('value', mb_strtolower($mail->to_address))->get();
        foreach ($points as $point) {
            // Without the model events: nobody changes a contact here, so the rights of the current user do not matter.
            ContactPoint::query()->whereKey($point->id)->update(['bounced_at' => now(), 'bounce_reason' => Str::limit($reason, 480)]);
            Audit::record('mail.bad_address', $point->person, null, ['address' => $mail->to_address], 'system');
        }
    }

    public function clear(ContactPoint $point): void
    {
        ContactPoint::query()->whereKey($point->id)->update(['bounced_at' => null, 'bounce_reason' => null]);
        Audit::record('mail.address_works', $point->person, null, ['address' => $point->value]);
    }

    /**
     * Marked although the answer that was kept speaks of the sender, SPF or spam. Until 0.66.2 Kasmin did that; since then such an answer marks nobody.
     *
     * @return Collection<int, ContactPoint>
     */
    public function wronglyMarked(): Collection
    {
        return ContactPoint::query()->where('type', 'email')->whereNotNull('bounced_at')->whereNotNull('bounce_reason')->with('person')->get()
            ->filter(self::isWronglyMarked(...))->values();
    }

    public static function isWronglyMarked(ContactPoint $point): bool
    {
        return $point->bounced_at !== null && self::aboutUs((string) $point->bounce_reason);
    }

    /** The server says that the address does not exist; everything else may be temporary and is tried again. */
    public static function permanent(Throwable $e): bool
    {
        if ($e instanceof DirectDeliveryFailed) {
            return $e->permanent();
        }

        return self::recipientUnknown($e->getMessage());
    }

    /**
     * Whether the answer of a mail server says clearly that the recipient does not exist. In doubt it does not: an address marked wrongly gets no mails
     * any more and nobody notices, one that is not marked only fails again. Many servers refuse the sender, a mail without SPF or spam with the
     * same words ("mailbox unavailable", "user unknown", 5.1.0) – whatever speaks of these says nothing about the recipient.
     *
     * @param  string  $to  the address the mail went to, to know its domain in the answer
     */
    public static function recipientUnknown(string $answer, string $to = ''): bool
    {
        if (self::aboutUs($answer) || preg_match('/greylist|temporar|try again|(?<![\d.])4\.\d{1,3}\.\d{1,3}(?!\.?\d)/i', $answer) === 1
            || (preg_match('/(?<![\d.])[45]\d\d(?![\d.])/', $answer, $code) === 1 && ((int) $code[0] < 500 || in_array($code[0], ['530', '534', '535', '538'], true)))) {
            return false; // the first code is the answer itself; 53x: the login of Kasmin
        }
        $domain = Str::afterLast($to, '@');

        return preg_match('/(?<![\d.])5\.1\.(1|2|3|6|10)(?!\.?\d)/', $answer) === 1
            || preg_match('/\b(user|recipient|mailbox|account|e-?mail address)\b[^.;:]{0,40}\b(unknown|not found|does not exist|doesn\'t exist|no longer exists)\b|\b(no such|unknown|invalid) (user|recipient|mailbox)\b/i', $answer) === 1
            // Microsoft 365 and Outlook.com for an address that does not exist.
            || preg_match('/\b5\.4\.1 recipient address rejected: access denied|\b5\.5\.0 requested action not taken: mailbox unavailable.*\boutlook\.com\b/is', $answer) === 1
            // Postfix; the name can also be that of a mail server in between, which is the same for all recipients.
            || ($domain !== '' && preg_match('/host or domain name not found\. name service error for name='.preg_quote($domain, '/').' /i', $answer) === 1);
    }

    /** The answer is about the sender, its records in the DNS or the mail itself, not about the recipient. */
    public static function aboutUs(string $answer): bool
    {
        $answer = (string) preg_replace('/[^\s<>:]+@[^\s<>:]+/', '', $answer); // an address may be called spam@…

        return preg_match('/\b(sender|mail from|from address|return-path|spf|dkim|dmarc|spam|blocked|block ?list(ed)?|black ?list(ed)?|reputation|policy|invalid dns mx|verif(y|ication) failed)\b|unauthenticated|not authenticated|(?<![\d.])5\.(1\.[78]|7\.\d{1,3})(?!\.?\d)/i', $answer) === 1;
    }

    /**
     * What the mail server answered, from its notice: the diagnostic line, else the answer with a 5xx code, else the status code.
     * Never the rest of the notice: it can quote the mail that was sent.
     */
    public static function reason(string $notice): string
    {
        foreach (['/^Diagnostic-Code:\s*(?:[\w-]+;)?\s*(\S.*(?:\r?\n[ \t]+\S.*)*)/mi', '/\b(5\d\d[ -]5\.\d{1,3}\.\d{1,3}\b.*)/', '/^Status:\s*(5\.\d{1,3}\.\d{1,3})/mi'] as $pattern) {
            if (preg_match($pattern, $notice, $match) === 1) {
                return Str::limit(trim((string) preg_replace('/\s+/', ' ', $match[1])), 300);
            }
        }

        return (string) __('mail.bounce_without_reason');
    }

    /** A notice that a mail is only late (4.x.x) is no bounce. */
    public static function onlyDelayed(string $subject, string $text): bool
    {
        return preg_match('/^Action:\s*delayed/mi', $text) === 1
            || (preg_match('/^Status:\s*4\./mi', $text) === 1 && preg_match('/^Status:\s*5\./mi', $text) !== 1)
            || preg_match('/(delayed|warning: could not send|verz(ö|oe)gert)/iu', $subject) === 1;
    }
}
