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
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\RawMessage;
use Tests\TestCase;

/**
 * Feedback round 02e, item 10: the mail account says how mails leave Kasmin. Only where Kasmin signs itself (an SMTP relay
 * without signature, direct delivery) the DKIM fields are shown, Kasmin signs, and the system status checks the record at
 * <selector>._domainkey.<domain> against the key. With the server of a provider (which signs itself) there are no DKIM
 * fields, no signature by Kasmin and no DKIM line; SPF and DMARC are checked in every mode.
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
        return MailAccount::query()->create(['name' => 'Standard', 'is_default' => true, 'delivery' => $delivery, 'smtp_host' => 'smtp.example.org', 'smtp_port' => 465, 'smtp_encryption' => 'ssl'] + $more);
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

    public function test_the_form_shows_dkim_only_where_kasmin_signs(): void
    {
        $this->actingAsAdministrator();
        $account = $this->account('smtp', ['dkim_selector' => 'provider1', 'dkim_domain' => 'example.org']);
        $page = Livewire::test(EditMailAccount::class, ['record' => $account->id])->fillForm(['from_name' => 'Example Camp', 'from_address' => 'office@example.org'])
            ->assertFormSet(['delivery' => 'smtp'])->assertFormFieldHidden('dkim_selector')->assertFormFieldHidden('dkim_domain')
            ->assertFormFieldVisible('smtp_host')->assertActionHidden('dkim')
            ->assertSee('Mail server of the provider (with login)')->assertSee('SMTP relay without signature');
        // Saved in provider mode, the hidden DKIM data of before stays as it is.
        $page->call('save')->assertHasNoFormErrors();
        $this->assertSame('provider1', $account->refresh()->dkim_selector);

        $page->fillForm(['delivery' => 'relay'])->assertFormFieldVisible('dkim_selector')->assertFormFieldVisible('smtp_host')
            ->fillForm(['delivery' => 'direct'])->assertFormFieldVisible('dkim_domain')->assertFormFieldHidden('smtp_host')
            ->fillForm(['delivery' => 'something'])->call('save')->assertHasFormErrors(['delivery']);
        $page->fillForm(['delivery' => 'relay', 'dkim_selector' => 'kasmin1'])->call('save')->assertHasNoFormErrors();
        $this->assertSame('relay', $account->refresh()->delivery);
        Livewire::test(EditMailAccount::class, ['record' => $account->id])->assertActionVisible('dkim')->callAction('dkim');
        $this->assertNotNull($account->refresh()->dkim_private_key);
        $this->assertSame('kasmin1', $account->refresh()->dkim_selector);
    }

    public function test_kasmin_signs_only_for_a_relay_and_direct_delivery(): void
    {
        /** @var ArrayObject<int, RawMessage> $sent */
        $sent = new ArrayObject;
        $sender = new class($sent) extends Sender
        {
            /** @param  ArrayObject<int, RawMessage>  $sent */
            public function __construct(private readonly ArrayObject $sent) {}

            public function transport(?MailAccount $account): TransportInterface
            {
                return new class($this->sent) implements TransportInterface
                {
                    /** @param  ArrayObject<int, RawMessage>  $sent */
                    public function __construct(private readonly ArrayObject $sent) {}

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
        $account = $this->account('smtp', ['dkim_selector' => 'kasmin1']);
        $account->generateDkimKey();
        $profile = SenderProfile::query()->create(['name' => 'Office', 'from_name' => 'Camp', 'from_address' => 'office@example.org', 'mail_account_id' => $account->id]);
        $mail = fn () => OutgoingMail::query()->create(['sender_profile_id' => $profile->id, 'to_address' => 'a@example.org', 'subject' => 'S', 'html' => '<p>x</p>', 'text' => 'x']);

        $this->assertTrue($sender->send($mail(), $account->fresh()));
        $this->assertStringNotContainsString('DKIM-Signature', (string) $sent[0]?->toString(), 'the provider signs, not Kasmin (a key of before is not used)');

        $account->forceFill(['delivery' => 'relay'])->save();
        $this->assertTrue($sender->send($mail(), $account->fresh()));
        $this->assertMatchesRegularExpression('/DKIM-Signature:.*d=example\.org;.*s=kasmin1;/s', (string) $sent[1]?->toString());
    }

    public function test_the_system_status_checks_dkim_only_where_kasmin_signs(): void
    {
        $records = ['example.org' => [['txt' => 'v=spf1 mx -all']], '_dmarc.example.org' => [['txt' => 'v=DMARC1; p=reject']]];

        // Provider: SPF and DMARC, no DKIM line – also with a selector and a key from before.
        $account = $this->account('smtp', ['dkim_selector' => 'kasmin1']);
        $record = $account->generateDkimKey();
        $checks = $this->dns($account, $records + ['kasmin1._domainkey.example.org' => [['txt' => 'v=DKIM1; p=other']]]);
        $this->assertSame(['SPF', 'DMARC'], array_keys($checks));
        $this->assertSame(['ok', 'ok'], array_column($checks, 'status'));

        // Relay: the record of exactly this selector, compared with the key.
        $account->forceFill(['delivery' => 'relay'])->save();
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
        $account->forceFill(['delivery' => 'direct', 'dkim_domain' => 'mail.example.org'])->save();
        $this->assertSame('error', $this->dns($account, $records + ['kasmin1._domainkey.example.org' => [['txt' => $record]]])['DKIM']['status']);
        $this->assertSame('ok', $this->dns($account, $records + ['kasmin1._domainkey.mail.example.org' => [['txt' => $record]]])['DKIM']['status']);

        // Kasmin is to sign, but there is no key yet.
        $account->forceFill(['dkim_private_key' => null])->save();
        $checks = $this->dns($account, $records);
        $this->assertSame('error', $checks['DKIM']['status']);
        $this->assertStringContainsString('no key has been generated', $checks['DKIM']['detail']);
    }

    public function test_the_system_page_shows_no_dkim_line_for_the_provider(): void
    {
        $this->actingAsAdministrator();
        $account = $this->account('smtp', ['dkim_selector' => 'kasmin1']);
        $account->generateDkimKey();
        SenderProfile::query()->create(['name' => 'Office', 'from_name' => 'Camp', 'from_address' => 'office@example.org', 'mail_account_id' => $account->id]);
        $this->app->instance(MailDns::class, new MailDns(fn () => []));

        $this->get('/admin/system')->assertOk()->assertSee('Mail server of the provider (with login)')->assertSee('SPF')
            ->assertDontSee('kasmin1._domainkey', false)->assertDontSeeText('No DKIM record');
        $account->forceFill(['delivery' => 'relay'])->save();
        $this->get('/admin/system')->assertOk()->assertSee('SMTP relay without signature')->assertSee('kasmin1._domainkey.example.org', false);
    }

    public function test_the_migration_maps_accounts_with_a_key_of_their_own_to_the_relay(): void
    {
        $withKey = $this->account('smtp', ['dkim_selector' => 'kasmin1']);
        $withKey->generateDkimKey();
        $selectorOnly = MailAccount::query()->create(['name' => 'Provider', 'delivery' => 'smtp', 'smtp_host' => 'smtp.example.org', 'dkim_selector' => 'provider1']);
        $direct = MailAccount::query()->create(['name' => 'Direct', 'delivery' => 'direct', 'smtp_host' => '']);
        $direct->generateDkimKey();

        $migration = require database_path('migrations/2028_01_05_000300_send_mail_through_a_relay_that_kasmin_signs.php');
        $migration->up();
        $migration->up(); // safe to run again

        $this->assertSame(['relay', 'smtp', 'direct'], DB::table('mail_accounts')->whereIn('id', [$withKey->id, $selectorOnly->id, $direct->id])->orderBy('id')->pluck('delivery')->all());
        $this->assertSame('provider1', $selectorOnly->refresh()->dkim_selector, 'kept, only no longer shown or used');
    }
}
