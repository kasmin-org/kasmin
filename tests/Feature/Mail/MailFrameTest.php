<?php

namespace Tests\Feature\Mail;

use App\Mail\ConfirmSubmissionMail;
use App\Mail\LoginLinkMail;
use App\Support\Mail\MailHtml;
use App\Support\Mail\MailImages;
use App\Support\Mail\TemplateHtml;
use App\Support\Organisation\Logo;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** One frame for every mail, made of what all mail programs show – also the classic Outlook. */
class MailFrameTest extends TestCase
{
    use RefreshDatabase;

    private function login(): LoginLinkMail
    {
        return new LoginLinkMail('Kim <b>Probe</b>', 'https://example.org/login/link/abc?x=1&y=2', 'K7M-4Q2', 15);
    }

    public function test_the_frame_is_made_of_tables_with_the_colour_of_the_organisation(): void
    {
        Settings::set('organisation_name', 'Verein & Söhne');
        Settings::set('mail_color', '#1f5fa8');
        foreach ([$this->login()->render(), (new ConfirmSubmissionMail('Kim', 'Ausflug', 'https://example.org/c/1', 3))->render()] as $html) {
            $this->assertStringContainsString('<td height="4" bgcolor="#1f5fa8"', $html);
            $this->assertStringContainsString('Verein &amp; Söhne', $html);
            $this->assertStringContainsString('<td align="center" bgcolor="#1f5fa8"', $html, 'the button is a cell');
            $this->assertSame(0, preg_match('/<div[^>]*(background|max-width|border)/', $html), 'Outlook ignores them on div');
            $this->assertStringNotContainsString('#187f22', $html);
        }
        $html = $this->login()->render();
        $this->assertStringContainsString('Kim &lt;b&gt;Probe&lt;/b&gt;', $html);
        $this->assertStringContainsString('href="https://example.org/login/link/abc?x=1&amp;y=2"', $html);
        $this->assertSame(2, substr_count($html, 'href="https://example.org/login/link/abc'), 'the button, and the address as text');
    }

    public function test_the_logo_has_its_size_and_is_embedded_in_a_login_mail(): void
    {
        Storage::fake('local');
        $file = str_repeat('f', 32).'.png';
        Storage::disk('local')->put(Logo::DIRECTORY.'/'.$file, (string) UploadedFile::fake()->image('logo.png', 880, 200)->get());
        Settings::set(Logo::SETTING, Logo::DIRECTORY.'/'.$file);
        $this->assertSame(['width' => 220, 'height' => 50], array_diff_key((array) MailImages::logo(), ['url' => '']));
        $sent = null;
        Event::listen(MessageSent::class, function (MessageSent $event) use (&$sent): void {
            $sent = $event->message;
        });
        Mail::to('kim@example.org')->send($this->login());
        $this->assertNotNull($sent);
        $this->assertStringContainsString('src="cid:'.$file.'" width="220" height="50"', (string) $sent->getHtmlBody());
        $this->assertCount(1, $sent->getAttachments());
        Settings::set(Logo::SETTING, Logo::DIRECTORY.'/'.str_repeat('m', 32).'.png');
        $this->assertNull(MailImages::logo());
    }

    public function test_buttons_escape_what_is_not_escaped_yet_and_go_back_into_the_editor(): void
    {
        $html = MailHtml::buttons([['url' => 'https://example.org/?a=1&amp;b=2', 'label' => 'Ja & nein'], ['url' => 'https://example.org/"x', 'label' => '<i>Nein</i>', 'quiet' => true]], '#ffdd00')->toHtml();
        $this->assertStringContainsString('href="https://example.org/?a=1&amp;b=2"', $html);
        $this->assertStringContainsString('href="https://example.org/&quot;x"', $html);
        $this->assertStringContainsString('&lt;i&gt;Nein&lt;/i&gt;', $html);
        $this->assertSame('<p><a href="https://example.org/?a=1&amp;b=2">Ja &amp; nein</a></p><p><a href="https://example.org/&quot;x">&lt;i&gt;Nein&lt;/i&gt;</a></p>', TemplateHtml::toEditor($html));
        $this->assertSame($html = TemplateHtml::buttons('<p><a href="https://example.org/b">Go</a></p>', '#123456'), TemplateHtml::buttons(TemplateHtml::toEditor($html), '#123456'));
    }
}
