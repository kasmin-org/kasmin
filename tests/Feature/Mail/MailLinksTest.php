<?php

namespace Tests\Feature\Mail;

use App\Models\Event;
use App\Models\Form;
use App\Models\LoginToken;
use App\Models\OutgoingMail;
use App\Models\Person;
use App\Support\Install\Defaults;
use App\Support\Mail\Composer;
use App\Support\Mail\MailLinks;
use App\Support\Mail\Sender;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MailLinksTest extends TestCase
{
    use RefreshDatabase;

    private function mail(): OutgoingMail
    {
        app(Defaults::class)->install('en');
        $person = Person::factory()->create();
        $person->contactPoints()->create(['type' => 'email', 'value' => 'robin@example.org', 'verified_at' => now()]);
        self::loginAddress($person->id, 'robin@example.org');
        $mail = app(Composer::class)->queue('form_reminder', $person, ['children' => [], 'form' => Form::query()->create(['name' => 'Bike check', 'kind' => 'person']), 'event' => Event::query()->create(['title' => 'Camp', 'starts_at' => '2027-08-01 09:00', 'ends_at' => '2027-08-07 16:00', 'status' => 'open'])]);
        $this->assertNotNull($mail);

        return $mail;
    }

    public function test_stored_mails_have_no_personal_link_but_sent_mails_do(): void
    {
        $mail = $this->mail();
        $this->assertTrue(MailLinks::has($mail->html) && MailLinks::has($mail->text));
        $this->assertSame(0, LoginToken::query()->count());
        $this->get('/login/link/'.MailLinks::PLACEHOLDER)->assertOk();
        $this->post('/login/link/'.MailLinks::PLACEHOLDER)->assertRedirect('/login');
        $this->assertGuest();

        $email = app(Sender::class)->build($mail, null, null);
        $this->assertSame(1, LoginToken::query()->where('scope', 'limited')->count());
        $this->assertMatchesRegularExpression('#/login/link/[A-Za-z0-9]{48}"#', (string) $email->getHtmlBody());
        preg_match('#/login/link/[A-Za-z0-9]{48}#', (string) $email->getTextBody(), $match);
        $this->assertNotEmpty($match);
        $this->assertTrue(MailLinks::has((string) $mail->fresh()?->html), 'nothing is stored when sending');
        $this->post($match[0] ?? '')->assertRedirect(route('portal'));
        $this->assertAuthenticated();
    }

    public function test_no_personal_link_in_the_test_mode_or_to_a_removed_address(): void
    {
        $mail = $this->mail();
        Settings::set('mail_test_address', 'test@example.org');
        $this->assertStringNotContainsString('/login/link/', (string) app(Sender::class)->build($mail, null, null)->getHtmlBody());
        Settings::set('mail_test_address', '');
        $mail->forceFill(['to_address' => 'other@example.org']);
        $this->assertStringNotContainsString('/login/link/', (string) app(Sender::class)->build($mail, null, null)->getHtmlBody());
        $this->assertSame(0, LoginToken::query()->count());
    }
}
