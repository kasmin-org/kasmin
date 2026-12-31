<?php

namespace Tests\Feature\Mail;

use App\Models\AuditEvent;
use App\Models\ContactPoint;
use App\Models\MailAccount;
use App\Models\NotificationEvent;
use App\Models\OutgoingMail;
use App\Models\Person;
use App\Support\Install\Defaults;
use App\Support\Mail\BadAddresses;
use App\Support\Mail\Inbox;
use App\Support\Mail\Sender;
use App\Support\Schema\Tables;
use DirectoryTree\ImapEngine\Enums\ImapFetchIdentifier;
use DirectoryTree\ImapEngine\MessageInterface;
use DirectoryTree\ImapEngine\MessageQueryInterface;
use DirectoryTree\ImapEngine\Testing\FakeFolder;
use DirectoryTree\ImapEngine\Testing\FakeMailbox;
use DirectoryTree\ImapEngine\Testing\FakeMessage;
use DirectoryTree\ImapEngine\Testing\FakeMessageQuery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Undeliverable mails found by the notices of mail servers in the mailbox: each notice counts once, only the answer of the
 * server is kept, and nothing of any other message is loaded or stored.
 */
class InboxTest extends TestCase
{
    use RefreshDatabase;

    private MailAccount $account;

    /** @var list<int> the messages loaded with their text */
    private array $loaded = [];

    protected function setUp(): void
    {
        parent::setUp();
        app()->setLocale('en');
        app(Defaults::class)->install('en');
        $this->account = MailAccount::main() ?? MailAccount::query()->create(['name' => 'Office', 'smtp_host' => 'smtp.example.org']);
        $this->account->update(['imap_host' => 'imap.example.org', 'imap_username' => 'office']);
    }

    private function sent(string $to, string $subject = 'Invoice'): OutgoingMail
    {
        $person = Person::factory()->create();
        $person->contactPoints()->create(['type' => 'email', 'value' => $to]);
        $mail = OutgoingMail::query()->create(['to_address' => $to, 'subject' => $subject, 'html' => 'x', 'text' => 'x', 'person_id' => $person->id, 'status' => 'sent', 'sent_at' => now()]);
        $mail->forceFill(['message_id' => $mail->uuid.'@example.org'])->save();

        return $mail;
    }

    private static function message(string $text): string
    {
        return str_replace("\n", "\r\n", $text);
    }

    /** A notice of Postfix: an explanation, the status and the headers of the mail it is about. */
    private function notice(OutgoingMail $mail, string $action = 'failed', string $status = '5.1.1', string $subject = 'Undelivered Mail Returned to Sender', ?string $answer = null): string
    {
        $answer ??= "550 {$status} <{$mail->to_address}>: Recipient address\n    rejected: User unknown in virtual mailbox table";

        return self::message(<<<MAIL
            From: MAILER-DAEMON@mx.example.org (Mail Delivery System)
            To: office@example.org
            Subject: {$subject}
            Message-ID: <{$status}.{$mail->id}@mx.example.org>
            MIME-Version: 1.0
            Content-Type: multipart/report; report-type=delivery-status; boundary="b1"

            --b1
            Content-Type: text/plain; charset=us-ascii

            This is the mail system at host mx.example.org.

            --b1
            Content-Type: message/delivery-status

            Reporting-MTA: dns; mx.example.org

            Final-Recipient: rfc822; {$mail->to_address}
            Action: {$action}
            Status: {$status}
            Diagnostic-Code: smtp; {$answer}

            --b1
            Content-Type: text/rfc822-headers

            From: Office <office@example.org>
            Subject: Health form of Robin
            Message-ID:
             <{$mail->uuid}@example.org>

            --b1--
            MAIL);
    }

