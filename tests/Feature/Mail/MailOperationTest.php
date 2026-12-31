<?php

namespace Tests\Feature\Mail;

use App\Filament\Pages\OrganisationSettingsPage;
use App\Filament\Resources\BadAddresses\Pages\ListBadAddresses;
use App\Filament\Resources\Mailings\Pages\ReviewMailing;
use App\Models\AuditEvent;
use App\Models\ContactPoint;
use App\Models\Mailing;
use App\Models\MailTemplate;
use App\Models\OutgoingMail;
use App\Models\Person;
use App\Models\Role;
use App\Support\Install\Defaults;
use App\Support\Mail\BadAddresses;
use App\Support\Mail\MailBody;
use App\Support\Mail\MailImages;
use App\Support\Mail\Mailings;
use App\Support\Mail\MailRetention;
use App\Support\Mail\Sender;
use App\Support\Organisation\Logo;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

/**
 * Bad addresses, images, review and pause of mailings, retention of the mail log.
 */
class MailOperationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app()->setLocale('en');
        app(Defaults::class)->install('en');
        $person = Person::factory()->create();
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $this->actingAs(self::loginAddress($person->id, 'admin@example.org'));
    }

    private function person(string $email): Person
    {
        $person = Person::factory()->create(['birth_date' => '1985-05-05']);
        $person->contactPoints()->create(['type' => 'email', 'value' => $email]);

        return $person;
    }

    private function mailing(Person ...$people): Mailing
    {
        $template = MailTemplate::query()->where('key', 'form_reminder')->firstOrFail();

        return Mailing::query()->create(['name' => 'News', 'mail_template_id' => $template->id, 'routing' => 'person', 'recipients' => ['person_ids' => array_map(fn (Person $p) => $p->id, $people)]]);
    }

    public function test_permanent_errors_are_recognised_and_temporary_ones_are_not(): void
    {
        $this->assertTrue(BadAddresses::permanent(new RuntimeException('Expected response code "250" but got code "550", with message "550 5.1.1 User unknown".')));
        $this->assertTrue(BadAddresses::permanent(new RuntimeException('550 No such user here')));
        $this->assertFalse(BadAddresses::permanent(new RuntimeException('450 4.2.0 Greylisted, try again')));
        $this->assertFalse(BadAddresses::permanent(new RuntimeException('550 5.7.1 Message rejected as spam')));
        $this->assertFalse(BadAddresses::permanent(new RuntimeException('Connection could not be established with host 10.5.1.1')));
        $this->assertTrue(BadAddresses::onlyDelayed('Delayed Mail', ''));
        $this->assertTrue(BadAddresses::onlyDelayed('Delivery Status Notification', "Action: delayed\nStatus: 4.4.1"));
        $this->assertFalse(BadAddresses::onlyDelayed('Undelivered Mail', "Action: failed\nStatus: 5.1.1"));
    }

    /** @return iterable<string, array{string, bool}> what mail servers answer => whether the recipient does not exist */
    public static function answers(): iterable
    {
        yield 'Postfix' => ['550 5.1.1 <kim@example.org>: Recipient address rejected: User unknown in virtual mailbox table', true];
        yield 'Postfix, its own mailbox' => ['unknown user: "kim"', true];
        yield 'Postfix, a domain with a typing error' => ['Host or domain name not found. Name service error for name=example.org type=AAAA: Host not found', true];
        yield 'Exim' => ['550 Unknown user', true];
        yield 'cPanel' => ['550 No Such User Here', true];
        yield 'Google' => ["550-5.1.1 The email account that you tried to reach does not exist. Please try\n550-5.1.1 double-checking the recipient's email address for typos or\n550 5.1.1 unnecessary spaces.", true];
        yield 'Google, no such domain' => ["553 5.1.2 We weren't able to find the recipient domain.", true];
        yield 'Exchange' => ['550 5.1.10 RESOLVER.ADR.RecipientNotFound; Recipient not found by SMTP address lookup', true];
        yield 'Microsoft 365' => ['550 5.4.1 Recipient address rejected: Access denied. AS(201806281)', true];
        yield 'Outlook.com' => ['550 5.5.0 Requested action not taken: mailbox unavailable (S2017062302) [mx1.prod.protection.outlook.com]', true];
        yield 'only a status' => ['5.1.1', true];

        yield 'Postfix: sender of somebody else' => ['553 5.7.1 <camp@example.org>: Sender address rejected: not owned by user kim@example.org', false];
        yield 'Postfix: sender without a mailbox' => ['550 5.1.0 <camp@example.org>: Sender address rejected: User unknown in virtual mailbox table', false];
        yield 'Postfix: sender without MX and A' => ['550 5.1.8 <camp@example.org>: Sender address rejected: Domain not found', false];
        yield 'Postfix: the mail server in between is gone' => ['Host or domain name not found. Name service error for name=relay.provider.example type=A: Host not found', false];
        yield 'Postfix: not sure' => ['450 4.1.1 <kim@example.org>: Recipient address rejected: unverified address: host mx.example.org said: 550 User unknown', false];
        yield 'Postgrey' => ['550 5.1.1 <kim@example.org>: Recipient address rejected: Greylisted', false];
        yield 'Exim: sender checked' => ["550-Verification failed for <camp@example.org>\n550-No Such User Here\n550 Sender verify failed", false];
        yield 'Exim: only the first lines' => ["550-Verification failed for <camp@example.org>\n550-Response: 550 Unknown user", false];
        yield 'GMX, web.de: sender without MX and A' => ["550-Requested action not taken: mailbox unavailable\n550 invalid DNS MX or A/AAAA resource record", false];
        yield 'IONOS: sender of another domain' => ["550-Requested action not taken: mailbox unavailable\n550 Sender address is not allowed.", false];
        yield 'for any reason' => ['550 Requested action not taken: mailbox unavailable', false];
        yield 'Exchange: sender filter' => ['554 5.1.0 Sender denied', false];
        yield 'Exchange: sender' => ['550 5.1.0 Invalid sender domain', false];
        yield 'without a reason' => ['550 5.1.0 Address rejected', false];
        yield 'Microsoft 365: DMARC' => ['550 5.7.509 Access denied, sending domain [example.org] does not pass DMARC verification and has a DMARC policy of reject.', false];
        yield 'Google: SPF' => ["550-5.7.27 This message was blocked because it didn't pass SPF authentication.", false];
        yield 'Google: neither SPF nor DKIM' => ['550-5.7.26 This email has been blocked because the sender is unauthenticated.', false];
        yield 'Google: too many mails to one person' => ['550 5.2.1 The user you are trying to contact is receiving email at a rate that prevents additional messages from being delivered.', false];
        yield 'all-inkl: spam' => ['550 5.7.1 Your email was rejected due to spam classification.', false];
        yield 'the name of the server' => ['550 5.7.25 The PTR record of your address was not found', false];
        yield 'the login of Kasmin' => ['535 5.7.8 Error: authentication failed: user unknown', false];
        yield 'full' => ['552 5.2.2 Mailbox full', false];
    }

    /** In doubt nobody is marked: a wrong mark keeps all mails from a person, and nobody notices. */
    #[DataProvider('answers')]
    public function test_only_a_recipient_that_does_not_exist_is_marked(string $answer, bool $unknown): void
    {
        $this->assertSame($unknown, BadAddresses::recipientUnknown($answer, 'kim@example.org'));
        $code = substr($answer, 0, 3);
        if (is_numeric($code)) {
            $this->assertSame($unknown, BadAddresses::permanent(new RuntimeException('Expected response code "250/251/252" but got code "'.$code.'", with message "'.$answer.'".')));
        }
    }

    public function test_bad_addresses_are_listed_left_out_and_cleared(): void
    {
        $bad = $this->person('bad@example.org');
        $good = $this->person('good@example.org');
        $mailing = $this->mailing($bad, $good);
        $mail = OutgoingMail::query()->create(['to_address' => 'bad@example.org', 'subject' => 'x', 'html' => 'x', 'text' => 'x', 'person_id' => $bad->id]);
        app(BadAddresses::class)->mark($mail, '550 User unknown');
        $point = ContactPoint::query()->where('value', 'bad@example.org')->firstOrFail();
        $this->assertNotNull($point->bounced_at);

        $plan = app(Mailings::class)->plan($mailing);
        $this->assertCount(1, $plan['mails']);
        $this->assertSame('bad_address', $plan['excluded'][0]['reason']);

        Livewire::test(ListBadAddresses::class)->assertOk()->assertSee('bad@example.org')->callTableAction('works', $point);
        $this->assertNull($point->fresh()?->bounced_at);

        app(BadAddresses::class)->mark($mail, 'again');
        $point = ContactPoint::query()->findOrFail($point->id);
        $point->update(['value' => 'new@example.org']);
        $this->assertNull($point->fresh()?->bounced_at, 'a new address is not bad');
    }

    /** Marks from before: the answer that was kept shows that nothing is wrong with the address. */
    public function test_addresses_marked_by_mistake_are_released_together(): void
    {
        $reasons = ['a@example.org' => 'Expected response code "250/251/252" but got code "553", with message "553 5.7.1 <camp@example.org>: Sender address rejected: not owned by user".',
            'b@example.org' => '550-Requested action not taken: mailbox unavailable 550 invalid DNS MX or A/AAAA resource record', 'gone@example.org' => '550 5.1.1 User unknown',
            'spam@example.org' => '550 5.1.1 <spam@example.org>: Recipient address rejected: User unknown', 'unclear@example.org' => '550 Requested action not taken: mailbox unavailable'];
        Livewire::test(ListBadAddresses::class)->assertActionHidden('wronglyMarked');
        foreach ($reasons as $address => $reason) {
            $this->person($address)->contactPoints()->update(['bounced_at' => now(), 'bounce_reason' => $reason]);
        }
        Livewire::test(ListBadAddresses::class)->assertActionVisible('wronglyMarked')->assertSee('Release 2 addresses marked by mistake')->callAction('wronglyMarked')->assertNotified('2 addresses released.')
            ->assertActionHidden('wronglyMarked');
        $this->assertSame(['gone@example.org', 'spam@example.org', 'unclear@example.org'], ContactPoint::query()->whereNotNull('bounced_at')->orderBy('value')->pluck('value')->all());
        $this->assertSame(2, AuditEvent::query()->where('action', 'mail.address_works')->count());
    }

    public function test_review_page_through_pause_and_resume(): void
    {
        $mailing = $this->mailing($this->person('a@example.org'), $this->person('b@example.org'));
        app(Mailings::class)->prepare($mailing);
        $page = Livewire::test(ReviewMailing::class, ['record' => $mailing->id])->assertOk()->assertSee('Mail 1 of 2')->assertSee('a@example.org')->call('go', 1)->assertSee('b@example.org')->call('go', 5)->assertSee('Mail 2 of 2');
        app(Mailings::class)->send($mailing->refresh());
        $page->call('pause');
        $this->assertSame(2, OutgoingMail::query()->where('status', 'paused')->count());
        $this->artisan('kasmin:mail:send');
        $this->assertSame('paused', $mailing->refresh()->status);
        $page->call('resume');
        $this->assertSame(2, OutgoingMail::query()->where('status', 'queued')->count());
        $page->call('cancel');
        $this->assertSame('cancelled', $mailing->refresh()->status);
        $page->call('resume')->assertForbidden();
    }

    public function test_editing_one_mail_keeps_the_layout(): void
    {
        $mailing = $this->mailing($this->person('a@example.org'));
        app(Mailings::class)->prepare($mailing);
        $mail = OutgoingMail::query()->sole();
        $new = MailBody::set($mail->html, '<p>Changed</p>');
        $this->assertStringContainsString('<!DOCTYPE html>', $new);
        $this->assertSame('<p>Changed</p>', MailBody::get($new));
        $this->assertStringContainsString('/mail/preferences/', $new);
    }

    public function test_images_and_the_logo_are_embedded_in_the_mail(): void
    {
        Storage::fake('local');
        $file = MailImages::store(UploadedFile::fake()->image('picture.png', 10, 10));
        $this->get(MailImages::url($file))->assertOk();
        $this->get('/mail-images/unknown.png')->assertNotFound();
        // The one logo of the organisation is in the head of every mail as well.
        $logo = str_repeat('a', 32).'.png';
        Storage::disk('local')->put(Logo::DIRECTORY.'/'.$logo, (string) UploadedFile::fake()->image('logo.png', 10, 10)->get());
        Settings::set(Logo::SETTING, Logo::DIRECTORY.'/'.$logo);
        $template = MailTemplate::query()->where('key', 'form_reminder')->firstOrFail();
        $template->update(['html' => $template->html.'<p><img src="'.MailImages::url($file).'" alt=""></p>']);
        app(Mailings::class)->prepare($this->mailing($this->person('a@example.org')));
        $mail = OutgoingMail::query()->sole();
        $this->assertStringContainsString('/mail-images/'.$file, $mail->html);
        $this->assertStringContainsString('/logo/'.$logo, $mail->html);
        $email = app(Sender::class)->build($mail, null);
        $this->assertStringContainsString('cid:'.$file, (string) $email->getHtmlBody());
        $this->assertStringContainsString('cid:'.$logo, (string) $email->getHtmlBody());
        $this->assertStringNotContainsString('/mail-images/', (string) $email->getHtmlBody());
        $this->assertStringNotContainsString('/logo/', (string) $email->getHtmlBody());
        $this->assertCount(2, $email->getAttachments());
    }

    public function test_the_logo_stays_when_the_settings_are_saved_again_and_can_be_replaced(): void
    {
        Storage::fake('local');
        $page = Livewire::test(OrganisationSettingsPage::class)->set('data.logo', UploadedFile::fake()->image('a.png', 40, 20))->call('save')->assertHasNoErrors();
        $first = (string) Settings::get(Logo::SETTING);
        $this->assertTrue(Logo::exists(basename($first)), 'stored as '.$first);
        $page->call('save')->assertHasNoErrors();
        $this->assertSame($first, Settings::get(Logo::SETTING), 'saved twice on the same page');
        Livewire::test(OrganisationSettingsPage::class)->call('save')->assertHasNoErrors();
        $this->assertSame($first, Settings::get(Logo::SETTING), 'opened and saved again');
        Livewire::test(OrganisationSettingsPage::class)->set('data.logo', [])->set('data.logo', UploadedFile::fake()->image('b.png', 40, 20))->call('save')->assertHasNoErrors();
        $second = (string) Settings::get(Logo::SETTING);
        $this->assertNotSame($first, $second, 'removed and uploaded again');
        $this->assertTrue(Logo::exists(basename($second)), 'replaced by '.$second);
        $this->assertFalse(Logo::exists(basename($first)), 'the logo before is deleted');
    }

    public function test_retention_of_the_mail_log(): void
    {
        $make = fn (string $status, ?array $attachments) => OutgoingMail::query()->create(['to_address' => 'a@example.org', 'subject' => 'x', 'html' => 'x', 'text' => 'x', 'status' => $status, 'attachments' => $attachments]);
        $make('sent', null);
        $make('sent', [['invoice_id' => 1]]);
        $make('queued', null);
        OutgoingMail::query()->update(['created_at' => now()->subYears(3)]);
        $this->assertSame(0, app(MailRetention::class)->run(), 'off by default');
        Settings::set('retention_mail_years', '2');
        $this->assertSame(1, app(MailRetention::class)->run());
        $this->assertSame(2, OutgoingMail::query()->count());
        OutgoingMail::query()->update(['created_at' => now()->subYears(8)]);
        $this->assertSame(1, app(MailRetention::class)->run());
        $this->assertSame('queued', OutgoingMail::query()->sole()->status);
    }
}
