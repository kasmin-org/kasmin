<?php

namespace Tests\Feature\Mail;

use App\Mail\AddressChangedMail;
use App\Mail\ConfirmAddressMail;
use App\Mail\ConfirmationCodeMail;
use App\Mail\ConfirmLoginAddressMail;
use App\Mail\ConfirmSignUpMail;
use App\Mail\ConfirmSubmissionMail;
use App\Mail\LoginLinkMail;
use App\Models\EmailChange;
use App\Models\MailAccount;
use App\Models\OutgoingMail;
use App\Models\Person;
use App\Models\Role;
use App\Support\Dns\DnsResolver;
use App\Support\Install\Defaults;
use App\Support\Mail\Direct\SmtpConnection;
use App\Support\Mail\Direct\SmtpConnector;
use App\Support\Mail\PersonalMails;
use App\Support\Mail\Sender;
use App\Support\Mail\TimedSmtpStream;
use App\Support\RuntimeSettings;
use App\Support\System\TimeBudget;
use ArrayObject;
use Closure;
use Filament\Notifications\Notification;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mime\RawMessage;
use Tests\Support\FakeDns;
use Tests\TestCase;

/** Mails with a login or confirmation link: after the answer, tried again when the server wants them later, and never readable in the database. */
class PersonalMailsTest extends TestCase
{
    use RefreshDatabase;

    /** @var ArrayObject<int, string> the mails the server took */
    private ArrayObject $taken;

    /** @var Closure(): void what the server does with a mail */
    private Closure $server;

    protected function setUp(): void
    {
        parent::setUp();
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        config(['app.url' => 'https://club.verein.example']);
        $this->taken = new ArrayObject;
        $this->server = fn () => null;
        $this->app->instance(DnsResolver::class, new FakeDns(['example.org' => ['MX' => ['10 mx.example.org']], 'mx.example.org' => ['A' => ['192.0.2.10']]]));
        $this->app->instance(SmtpConnector::class, new class($this->taken, fn () => ($this->server)()) extends SmtpConnector
        {
            /**
             * @param  ArrayObject<int, string>  $taken
             * @param  Closure(): void  $server
             */
            public function __construct(private readonly ArrayObject $taken, private readonly Closure $server)
            {
                parent::__construct();
            }

            public function open(string $host, string $address, string $name, float $connect, float $answer, float $total): SmtpConnection
            {
                return new class($this->taken, $this->server, $address, $name) extends SmtpConnection
                {
                    /**
                     * @param  ArrayObject<int, string>  $taken
                     * @param  Closure(): void  $server
                     */
                    public function __construct(private readonly ArrayObject $taken, private readonly Closure $server, string $address, string $name)
                    {
                        parent::__construct($address, 25, $name, new TimedSmtpStream(1, 1, 1));
                    }

                    public function start(): void {}

                    public function stop(): void {}

                    public function send(RawMessage $message, ?Envelope $envelope = null): ?SentMessage
                    {
                        ($this->server)();
                        $this->taken->append(quoted_printable_decode($message->toString()));

                        return null;
                    }
                };
            }
        });
    }

    private function direct(): MailAccount
    {
        $account = MailAccount::query()->create(['name' => 'Standard', 'delivery' => 'direct', 'from_address' => 'office@verein.example', 'from_name' => 'Club']);
        RuntimeSettings::apply();

        return $account;
    }

    private function later(): void
    {
        $this->server = fn () => throw new TransportException('Expected response code "250" but got code "450", with message "450 4.2.0 Greylisted".', 450);
    }

    private function cronJob(): void
    {
        $this->assertSame(0, Artisan::call('kasmin:mail:send'));
    }

    /** The time of the answer would show whether an address is known: the mail server may take seconds, an unknown address nothing. */
    public function test_the_answer_does_not_wait_for_the_mail(): void
    {
        Mail::fake();
        $before = [];
        Event::listen(RequestHandled::class, function () use (&$before): void {
            $before[] = Mail::sent(LoginLinkMail::class)->count() + Mail::sent(ConfirmSignUpMail::class)->count() + Mail::sent(ConfirmAddressMail::class)->count();
        });
        $person = self::loginAddress(Person::factory()->create(), 'kim@example.org');
        $form = '/f/'.$this->openSignUp()->slug;
        $known = $this->post('/login', ['email' => 'kim@example.org'])->assertRedirect('/login/code');
        $this->assertSame([0], $before);
        Mail::assertSent(LoginLinkMail::class, 1);
        $unknown = $this->post('/login', ['email' => 'stranger@example.org'])->assertRedirect('/login/code');
        $headers = fn (TestResponse $response): array => array_diff_key($response->headers->all(), ['set-cookie' => 0, 'date' => 0, 'x-ratelimit-remaining' => 0]);
        $this->assertSame([$known->baseResponse->getContent(), $headers($known)], [$unknown->baseResponse->getContent(), $headers($unknown)], 'nothing in the answer differs');
        $data = ['first_name' => 'Kim', 'last_name' => 'Example', 'privacy' => '1', 'age_confirmed' => '1'];
        $this->post($form, $data + ['email' => 'kim@example.org'])->assertRedirect('/login/code');
        $this->post($form, $data + ['email' => 'new@example.org'])->assertRedirect('/login/code');
        $this->actingAs($person)->post('/portal/profile/email', ['email' => 'other@example.org'])->assertRedirect();
        $this->assertSame([0, 1, 1, 2, 3], $before, 'each mail after its answer');
        Mail::assertSent(ConfirmAddressMail::class, 1);
        // A server that cannot finish the answer before (Apache with mod_php) tells the browser that it is complete.
        $this->assertSame([(string) strlen((string) $known->baseResponse->getContent()), 'close'], [$known->headers->get('Content-Length'), $known->headers->get('Connection')]);
    }

