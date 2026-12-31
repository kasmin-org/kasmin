<?php

namespace App\Support\Mail;

use App\Models\ContactPoint;
use App\Models\OutgoingMail;
use App\Support\Audit\Audit;
use App\Support\Mail\Direct\DirectDeliveryFailed;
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

    /** The server says that the address does not exist; everything else may be temporary and is tried again. */
    public static function permanent(Throwable $e): bool
    {
        if ($e instanceof DirectDeliveryFailed) {
            return $e->permanent();
        }
        $message = $e->getMessage();
        if (self::aboutSender($message)) {
            return false; // "Sender address rejected": nothing is wrong with the recipient
        }

        return preg_match('/(?<![\d.])5\.1\.(0|1|2|3|6|10)(?![\d.])/', $message) === 1
            || (preg_match('/\b(550|551|553)\b/', $message) === 1 && preg_match('/(user|recipient|mailbox|address|account)[^.]{0,40}(unknown|not found|does not exist|doesn\'t exist|unavailable|invalid|disabled|rejected)|no such (user|recipient|mailbox)|(unknown|invalid) (user|recipient|mailbox|address)/i', $message) === 1);
    }

    /** The server refuses the address of the sender: its domain has no mail server in the DNS, or the address does not exist or belong to the login. */
    public static function aboutSender(string $message): bool
    {
        return preg_match('/(?<![\d.])(?:[45]\.1\.[78]|[45]\.7\.27)(?![\d.])|\bsender (?:address|domain)?\s*(?:rejected|refused|verify failed|not found|does not exist|is invalid|invalid|unknown)|\bdomain of sender\b/i', $message) === 1;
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
