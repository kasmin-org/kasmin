<?php

namespace Tests\Feature\Mail;

use App\Filament\Resources\MailAccounts\Pages\EditMailAccount;
use App\Filament\Resources\Mailings\Pages\CreateMailing;
use App\Models\MailAccount;
use App\Models\Person;
use App\Models\Role;
use App\Support\Install\Defaults;
use App\Support\LocalTime;
use App\Support\Mail\Sender;
use App\Support\Mail\SmtpCheck;
use App\Support\Settings;
use ArrayObject;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Symfony\Component\Mime\Message;
use Tests\TestCase;

/** The page "E-mail sending": nothing unsaved on opening it, and its test mail keeps to the mail test mode. */
class MailPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        $person = Person::factory()->create();
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $this->actingAs(self::loginAddress($person->id, 'admin@example.org'));
    }

    private function account(string $delivery = 'smtp'): MailAccount
    {
        return MailAccount::query()->create(['name' => 'Standard', 'delivery' => $delivery, 'smtp_host' => 'smtp.example.org', 'smtp_port' => 465,
            'smtp_encryption' => 'ssl', 'from_address' => 'office@example.org', 'smtp_password' => 'secret-smtp', 'imap_password' => 'secret-imap']);
    }

    public function test_opening_the_page_changes_nothing_and_the_passwords_stay_on_the_server(): void
    {
        $account = $this->account();
        $page = Livewire::test(EditMailAccount::class, ['record' => $account->id]);
        // An empty text, as the browser has it: the floating "Save" compares the form with this hash.
        $instance = $page->instance();
        $this->assertInstanceOf(EditMailAccount::class, $instance);
        $data = $instance->data ?? [];
        $this->assertSame(['', ''], [$data['smtp_password'], $data['imap_password']]);
        $this->assertSame(md5(str_replace('\\', '', (string) json_encode($data, JSON_UNESCAPED_UNICODE))), $instance->savedDataHash);
        $this->assertStringNotContainsString('secret-', $page->html());

        $page->fillForm(['from_name' => 'Example Camp'])->call('save')->assertHasNoFormErrors();
        $this->assertSame(['secret-smtp', 'secret-imap'], [$account->refresh()->smtp_password, $account->imap_password]);
    }

    public function test_the_test_mail_goes_to_the_test_address(): void
    {
        /** @var ArrayObject<int, array{string, string}> $sent */
        $sent = new ArrayObject;
        $this->app->instance(SmtpCheck::class, new class($sent) extends SmtpCheck
        {
            /** @param  ArrayObject<int, array{string, string}>  $sent */
            public function __construct(private readonly ArrayObject $sent)
            {
                parent::__construct();
            }

            public function check(array $smtp, string $to, string $subject, string $text): void
            {
                $this->sent[] = [$to, $subject];
            }
        });
        $account = $this->account();
        $send = fn () => Livewire::test(EditMailAccount::class, ['record' => $account->id])->callAction('test', ['to' => 'julia@example.org']);

        $send()->assertNotified('Test mail sent to julia@example.org.');
        Settings::set('mail_test_address', 'test@example.org');
        Livewire::test(EditMailAccount::class, ['record' => $account->id])->mountAction('test')->assertMountedActionModalSee('the test mail goes to test@example.org');
        $send()->assertNotified('Test mail sent to the test address test@example.org (mail test mode).');

        $this->assertSame([['julia@example.org', 'Test mail from Kasmin'], ['test@example.org', '[TEST → julia@example.org] Test mail from Kasmin']], $sent->getArrayCopy());
    }

    public function test_direct_delivery_keeps_to_the_test_mode_too(): void
    {
        Settings::set('mail_test_address', 'test@example.org');
        $sender = new class extends Sender
        {
            /** @var list<array{string, ?string}> */
            public array $sent = [];

            protected function sendDirect(Message $email, string $to): void
            {
                $this->sent[] = [$to, $email->getHeaders()->get('Subject')?->getBodyAsString()];
            }
        };

        $this->assertSame('test@example.org', $sender->test($this->account('direct'), 'julia@example.org'));
        $this->assertSame('test@example.org', $sender->sent[0][0]);
        $this->assertStringContainsString('TEST', (string) $sender->sent[0][1]);
    }

    public function test_the_name_of_a_mailing_is_explained(): void
    {
        Livewire::test(CreateMailing::class)->assertSee('recipients never see it')
            ->assertSee('Newsletter '.LocalTime::now()->format('Y-m-d'))
            ->assertSee('general meeting '.(LocalTime::now()->year + 1));
    }
}