    /** After an update from 0.66 somebody has to log in to start the upgrade of the database: the table comes only with it. */
    public function test_a_login_mail_goes_out_before_the_upgrade_of_the_database(): void
    {
        $this->direct();
        self::loginAddress(Person::factory()->create(), 'kim@example.org');
        Schema::drop('pending_mails');
        $this->post('/login', ['email' => 'kim@example.org'])->assertRedirect('/login/code');
        $this->assertSame(1, $this->taken->count());
        $this->later();
        $this->travel(2)->minutes();
        $this->post('/login', ['email' => 'kim@example.org'])->assertRedirect('/login/code');
        $this->cronJob();
        $this->assertSame(1, $this->taken->count(), 'it cannot wait, and nothing breaks');
    }

    public function test_a_login_mail_the_server_wants_later_is_sent_again_while_its_link_is_valid(): void
    {
        $this->direct();
        $this->later();
        $person = self::loginAddress(Person::factory()->create(), 'kim@example.org');
        $this->post('/login', ['email' => 'kim@example.org'])->assertRedirect('/login/code')->assertSessionHas('status', __('auth_link.sent'));
        $this->get('/login/code')->assertSee('Look in the spam folder');
        $row = DB::table('pending_mails')->sole();
        $this->assertDoesNotMatchRegularExpression('~/login/|kim@|@example~i', (string) json_encode($row, JSON_UNESCAPED_SLASHES), 'neither the link nor the address can be read');
        $this->cronJob();
        $this->assertSame(1, DB::table('pending_mails')->count(), 'not at once');
        $this->travel(4)->minutes();
        $this->cronJob();
        $this->assertEquals(2, DB::table('pending_mails')->value('attempts'), 'still not taken');
        $this->travel(7)->minutes();
        $this->server = fn () => null;
        $this->cronJob();
        $this->assertSame([1, 0], [$this->taken->count(), DB::table('pending_mails')->count()]);
        $this->assertSame(1, preg_match('#https://club\.verein\.example(/login/link/\S+)#', (string) $this->taken[0], $link));
        $this->post($link[1] ?? '')->assertRedirect();
        $this->assertAuthenticatedAs($person);
    }

    public function test_it_ends_with_the_link_and_only_the_newest_mail_waits(): void
    {
        $this->direct();
        $this->later();
        self::loginAddress(Person::factory()->create(), 'kim@example.org');
        $this->post('/login', ['email' => 'kim@example.org']);
        $first = DB::table('pending_mails')->value('mail');
        $this->post('/login', ['email' => 'kim@example.org']);
        $this->assertNotSame($first, DB::table('pending_mails')->sole()->mail);
        foreach ([4, 7, 13] as $minutes) {
            $this->travel($minutes)->minutes();
            $this->cronJob();
        }
        $this->assertSame(0, DB::table('pending_mails')->count(), 'after some tries it ends');
        $this->post('/login', ['email' => 'kim@example.org']);
        $this->travel(31)->minutes();
        $this->server = fn () => null;
        $this->cronJob();
        $this->assertSame([0, 0], [$this->taken->count(), DB::table('pending_mails')->count()], 'no mail with a link that no longer works');
    }

    public function test_a_refusal_is_not_tried_again(): void
    {
        $this->direct();
        $this->server = fn () => throw new TransportException('Expected response code "250" but got code "550", with message "550 5.1.1 User unknown".', 550);
        self::loginAddress(Person::factory()->create(), 'kim@example.org');
        $this->post('/login', ['email' => 'kim@example.org'])->assertSessionHasNoErrors();
        $this->assertSame(0, DB::table('pending_mails')->count());
    }

    public function test_an_address_is_changed_also_when_the_old_one_gets_no_mail(): void
    {
        $this->direct();
        $person = self::loginAddress(Person::factory()->create(), 'old@nowhere.example');
        EmailChange::query()->create(['person_id' => $person->id, 'token_hash' => hash('sha256', 'token'), 'email' => 'new@example.org', 'expires_at' => now()->addHour()]);
        $this->post('/address/token')->assertOk()->assertSee(__('portal.address_confirmed'));
        $this->assertSame('new@example.org', $person->refresh()->loginEmail());
        Mail::fake();
        EmailChange::query()->create(['person_id' => $person->id, 'token_hash' => hash('sha256', 'token2'), 'email' => 'newer@example.org', 'expires_at' => now()->addHour()]);
        $this->post('/address/token2')->assertOk();
        Mail::assertSent(AddressChangedMail::class, fn (AddressChangedMail $mail): bool => $mail->hasTo('new@example.org'));
    }