    /** @param  array<int, string>  $messages  by their number in the mailbox */
    private function fetch(array $messages): int
    {
        $fake = [];
        foreach ($messages as $uid => $contents) {
            $fake[] = new FakeMessage($uid, [], $contents);
        }
        $folder = new class('INBOX', [], $fake, function (int $uid): void {
            $this->loaded[] = $uid;
        }) extends FakeFolder
        {

            /**
             * @param  list<string>  $flags
             * @param  array<int, FakeMessage>  $messages
             */
            public function __construct(string $path, array $flags, array $messages, private readonly \Closure $loaded)
            {
                parent::__construct($path, $flags, $messages);
            }

            public function messages(): MessageQueryInterface
            {
                return new class($this, $this->loaded) extends FakeMessageQuery
                {
                    public function __construct(FakeFolder $folder, private readonly \Closure $loaded)
                    {
                        parent::__construct($folder);
                    }

                    public function find(int $id, ImapFetchIdentifier $identifier = ImapFetchIdentifier::Uid): ?MessageInterface
                    {
                        ($this->loaded)($id);

                        return parent::find($id, $identifier);
                    }
                };
            }
        };

        return app(Inbox::class)->fetch($this->account, new FakeMailbox([], [$folder]));
    }

    public function test_a_notice_marks_the_mail_and_its_address_once_with_the_answer_of_the_server_only(): void
    {
        $mail = $this->sent('gone@example.org');
        $other = $this->sent('fine@example.org');
        $this->assertSame(1, $this->fetch([7 => $this->notice($mail)]));
        $this->assertSame(['bounced', 'sent'], [$mail->refresh()->status, $other->refresh()->status]);
        $point = ContactPoint::query()->where('value', 'gone@example.org')->sole();
        $this->assertNotNull($point->bounced_at);
        $this->assertSame('550 5.1.1 <gone@example.org>: Recipient address rejected: User unknown in virtual mailbox table', $point->bounce_reason);
        $this->assertNull(ContactPoint::query()->where('value', 'fine@example.org')->sole()->bounced_at);
        $this->assertSame(1, NotificationEvent::query()->where('topic', 'bounces')->count());
        $this->assertNotNull($this->account->refresh()->last_imap_check_at);

        // Somebody says that the address works again; the same notice is still in the mailbox and changes nothing any more.
        app(BadAddresses::class)->clear($point);
        $this->assertSame(0, $this->fetch([7 => $this->notice($mail)]));
        $this->assertNull($point->refresh()->bounced_at);
        $this->assertSame([1, 1], [NotificationEvent::query()->where('topic', 'bounces')->count(), AuditEvent::query()->where('action', 'mail.bad_address')->count()]);
    }

    public function test_a_notice_that_names_the_mail_in_its_headers_only(): void
    {
        $mail = $this->sent('gone@example.org');
        $this->assertSame(1, $this->fetch([3 => self::message(<<<MAIL
            From: Microsoft Outlook <exchange329e71ec88ae4615@example.com>
            To: office@example.org
            Subject: Unzustellbar: Invoice
            In-Reply-To: <{$mail->message_id}>
            Content-Type: text/plain

            gone@example.org wurde nicht gefunden.
            Remote server returned '550 5.4.1 Recipient address rejected: Access denied.'
            MAIL)]));
        $this->assertSame('bounced', $mail->refresh()->status);
        $this->assertSame("550 5.4.1 Recipient address rejected: Access denied.'", ContactPoint::query()->where('value', 'gone@example.org')->value('bounce_reason'));
    }

    /** The own mail server took the mail and the one of the recipient refused the sender: that says nothing about the recipients. */
    public function test_a_notice_about_the_sender_marks_no_recipient(): void
    {
        $notices = $mails = [];
        foreach (['550 5.1.8 <office@example.org>: Sender address rejected: Domain not found', '550-5.7.26 This email has been blocked because the sender is unauthenticated.',
            "550-Requested action not taken: mailbox unavailable\n 550 invalid DNS MX or A/AAAA resource record", '550 5.7.1 Message rejected as spam', '550 Requested action not taken: mailbox unavailable'] as $i => $answer) {
            $mails[$i] = $this->sent('p'.$i.'@example.org');
            $notices[$i + 1] = $this->notice($mails[$i], status: '5.0.0', answer: $answer);
        }
        $this->assertSame(5, $this->fetch($notices));
        foreach ($mails as $mail) {
            $this->assertSame('bounced', $mail->refresh()->status, 'it did not arrive all the same');
        }
        $this->assertSame('550-Requested action not taken: mailbox unavailable 550 invalid DNS MX or A/AAAA resource record', $mails[2]->last_error, 'the mail log says why');
        $this->assertSame(0, ContactPoint::query()->whereNotNull('bounced_at')->count());
        $this->assertSame(5, NotificationEvent::query()->where('topic', 'bounces')->count());
    }

