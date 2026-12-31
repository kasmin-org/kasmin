<?php

namespace App\Support\Mail;

use App\Models\MailAccount;
use App\Models\OutgoingMail;
use DirectoryTree\ImapEngine\Mailbox;
use DirectoryTree\ImapEngine\MailboxInterface;
use DirectoryTree\ImapEngine\MessageInterface;
use Illuminate\Support\Str;
use Throwable;

/**
 * Finds out which mails could not be delivered, from the notices of mail servers in the mailbox of a "send and receive"
 * account (IMAP). Kasmin stores nothing of the mailbox: it looks at the sender and the subject of new messages and loads only
 * the notices. Replies and everything else stay in the mailbox, unread by Kasmin.
 *
 * A notice is evaluated once: the mail it is about is "bounced" afterwards (sending it again makes a new entry of the mail log).
 */
class Inbox
{
    /**
     * Looks through the messages since the last check (IMAP knows only whole days: those of the day are looked at again).
     *
     * @return int the mails newly found undeliverable
     */
    public function fetch(MailAccount $account, ?MailboxInterface $mailbox = null): int
    {
        if (! $account->canReceive()) {
            return 0;
        }
        $inbox = ($mailbox ?? new Mailbox([
            'host' => $account->imap_host, 'port' => $account->imap_port ?? 993, 'encryption' => 'ssl',
            'username' => $account->imap_username, 'password' => $account->imap_password, 'validate_cert' => true,
        ]))->inbox();
        $query = $inbox->messages()->withHeaders();
        $query->since($account->last_imap_check_at ?? now()->subDays(2));
        $bounced = 0;
        foreach ($query->get() as $message) {
            try {
                if (self::isNotice($message) && ($notice = $inbox->messages()->withHeaders()->withBody()->find($message->uid())) !== null && $this->handle($notice)) {
                    $bounced++;
                }
            } catch (Throwable) {
                // One unreadable message must not stop the others.
            }
        }
        $account->forceFill(['last_imap_check_at' => now()])->save();

        return $bounced;
    }

    /** Whether a mail server wrote the message, by its sender or subject. */
    private static function isNotice(MessageInterface $message): bool
    {
        return preg_match('/^(mailer-daemon|postmaster)@/i', (string) $message->from()?->email()) === 1
            || preg_match('/(undeliver|delivery status notification|returned mail|unzustellbar)/i', (string) $message->subject()) === 1;
    }

    /** Marks the mail the notice is about, and its address when that does not exist; false for a delay, an unknown mail and one that is marked already. */
    private function handle(MessageInterface $notice): bool
    {
        $raw = (string) $notice;
        $mail = $this->mailOf($notice, $raw);
        if ($mail === null || $mail->status === 'bounced' || BadAddresses::onlyDelayed((string) $notice->subject(), $raw)) {
            return false;
        }
        $reason = BadAddresses::reason($raw);
        $mail->forceFill(['status' => 'bounced', 'last_error' => $reason])->save();
        if (BadAddresses::recipientUnknown($reason, $mail->to_address)) {
            app(BadAddresses::class)->mark($mail, $reason);
        }
        app(Notifier::class)->event('bounces', __('mail.notify_bounce', ['to' => $mail->to_address]));

        return true;
    }

    /** The mail of Kasmin a notice answers (In-Reply-To), else the one whose message id it quotes. */
    private function mailOf(MessageInterface $notice, string $raw): ?OutgoingMail
    {
        $answered = trim((string) ($notice->inReplyTo()[0] ?? ''), '<>');
        $mail = $answered !== '' ? OutgoingMail::query()->where('message_id', $answered)->first() : null;
        if ($mail === null && preg_match_all('/\b([0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12})@/i', $raw, $ids) > 0) {
            $mail = OutgoingMail::query()->whereIn('uuid', array_unique(array_map(Str::lower(...), $ids[1])))->latest('id')->first();
        }

        return $mail;
    }
}
