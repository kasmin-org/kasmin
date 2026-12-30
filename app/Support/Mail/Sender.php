<?php

namespace App\Support\Mail;

use App\Models\EventDocument;
use App\Models\Invoice;
use App\Models\MailAccount;
use App\Models\MailTemplate;
use App\Models\OutgoingMail;
use App\Models\Person;
use App\Support\Audit\Audit;
use App\Support\Files\StoredFiles;
use App\Support\Finance\InvoicePdf;
use App\Support\Mail\Direct\DirectDelivery;
use App\Support\Mail\Direct\DirectDeliveryFailed;
use App\Support\Settings;
use App\Support\System\TimeBudget;
use DirectoryTree\ImapEngine\Mailbox;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\Mailer\Transport;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\RawMessage;
use Throwable;

/**
 * Processes the mail queue: rate limits per account, retries with backoff, IMAP copy of sent mails.
 * Called every minute by the scheduler (cron or web cron).
 */
class Sender
{
    public const MAX_ATTEMPTS = 5;

    /** A direct mail starts only while this many seconds are left, but never more than this share of the time of the run: many servers look through a mail for a while before they answer. */
    private const float DIRECT_SECONDS = 20.0;

    private const float DIRECT_SHARE = 0.6;

    /** A mail that is "being sent" for longer than this belongs to a run that was stopped; no run is that long. */
    private const int STUCK_MINUTES = 60;

    /** A mail whose server did not answer at its end has probably arrived: once more, after this long. */
    private const int UNSURE_MINUTES = 60;

    /** @var array<int, TransportInterface> */
    private array $transports = [];

    /**
     * Sends up to $limit queued mails within the time budget of one run (0.45): a mail with an invoice makes its PDF, and
     * 100 of them took longer than the 30 seconds of a web hoster. What is left waits for the next run of the cron job.
     *
     * @return array{sent: int, failed: int, deferred: int}
     */
    public function process(int $limit = 100): array
    {
        $result = ['sent' => 0, 'failed' => 0, 'deferred' => 0];
        $budget = new TimeBudget;
        self::failStuck();
        $mails = OutgoingMail::query()->where('status', 'queued')
            ->where(fn ($q) => $q->whereNull('send_after')->orWhere('send_after', '<=', now()))
            ->orderBy('id')->limit($limit)->get();
        $account = MailAccount::main(); // one account and one sender for all mails
        $needed = $account?->isDirect() === true ? min(self::DIRECT_SECONDS, $budget->remaining() * self::DIRECT_SHARE) : 0.0;

        foreach ($mails as $mail) {
            if ($result['sent'] + $result['failed'] > 0 && ($budget->over() || $budget->remaining() < $needed)) {
                break; // at least one mail per run
            }
            if (self::notSubscribedAnyMore($mail)) {
                continue;
            }
            if ($account !== null && ! $this->withinRateLimits($account)) {
                $result['deferred']++;

                continue;
            }
            if (! self::take($mail)) {
                continue;
            }
            $this->deliver($mail, $account) ? $result['sent']++ : $result['failed']++;
            gc_collect_cycles(); // the PDF of an invoice leaves cycles of objects behind: 100 of them took over 60 MB (0.45)
        }

        return $result;
    }

    /**
     * A newsletter waits in the queue (approval, a time, the rate limits): who unsubscribed meanwhile, or all when the
     * newsletter was switched off, does not get it – it is cancelled instead.
     */
    private static function notSubscribedAnyMore(OutgoingMail $mail): bool
    {
        if ($mail->kind !== 'newsletter') {
            return false;
        }
        $person = $mail->person_id !== null ? Person::query()->find($mail->person_id) : null;
        if (Newsletter::enabled() && $person !== null && $person->getAttribute('anonymised_at') === null && Newsletter::subscribed($person)) {
            return false;
        }
        $mail->forceFill(['status' => 'cancelled', 'last_error' => 'not subscribed to the newsletter (any more)'])->save();

        return true;
    }

    /**
     * Mails of a run that was stopped in the middle (by the hoster, a restart): nobody knows whether they went out, so they are not sent again by
     * themselves, but shown as failed with this reason; the mail log has a button to send them again.
     */
    private static function failStuck(): void
    {
        $stuck = OutgoingMail::query()->where('status', 'sending')->where('updated_at', '<', now()->subMinutes(self::STUCK_MINUTES))->orderBy('id')->limit(200)->get();
        foreach ($stuck as $mail) {
            $values = ['status' => 'failed', 'last_error' => (string) __('mail.stopped')];
            if (OutgoingMail::query()->whereKey($mail->id)->where('status', 'sending')->where('attempts', $mail->attempts)->update($values) === 1) {
                Audit::record('mail.failed', $mail, null, ['to' => $mail->to_address, 'error' => 'stopped while it was being sent'], 'system');
                app(Notifier::class)->event('bounces', __('mail.notify_unsure', ['to' => $mail->to_address]));
            }
        }
    }

    /** Sends one mail at once. False when it could not be sent – or when another sender has it already. */
    public function send(OutgoingMail $mail, ?MailAccount $account): bool
    {
        return self::take($mail) && $this->deliver($mail, $account);
    }

