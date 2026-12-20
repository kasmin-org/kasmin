<?php

namespace Tests\Feature\Mail;

use App\Filament\Resources\MailAccounts\Pages\EditMailAccount;
use App\Models\MailAccount;
use App\Models\OutgoingMail;
use App\Models\Person;
use App\Models\Role;
use App\Models\SenderProfile;
use App\Support\Install\Defaults;
use App\Support\Mail\MailDns;
use App\Support\Mail\Sender;
use ArrayObject;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Symfony\Component\Mailer\Transport\Smtp\Stream\SocketStream;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\Message;
use Symfony\Component\Mime\RawMessage;
use Tests\TestCase;

/**
 * The mail account says how mails leave Kasmin: through a mail server (of the provider or a relay, with or without login), or
 * directly to the mail servers of the recipients. Only in direct delivery the DKIM fields are shown and Kasmin signs – when a key
 * was generated; without one the mails go out unsigned and the system status warns. With a mail server there are no DKIM fields,
 * no signature by Kasmin and no DKIM line; SPF and DMARC are checked in both ways.
 */
class DkimSigningModesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app(Defaults::class)->install('en');
        app()->setLocale('en');
    }

    /** @param  array<string, mixed>  $more */
    private function account(string $delivery, array $more = []): MailAccount
    {
        return MailAccount::query()->create(['name' => 'Standard', 'delivery' => $delivery, 'smtp_host' => 'smtp.example.org', 'smtp_port' => 465, 'smtp_encryption' => 'ssl'] + $more);
    }

    private function actingAsAdministrator(): void
    {
        $person = Person::factory()->create();
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $this->actingAs(self::loginAddress($person->id, 'admin@example.org'))->withSession(['two_factor_passed' => true]);
    }

    /**
     * @param  array<string, list<array<string, mixed>>>  $records
     * @return array<string, array{record: string, status: string, found: ?string, suggestion: ?string, detail: string}>
     */
    private function dns(MailAccount $account, array $records): array
    {
        $report = (new MailDns(fn (string $name) => $records[$name] ?? []))->check('example.org', $account);

        return collect($report['checks'])->keyBy('record')->all();
    }

    public function test_the_form_offers_two_ways_and_shows_dkim_only_for_direct_delivery(): void
    {
        $this->actingAsAdministrator();
        $account = $this->account('smtp');
        $page = Livewire::test(EditMailAccount::class, ['record' => $account->id])->fillForm(['from_name' => 'Example Camp', 'from_address' => 'office@example.org'])
            ->assertFormSet(['delivery' => 'smtp'])->assertFormFieldHidden('dkim_selector')->assertFormFieldHidden('dkim_domain')
            ->assertFormFieldVisible('smtp_host')->assertActionHidden('dkim')
            ->assertSee('A relay without login')->assertSee('Leave empty if the mail server asks for no login')->assertDontSee('SMTP relay without signature');
        // A mail server needs no login: user name and password stay empty.
        $page->call('save')->assertHasNoFormErrors();
        $this->assertNull($account->refresh()->smtp_username);

        $page->fillForm(['delivery' => 'relay'])->call('save')->assertHasFormErrors(['delivery']);
        $page->fillForm(['delivery' => 'direct'])->assertFormFieldVisible('dkim_domain')->assertFormFieldVisible('dkim_selector')->assertFormFieldHidden('smtp_host')
            ->assertSee('without a DKIM key Kasmin still sends the mails, only unsigned')
            ->fillForm(['dkim_selector' => 'kasmin1'])->call('save')->assertHasNoFormErrors();
        $this->assertSame('direct', $account->refresh()->delivery);
        $this->assertNull($account->dkim_private_key, 'saved without a key: the signature is optional');
        Livewire::test(EditMailAccount::class, ['record' => $account->id])->assertActionVisible('dkim')->callAction('dkim');
        $this->assertNotNull($account->refresh()->dkim_private_key);
        $this->assertSame('kasmin1', $account->refresh()->dkim_selector);
    }

    public function test_a_mail_server_without_login_gets_no_login(): void
    {
        $transport = (new Sender)->transport($this->account('smtp'));
        $this->assertInstanceOf(EsmtpTransport::class, $transport);
        $this->assertSame('', $transport->getUsername());
        $this->assertSame('', $transport->getPassword());
        $this->assertTrue($transport->getStream() instanceof SocketStream && $transport->getStream()->isTLS(), 'the connection stays encrypted');
    }

    public function test_kasmin_signs_only_in_direct_delivery_and_only_with_a_key(): void
    {
        /** @var ArrayObject<int, RawMessage> $sent */
        $sent = new ArrayObject;
        $sender = new class($sent) extends Sender
        {
            /** @param  ArrayObject<int, RawMessage>  $sent */
            public function __construct(private readonly ArrayObject $sent) {}

            protected function sendDirect(Message $email, string $to): void
            {
                $this->sent->append($email);
            }

            public function transport(?MailAccount $account): TransportInterface
            {
                return new readonly class($this->sent) implements TransportInterface
                {
                    /** @param  ArrayObject<int, RawMessage>  $sent */
                    public function __construct(private ArrayObject $sent) {}

                    public function send(RawMessage $message, ?Envelope $envelope = null): ?SentMessage
                    {
                        $this->sent->append($message);

                        return null;
                    }

                    public function __toString(): string
                    {
                        return 'capture://';
                    }
                };
            }
        };
        $account = $this->account('direct', ['dkim_selector' => 'kasmin1']);
        $profile = SenderProfile::query()->create(['name' => 'Office', 'from_name' => 'Camp', 'from_address' => 'office@example.org', 'mail_account_id' => $account->id]);
        $mail = fn () => OutgoingMail::query()->create(['sender_profile_id' => $profile->id, 'to_address' => 'a@example.org', 'subject' => 'S', 'html' => '<p>x</p>', 'text' => 'x']);

        $first = $mail();
        $this->assertTrue($sender->send($first, $account->fresh()), 'direct delivery without a key sends all the same');
        $this->assertSame('sent', $first->refresh()->status);
        $this->assertStringNotContainsString('DKIM-Signature', (string) $sent[0]?->toString(), 'no key: unsigned');

        $account->generateDkimKey();
        $this->assertTrue($sender->send($mail(), $account->fresh()));
        $this->assertMatchesRegularExpression('/DKIM-Signature:.*d=example\.org;.*s=kasmin1;/s', (string) $sent[1]?->toString());

        $account->forceFill(['delivery' => 'smtp'])->save();
        $this->assertTrue($sender->send($mail(), $account->fresh()));
        $this->assertStringNotContainsString('DKIM-Signature', (string) $sent[2]?->toString(), 'a mail server signs or passes on, Kasmin never signs there');
    }

    public function test_the_system_status_checks_dkim_only_for_direct_delivery(): void
    {
        $records = ['example.org' => [['txt' => 'v=spf1 mx -all']], '_dmarc.example.org' => [['txt' => 'v=DMARC1; p=reject']]];

        // Mail server: SPF and DMARC, no DKIM line.
        $account = $this->account('smtp', ['dkim_selector' => 'kasmin1']);
        $record = $account->generateDkimKey();
        $checks = $this->dns($account, $records + ['kasmin1._domainkey.example.org' => [['txt' => 'v=DKIM1; p=other']]]);
        $this->assertSame(['SPF', 'DMARC'], array_keys($checks));
        $this->assertSame(['ok', 'ok'], array_column($checks, 'status'));

        // Direct delivery: the record of exactly this selector, compared with the key.
        $account->forceFill(['delivery' => 'direct'])->save();
        $checks = $this->dns($account, $records);
        $this->assertSame(['SPF', 'DKIM', 'DMARC'], array_keys($checks));
        $this->assertSame('error', $checks['DKIM']['status']);
        $this->assertSame('kasmin1._domainkey.example.org. TXT "'.$record.'"', $checks['DKIM']['suggestion']);
        $this->assertStringContainsString('No DKIM record at kasmin1._domainkey.example.org', $checks['DKIM']['detail']);

        $checks = $this->dns($account, $records + ['kasmin1._domainkey.example.org' => [['txt' => 'v=DKIM1; k=rsa; p=MIIBwrong']]]);
        $this->assertSame('error', $checks['DKIM']['status']);
        $this->assertStringContainsString('does not match the key', $checks['DKIM']['detail']);

        $split = ['entries' => str_split($record, 200)]; // long records come in parts of at most 255 characters
        $checks = $this->dns($account, $records + ['kasmin1._domainkey.example.org' => [$split]]);
        $this->assertSame('ok', $checks['DKIM']['status']);
        $this->assertNull($checks['DKIM']['suggestion']);

        // The DKIM domain of the account wins over the domain of the sender.
        $account->forceFill(['dkim_domain' => 'mail.example.org'])->save();
        $this->assertSame('error', $this->dns($account, $records + ['kasmin1._domainkey.example.org' => [['txt' => $record]]])['DKIM']['status']);
        $this->assertSame('ok', $this->dns($account, $records + ['kasmin1._domainkey.mail.example.org' => [['txt' => $record]]])['DKIM']['status']);

        // No key: allowed, the mails go out unsigned – a warning that says what follows from it.
        $account->forceFill(['dkim_private_key' => null])->save();
        $checks = $this->dns($account, $records);
        $this->assertSame('warning', $checks['DKIM']['status']);
        $this->assertStringContainsString('sends the mails unsigned, and many receivers then treat them as spam', $checks['DKIM']['detail']);
    }

    public function test_the_system_page_shows_no_dkim_line_for_a_mail_server(): void
    {
        $this->actingAsAdministrator();
        $account = $this->account('smtp', ['dkim_selector' => 'kasmin1']);
        $account->generateDkimKey();
        SenderProfile::query()->create(['name' => 'Office', 'from_name' => 'Camp', 'from_address' => 'office@example.org', 'mail_account_id' => $account->id]);
        $this->app->instance(MailDns::class, new MailDns(fn () => []));

        $this->get('/admin/system')->assertOk()->assertSee('(Standard, Mail server)')->assertSee('SPF')->assertDontSeeHtml('kasmin1._domainkey')->assertDontSeeText('No DKIM record');
        $account->forceFill(['delivery' => 'direct'])->save();
        $this->get('/admin/system')->assertOk()->assertSee('Directly to the mail servers of the recipients')->assertSeeHtml('kasmin1._domainkey.example.org');
    }
}