    public function test_a_delay_an_unknown_mail_and_a_broken_message_change_nothing(): void
    {
        $mail = $this->sent('slow@example.org');
        $foreign = new OutgoingMail(['to_address' => 'x@example.org']);
        $foreign->forceFill(['id' => 99, 'uuid' => '00000000-0000-4000-8000-000000000000']);
        $this->assertSame(0, $this->fetch([
            1 => $this->notice($mail, 'delayed', '4.4.1', 'Delayed Mail (still being retried)'), 2 => $this->notice($mail, 'delayed', '4.4.1'),
            3 => $this->notice($foreign), 4 => '', 5 => 'From: postmaster@example.org',
        ]));
        $this->assertSame('sent', $mail->refresh()->status);
        $this->assertSame(0, ContactPoint::query()->whereNotNull('bounced_at')->count());
    }

    public function test_replies_are_neither_loaded_nor_stored(): void
    {
        $mail = $this->sent('alex@example.org', 'Health form');
        $reply = self::message(<<<MAIL
            From: Alex Ash <alex@example.org>
            To: office@example.org
            Subject: Re: Health form
            Message-ID: <reply-1@example.org>
            In-Reply-To: <{$mail->message_id}>
            Content-Type: text/plain

            Robin has a peanut allergy.
            MAIL);
        $this->assertSame(0, $this->fetch([1 => $reply, 2 => $this->notice($this->sent('gone@example.org'), 'delayed', '4.4.1')]));
        $this->assertSame([2], $this->loaded, 'only the text of the notice is loaded');
        $this->assertSame('sent', $mail->refresh()->status);
        foreach (Tables::own() as $table) {
            $rows = DB::table($table)->get()->toJson();
            $this->assertStringNotContainsString('peanut', $rows, $table);
            $this->assertStringNotContainsString('reply-1@example.org', $rows, $table);
        }
    }

    public function test_the_reason_is_the_answer_of_the_server_never_the_quoted_mail(): void
    {
        $this->assertSame('5.2.2', BadAddresses::reason("Final-Recipient: rfc822; a@example.org\r\nStatus: 5.2.2\r\n\r\nDear Alex, the health data"));
        $this->assertSame('The mail server sent the mail back without a reason.', BadAddresses::reason("Sorry, no mailbox.\r\n--- Below this line is a copy of the message.\r\nDear Alex, the health data"));
        $this->assertLessThanOrEqual(303, mb_strlen(BadAddresses::reason('Diagnostic-Code: smtp; '.str_repeat('550 ', 200))), 'never a long text');
    }

    public function test_an_account_without_imap_is_left_alone(): void
    {
        $this->account->update(['imap_host' => null]);
        $this->assertSame(0, app(Inbox::class)->fetch($this->account));
        $this->assertNull($this->account->refresh()->last_imap_check_at);
        $this->assertSame(0, Artisan::call('kasmin:mail:fetch'));
    }

    /** The message id that Kasmin gives its mails is the one a notice quotes. */
    public function test_the_message_id_of_a_sent_mail_has_the_number_a_notice_is_found_by(): void
    {
        config(['mail.default' => 'array']);
        $mail = OutgoingMail::query()->create(['to_address' => 'a@example.org', 'subject' => 'x', 'html' => 'x', 'text' => 'x']);
        app(Sender::class)->process();
        $this->assertStringStartsWith($mail->uuid.'@', (string) $mail->refresh()->message_id);
    }
}