    /** Takes the mail for this sender: the cron job and a page that sends its mail itself after the answer may both have read it as waiting. */
    private static function take(OutgoingMail $mail): bool
    {
        $mine = ['status' => 'sending', 'attempts' => $mail->attempts + 1];
        if (OutgoingMail::query()->whereKey($mail->id)->where('status', $mail->status)->where('attempts', $mail->attempts)->update($mine) !== 1) {
            return false;
        }
        $mail->forceFill($mine)->syncOriginal();

        return true;
    }

    private function deliver(OutgoingMail $mail, ?MailAccount $account): bool
    {
        try {
            $email = $this->build($mail, $account);
            $sent = $this->transport($account)->send($email);
            $mail->forceFill(['status' => 'sent', 'sent_at' => now(), 'last_error' => null])->save();
            if ($account?->canReceive() && $account->imap_sent_folder) {
                $this->copyToImap($account, $sent?->getMessage() ?? $email, $mail); // as it went out, with its signature
            }

            return true;
        } catch (Throwable $e) {
            $bad = self::testAddress() === null && BadAddresses::permanent($e);
            $unsure = $e instanceof DirectDeliveryFailed && $e->kind === 'unsure';
            $final = $bad || $mail->attempts >= self::MAX_ATTEMPTS;
            if ($bad) {
                app(BadAddresses::class)->mark($mail, $e->getMessage());
            }
            $mail->forceFill([
                'status' => $final ? 'failed' : 'queued',
                'last_error' => Str::limit($e instanceof DirectDeliveryFailed ? $e->sentence().' ('.$e->getMessage().')' : $e->getMessage(), 1000),
                'send_after' => $final ? null : now()->addMinutes($unsure ? self::UNSURE_MINUTES : 2 ** $mail->attempts),
                'attempts' => $unsure ? max($mail->attempts, self::MAX_ATTEMPTS - 1) : $mail->attempts, // the next try is the last one
            ])->save();
            if ($final) {
                Audit::record('mail.failed', $mail, null, ['to' => $mail->to_address, 'error' => Str::limit($e->getMessage(), 200)], 'system');
                app(Notifier::class)->event('bounces', __($unsure ? 'mail.notify_unsure' : 'mail.notify_failed', ['to' => $mail->to_address]));
            }

            return false;
        }
    }

    /** The mail as it goes out: from the sender of the account (name, address, reply-to), else from the address of the configuration. */
    public function build(OutgoingMail $mail, ?MailAccount $account): Email
    {
        [$fromAddress, $fromName] = [(string) $account?->from_address, (string) $account?->from_name];
        $fromAddress = $fromAddress !== '' ? $fromAddress : (string) config('mail.from.address');
        $fromName = $fromName !== '' ? $fromName : (string) config('mail.from.name');
        $replyTo = (string) $account?->reply_to;
        $domain = Str::after($fromAddress, '@') ?: 'localhost';
        $content = MailLinks::resolve($mail);
        $email = (new Email)
            ->from(new Address($fromAddress, $fromName))
            ->to(new Address(self::testAddress() ?? $mail->to_address, (string) $mail->to_name))
            ->subject(self::testAddress() !== null ? '[TEST → '.$mail->to_address.'] '.$mail->subject : $mail->subject)
            ->text($content['text']);
        $email->html(MailImages::embed($email, $content['html']));
        if ($replyTo !== '') {
            $email->replyTo($replyTo);
        }
        foreach ($mail->attachments ?? [] as $attachment) {
            $file = isset($attachment['document_id']) ? $this->document((int) $attachment['document_id']) : $attachment;
            if (isset($file['file'])) {
                // A mail never goes out without a file that was promised – nor with a file that is not an attachment or a document
                // of an event (e.g. a backup named instead).
                $content = (StoredFiles::usable($file['file'], [Mailings::ATTACHMENTS, EventDocument::DIRECTORY]) ? Storage::disk('local')->get((string) $file['file']) : null)
                    ?? throw new MailException('Attachment missing: '.($file['name'] ?? ''));
                $email->attach($content, (string) ($file['name'] ?? basename((string) $file['file'])));
            }
            if (isset($attachment['invoice_id'])) {
                $invoice = Invoice::query()->whereKey((int) $attachment['invoice_id'])->first();
                if ($invoice !== null) {
                    $pdf = app(InvoicePdf::class);
                    $paid = (bool) ($attachment['paid'] ?? false);
                    // The invoice of a payment reminder has the template of reminders, when one is set.
                    $key = $mail->mail_template_id !== null ? MailTemplate::query()->whereKey($mail->mail_template_id)->value('key') : null;
                    $email->attach($pdf->render($invoice, $paid, is_string($key) ? $key : null), $pdf->fileName($invoice, $paid), 'application/pdf');
                }
            }
        }
        $messageId = $mail->message_id ?? $mail->uuid.'@'.$domain;
        $email->getHeaders()->addIdHeader('Message-ID', $messageId);
        $mail->forceFill(['message_id' => $messageId])->save();
        if (in_array($mail->kind, ['mailing', 'newsletter'], true)) {
            $prefs = $this->preferencesUrl($mail);
            if ($prefs !== null) {
                $email->getHeaders()->addTextHeader('List-Unsubscribe', '<'.$prefs.'>');
                $email->getHeaders()->addTextHeader('List-Unsubscribe-Post', 'List-Unsubscribe=One-Click');
            }
        }
        if ($mail->kind === 'notification') {
            $email->getHeaders()->addTextHeader('Auto-Submitted', 'auto-generated');
        }

        return $email;
    }