    public function test_a_legal_guardian_reads_a_sentence_and_can_correct_the_address(): void
    {
        $this->direct();
        $guardian = self::loginAddress(Person::factory()->create(['birth_date' => now()->subYears(40)]), 'kim@example.org');
        $child = Person::factory()->create(['birth_date' => now()->subYears(16)]);
        $guardian->wards()->attach($child->id, ['starts_on' => now()->subYear()->toDateString()]);
        $child->contactPoints()->delete();
        $this->server = fn () => throw new TransportException('Expected response code "250" but got code "554", with message "554 5.7.1 <internal> blocked".', 554);
        $url = "/portal/children/{$child->public_id}/login";
        $this->actingAs($guardian)->post($url, ['email' => 'child@example.org'])->assertSessionHasErrors(['email' => 'The mail to child@example.org could not be sent.']);
        $this->assertSame(0, $child->contactPoints()->count(), 'nothing is stored');
        $this->later();
        $this->post($url, ['email' => 'child@example.org'])->assertSessionHasNoErrors()->assertSessionHas('status', __('portal.login_created'));
        $this->server = fn () => null;
        $this->travel(4)->minutes();
        $this->cronJob();
        $this->assertSame(1, $this->taken->count());
    }

    public function test_the_page_of_the_key_says_that_no_code_went_out(): void
    {
        $this->direct();
        $admin = Person::factory()->create();
        $admin->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $this->actingAs(self::loginAddress($admin, 'admin@example.org'));
        $this->server = fn () => throw new TransportException('Expected response code "250" but got code "552", with message "552 5.2.2 Mailbox full".', 552);
        $this->post(route('admin.backups.key.code'))->assertRedirect()->assertSessionHasNoErrors();
        Notification::assertNotified(Notification::make()->title('The mail to admin@example.org could not be sent.')->body('The mailbox “admin@example.org” is full.')->danger()->persistent());
    }

    /** Every one of these mails can be written: with a faked mailer nobody would notice when one cannot. */
    public function test_every_mail_can_be_rendered(): void
    {
        $url = 'https://club.verein.example/x/abc';
        $mails = [new AddressChangedMail('Kim'), new ConfirmAddressMail('Kim', $url, 'old@example.org', 'new@example.org'), new ConfirmLoginAddressMail('Kim', $url, 30), new ConfirmSignUpMail('Kim', $url, 7, 'K7M-4Q2'),
            new ConfirmSubmissionMail('Kim', 'Camp', $url, 7), new ConfirmationCodeMail('Kim', 'K7M-4Q2', 10), new LoginLinkMail('Kim', $url, 'K7M-4Q2', 30), new LoginLinkMail('Kim', $url, null, 30)];
        $this->assertCount(count((array) glob(app_path('Mail/*.php'))), array_unique(array_map(get_class(...), $mails)));
        $this->direct();
        foreach ($mails as $i => $mail) {
            PersonalMails::now($mail, 'kim@example.org', now()->addHour());
            $this->assertSame($i + 1, $this->taken->count());
            $this->assertSame(property_exists($mail, 'code') && $mail->code !== null, str_contains((string) $this->taken[$i], 'K7M-4Q2'));
        }
    }

    /** A mail that starts at the end of a run would not get the answer of its server any more. */
    public function test_the_queue_starts_no_direct_mail_without_enough_time(): void
    {
        $this->direct();
        foreach (range(1, 3) as $i) {
            OutgoingMail::query()->create(['to_address' => 'kim@example.org', 'subject' => 'S'.$i, 'html' => '<p>x</p>', 'text' => 'x']);
        }
        $this->server = fn () => usleep(1_100_000);
        TimeBudget::until(microtime(true) + 2, fn () => $this->assertSame(1, (new Sender)->process()['sent']));
        TimeBudget::until(microtime(true) + 60, fn () => $this->assertSame(2, (new Sender)->process()['sent']));
    }

    public function test_mails_through_a_mail_server_wait_as_well(): void
    {
        MailAccount::query()->create(['name' => 'Standard', 'smtp_host' => '127.0.0.1', 'smtp_port' => 9, 'smtp_encryption' => 'none', 'from_address' => 'office@verein.example']);
        RuntimeSettings::apply();
        self::loginAddress(Person::factory()->create(), 'kim@example.org');
        $this->post('/login', ['email' => 'kim@example.org'])->assertRedirect('/login/code'); // nothing listens on port 9
        $this->assertSame(1, DB::table('pending_mails')->count());
    }
}
