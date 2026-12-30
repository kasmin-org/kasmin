<?php

namespace App\Support\Mail;

use App\Models\MailAccount;
use App\Support\Dns\DnsName;
use App\Support\Dns\DnsResolver;
use App\Support\Language;
use App\Support\Mail\Direct\DirectDelivery;
use App\Support\Mail\Direct\DirectDeliveryFailed;
use App\Support\Mail\Direct\MailServers;
use App\Support\System\TimeBudget;
use Closure;
use DateTimeInterface;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Throwable;

use function Illuminate\Support\defer;

/**
 * Mails with a login or confirmation link, which are not in the mail queue because the link must not be readable in the database.
 *
 *   page ─► answer (always the same) ─► mail ─┬─► taken
 *                                             └─► "not now" ─► pending_mails (encrypted) ─► cron job, while the link is valid
 *
 * They go out after the answer: how long a mail server takes, or that there is no mail at all, must not show whether an address is known, and
 * nobody waits for a slow server. Many mail servers make a sender they do not know wait at first (greylisting), so a "not now" is tried again.
 */
final class PersonalMails
{
    /** Minutes until the next tries. */
    private const array NEXT = [3, 6, 12];

    /** Seconds for a mail to an address that anybody can type; a server that needs longer gets the mail from the cron job. */
    private const float SECONDS = 12.0;

    /** Request attribute: something still runs after the answer (SecurityHeaders). */
    public const string AFTER_ANSWER = 'kasmin_after_answer';

    /** @param  DateTimeInterface  $until  how long the link in the mail is valid */
    public static function afterAnswer(Mailable $mail, string $to, DateTimeInterface $until): void
    {
        $mail->to($to)->locale(Language::current());
        self::answerFirst(fn (): bool => self::send($mail, $to, $until));
    }

    /**
     * Does something after the answer. Where the answer must not show whether an address is known, everything that depends on it belongs in here, and
     * it is called for every address: also the headers of the answer are then the same.
     *
     * @param  (Closure(): mixed)|null  $work  null: nothing to do for this address
     */
    public static function answerFirst(?Closure $work): void
    {
        request()->attributes->set(self::AFTER_ANSWER, true);
        if ($work === null) {
            return;
        }
        defer(function () use ($work): void {
            try {
                $work();
            } catch (Throwable $e) {
                self::log($e);
            }
        })->always();
    }

    /**
     * At once, for a page that says what went wrong.
     *
     * @param  bool  $retry  when the server wants it later, the cron job sends it, and nothing is said here
     *
     * @throws TransportExceptionInterface
     */
    public static function now(Mailable $mail, string $to, DateTimeInterface $until, bool $retry = false): void
    {
        self::send($mail->to($to)->locale(Language::current()), $to, $until, retry: $retry);
    }

    /**
     * An address whose domain does not exist or takes no mails: said at the field, whether the address is known or not. Only in direct delivery,
     * where Kasmin has to look it up anyway.
     *
     * @throws ValidationException
     */
    public static function refuseUndeliverable(mixed $email): void
    {
        if (! is_string($email) || MailAccount::main()?->isDirect() !== true || Sender::testAddress() !== null) {
            return;
        }
        $domain = DnsName::ofAddress($email);
        $problem = $domain === null ? 'no_domain' : MailServers::of($domain, app(DnsResolver::class))->problem;
        if (in_array($problem, ['no_domain', 'no_mail'], true)) {
            throw ValidationException::withMessages(['email' => (new DirectDeliveryFailed($problem, '', $email))->sentence()]);
        }
    }

    /** The mails whose time has come (the cron job, before the queue: somebody waits for them). Returns how many went out. */
    public static function retry(TimeBudget $budget): int
    {
        if (! self::canWait()) {
            return 0;
        }
        DB::table('pending_mails')->where('until', '<=', now())->delete();
        $sent = 0;
        $most = $budget->remaining() / 2; // the other half is for the queue
        foreach (DB::table('pending_mails')->where('next_at', '<=', now())->oldest('next_at')->limit(20)->get() as $row) {
            // Taken by deleting it: of two runs one sends it, and one that is killed does not send it twice.
            if (DB::table('pending_mails')->where('id', $row->id)->delete() !== 1) {
                continue;
            }
            try {
                [$mail, $to] = self::open(is_string($row->mail) ? $row->mail : '');
                $sent += self::send($mail, $to, Carbon::parse(is_string($row->until) ? $row->until : 'now', 'UTC'), is_numeric($row->attempts) ? (int) $row->attempts : 0) ? 1 : 0;
            } catch (Throwable $e) {
                self::log($e);
            }
            if ($budget->remaining() < $most) {
                break;
            }
        }

        return $sent;
    }

    /** @param  int|null  $attempts  tries of the cron job before; null: the first try, for which PHP has little time */
    private static function send(Mailable $mail, string $to, DateTimeInterface $until, ?int $attempts = null, bool $retry = true): bool
    {
        $kept = clone $mail; // sending fills it in
        $tries = $attempts ?? 0;
        $key = hash('sha256', $mail::class.'|'.mb_strtolower($to));
        if ($attempts === null && self::canWait()) {
            DB::table('pending_mails')->where('key', $key)->delete(); // the code of an older mail would no longer work
        }
        $work = fn () => Mail::send($mail);
        try {
            $attempts === null ? DirectDelivery::within(self::SECONDS, $work) : $work();

            return true;
        } catch (TransportExceptionInterface $e) {
            $next = now()->addMinutes(self::NEXT[$tries] ?? 0);
            if (! $retry || ! self::temporary($e) || ! isset(self::NEXT[$tries]) || $next >= $until || ! self::canWait()) {
                throw $e;
            }
            DB::table('pending_mails')->insertOrIgnore(['key' => $key, 'mail' => Crypt::encryptString(serialize([$kept, $to])), 'attempts' => $tries + 1,
                'next_at' => $next, 'until' => Carbon::instance($until)->utc(), 'created_at' => now()]);

            return false;
        }
    }

    /**
     * Whether mails can wait for the cron job. After an update from 0.66 the table is only there once somebody has logged in and started the
     * upgrade of the database – and the mail for this login must go out before.
     */
    private static function canWait(): bool
    {
        return Schema::hasTable('pending_mails');
    }

    /** @return array{Mailable, string} */
    private static function open(string $encrypted): array
    {
        $data = unserialize(Crypt::decryptString($encrypted)); // written by Kasmin: the encryption shows that nobody changed it
        if (! is_array($data) || ! ($data[0] ?? null) instanceof Mailable || ! is_string($data[1] ?? null)) {
            throw new RuntimeException('A waiting mail cannot be read.');
        }

        return [$data[0], $data[1]];
    }

    /** The server said "later", or was not reached. Where it is not clear whether it has the mail, it is not sent again. */
    private static function temporary(TransportExceptionInterface $e): bool
    {
        return $e instanceof DirectDeliveryFailed ? $e->temporary()
            : ($e->getCode() >= 400 && $e->getCode() < 500) || str_starts_with($e->getMessage(), 'Connection could not be established');
    }

    private static function log(Throwable $e): void
    {
        report($e instanceof DirectDeliveryFailed || ! $e instanceof TransportExceptionInterface ? $e : new RuntimeException(DirectDeliveryFailed::clean($e->getMessage())));
    }
}