    /** Test mode: everything goes to this address. */
    public static function testAddress(): ?string
    {
        $address = trim((string) Settings::get('mail_test_address'));

        return $address === '' ? null : $address;
    }

    /** @return array{file: string, name: string} */
    private function document(int $id): array
    {
        $document = EventDocument::query()->find($id) ?? throw new MailException('Document missing');

        return ['file' => $document->path, 'name' => Str::slug($document->title).'.'.pathinfo($document->path, PATHINFO_EXTENSION)];
    }

    private function preferencesUrl(OutgoingMail $mail): ?string
    {
        // A newsletter: its own link, so that "unsubscribe" in the mail program ends just the newsletter.
        if ($mail->kind === 'newsletter' && preg_match('#https?://[^"\s]+/newsletter/unsubscribe/[^"\s]+#', $mail->html, $m) === 1) {
            return html_entity_decode($m[0]);
        }

        return preg_match('#https?://[^"\s]+/mail/preferences/[^"\s]+#', $mail->html, $m) ? html_entity_decode($m[0]) : null;
    }

    public function transport(?MailAccount $account): TransportInterface
    {
        if ($account === null) {
            return Mail::mailer()->getSymfonyTransport();
        }
        if ($account->isDirect()) {
            return $this->transports[$account->id] ??= DirectDelivery::transport($account);
        }

        return $this->transports[$account->id] ??= Transport::fromDsn(sprintf(
            '%s://%s:%s@%s:%d?%s', // STARTTLS without fallback to an unencrypted connection; "none" only where it was chosen
            MailEncryption::scheme($account->smtp_encryption),
            rawurlencode((string) $account->smtp_username),
            rawurlencode((string) $account->smtp_password),
            $account->smtp_host,
            $account->smtp_port,
            MailEncryption::query($account->smtp_encryption),
        ));
    }

    /**
     * Sends a test mail at once, from the sender of the account. Through a mail server it is the check of the installer, with its
     * time limits and with what is wrong in plain words; directly it goes the way of every other mail. As every mail, it goes to the test address while the mail test mode
     * is on, with the entered address in the subject.
     *
     * @return string the address the mail went to
     *
     * @throws SmtpCheckFailed|DirectDeliveryFailed
     */
    public function test(MailAccount $account, string $to): string
    {
        $from = filled($account->from_address) ? $account->from_address : config()->string('mail.from.address');
        [$subject, $text] = [(string) __('admin.mail.test_subject'), (string) __('admin.mail.test_text', ['name' => $account->name])];
        if (($testAddress = self::testAddress()) !== null) {
            [$to, $subject] = [$testAddress, '[TEST → '.$to.'] '.$subject];
        }
        if ($account->isDirect()) {
            $this->transport($account)->send((new Email)->from(new Address($from, (string) $account->from_name))->to($to)->subject($subject)->text($text));

            return $to;
        }
        app(SmtpCheck::class)->check(['host' => $account->smtp_host, 'port' => $account->smtp_port ?? MailEncryption::PORTS[MailEncryption::normal($account->smtp_encryption)],
            'encryption' => MailEncryption::normal($account->smtp_encryption), 'username' => $account->smtp_username, 'password' => $account->smtp_password, 'from_address' => $from, 'from_name' => null], $to, $subject, $text);

        return $to;
    }

    private function withinRateLimits(MailAccount $account): bool
    {
        $count = fn (int $minutes) => OutgoingMail::query()->where('status', 'sent')->where('sent_at', '>=', now()->subMinutes($minutes))->count();

        return ($account->rate_per_minute === null || $count(1) < $account->rate_per_minute)
            && ($account->rate_per_hour === null || $count(60) < $account->rate_per_hour)
            && ($account->rate_per_day === null || $count(1440) < $account->rate_per_day);
    }

    private function copyToImap(MailAccount $account, RawMessage $email, OutgoingMail $mail): void
    {
        try {
            $mailbox = new Mailbox([
                'host' => $account->imap_host, 'port' => $account->imap_port ?? 993, 'encryption' => 'ssl',
                'username' => $account->imap_username, 'password' => $account->imap_password, 'validate_cert' => true,
            ]);
            $mailbox->folders()->firstOrCreate((string) $account->imap_sent_folder)->messages()->append($email->toString(), ['\\Seen']);
            $mail->forceFill(['imap_copied_at' => now()])->save();
        } catch (Throwable $e) {
            $mail->forceFill(['last_error' => 'IMAP copy: '.Str::limit($e->getMessage(), 500)])->save();
        }
    }
}
