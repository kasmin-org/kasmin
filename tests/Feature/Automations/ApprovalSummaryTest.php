<?php

namespace Tests\Feature\Automations;

use App\Filament\Pages\GlobalSettingsPage;
use App\Models\ApiToken;
use App\Models\Automation;
use App\Models\AutomationRun;
use App\Models\OutgoingMail;
use App\Models\Person;
use App\Models\Role;
use App\Support\Automations\Approvals;
use App\Support\Automations\Engine;
use App\Support\Install\Defaults;
use App\Support\Mail\MailLinks;
use App\Support\Settings;
use Filament\Http\Middleware\AuthenticateSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Approvers get one mail with everything that waits for them, at a time that can be set, instead of one mail per
 * request. Wanted after the replay of two years showed 95 single mails for one approver.
 */
class ApprovalSummaryTest extends TestCase
{
    use RefreshDatabase;

    private Person $board;

    private Person $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2027-03-01 10:00'));
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        $this->board = $this->approver('board@example.org');
    }

    private function approver(string $email): Person
    {
        $person = Person::factory()->create();
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'board')->value('id')]);

        return self::loginAddress($person->id, $email);
    }

    private function request(string $automation, string $label): AutomationRun
    {
        $run = Automation::query()->where('key', $automation)->firstOrFail()->runs()->create([
            'trigger' => 'daily', 'plan' => [['key' => 'x:'.$label, 'label' => $label]], 'status' => 'pending_approval', 'expires_at' => now()->addDays(7),
        ]);
        app(Approvals::class)->request($run);

        return $run;
    }

    /** @return Collection<int, OutgoingMail> */
    private function mails(string $to = 'board@example.org')
    {
        return OutgoingMail::query()->where('to_address', $to)->orderBy('id')->get();
    }

    public function test_requests_wait_for_the_summary_and_everything_since_the_last_one_is_in_it(): void
    {
        $this->assertSame(['07:00'], Approvals::summaryTimes(), 'the default');
        $first = $this->request('payment_reminders', 'Remind family Ash');
        $second = $this->request('waitlist_offers', 'Offer a place to Bay Birch');
        app(Engine::class)->tick();
        $this->assertCount(0, $this->mails(), 'nothing before the time of the summary');

        $this->travelTo(Carbon::parse('2027-03-02 07:05'));
        app(Engine::class)->tick();
        $mail = $this->mails()->sole();
        $this->assertSame('2 approvals are waiting for you', $mail->subject);
        $this->assertStringContainsString('Remind family Ash', $mail->html);
        $this->assertStringContainsString('Offer a place to Bay Birch', $mail->html);
        $this->assertStringNotContainsString('Still open from earlier', $mail->html);

        // Every request has its own button to its page in the administration, which asks for the login.
        $sent = MailLinks::resolve($mail)['html'];
        $this->assertStringNotContainsString(MailLinks::PLACEHOLDER, $sent);
        $this->assertStringContainsString('/admin/automation-runs/'.$first->id.'"', $sent);
        $this->assertStringContainsString('/admin/automation-runs/'.$second->id.'"', $sent);
        $this->assertStringNotContainsString('/approvals/', $sent);

        // Later the same day and the next morning: nothing new, no mail.
        app(Engine::class)->tick();
        $this->travelTo(Carbon::parse('2027-03-03 07:05'));
        app(Engine::class)->tick();
        $this->assertCount(1, $this->mails());

        // A new request and one decided in between: only what is new and open.
        app(Engine::class)->decide($first, $this->board, false);
        $this->request('form_reminders', 'Remind family Cedar');
        $this->travelTo(Carbon::parse('2027-03-04 07:05'));
        app(Engine::class)->tick();
        $latest = $this->mails()->last() ?? throw new \RuntimeException('no mail');
        $this->assertSame('One approval is waiting for you', $latest->subject);
        $this->assertStringContainsString('Remind family Cedar', (string) $latest->html);
        $this->assertStringNotContainsString('Remind family Ash', (string) $latest->html);
        $this->assertStringNotContainsString('Bay Birch', (string) $latest->html, 'the open one from before is not repeated every day');

        // Half-way to its end the still open request is named once more, in the summary.
        $this->travelTo(Carbon::parse('2027-03-06 07:05'));
        app(Engine::class)->tick();
        $reminder = $this->mails()->last();
        $this->assertStringContainsString('Still open from earlier', (string) $reminder?->html);
        $this->assertStringContainsString('Bay Birch', (string) $reminder?->html);
        $this->travelTo(Carbon::parse('2027-03-07 07:05'));
        app(Engine::class)->tick();
        $this->assertStringNotContainsString('Bay Birch', (string) $this->mails()->last()?->html, 'reminded once; the next summary only names the other request that is half-way now');
    }

    public function test_the_time_can_be_set_also_several_times_a_day_or_switched_off(): void
    {
        Settings::set('approval_summary_time', '12:00, 18:30');
        $this->assertSame(['12:00', '18:30'], Approvals::summaryTimes());
        $this->request('payment_reminders', 'Remind family Ash');
        $this->travelTo(Carbon::parse('2027-03-01 11:59'));
        $this->assertSame(0, app(Approvals::class)->sendSummaries());
        $this->travelTo(Carbon::parse('2027-03-01 12:01'));
        $this->assertSame(1, app(Approvals::class)->sendSummaries());
        $this->request('waitlist_offers', 'Offer a place to Bay Birch');
        $this->travelTo(Carbon::parse('2027-03-01 18:29'));
        $this->assertSame(0, app(Approvals::class)->sendSummaries());
        $this->travelTo(Carbon::parse('2027-03-01 18:40'));
        $this->assertSame(1, app(Approvals::class)->sendSummaries());
        $this->assertCount(2, $this->mails());

        // Switched off: every request is a mail of its own, at once, as before.
        Settings::set('approval_summary_time', '');
        $this->request('form_reminders', 'Remind family Cedar');
        $this->assertSame('Approval needed: Form reminders', $this->mails()->last()?->subject);
        $this->assertSame(0, app(Approvals::class)->sendSummaries());
    }

    /** @return array<string, array{0: string}> */
    public static function ways(): array
    {
        return ['page' => ['page'], 'rest' => ['rest'], 'mcp' => ['mcp']];
    }

    /** Sets the times of the summary (null: none) as a person or a program does. */
    private function setTimes(string $way, ?string $times): void
    {
        if ($way === 'page') {
            $page = Livewire::test(GlobalSettingsPage::class)->set('data.approval_summary_time_limited', $times !== null);
            ($times !== null ? $page->set('data.approval_summary_time', $times) : $page)->call('save')->assertHasNoFormErrors();

            return;
        }
        $token = ApiToken::issue($this->admin, $way, ['settings:write'], $way === 'mcp')['plain'];
        if ($way === 'rest') {
            $this->withToken($token)->patchJson('/api/v1/settings', ['approval_summary_time' => $times])->assertOk()->assertJsonPath('data.approval_summary_time', $times ?? '');

            return;
        }
        $answer = $this->withToken($token)->withHeaders(['Accept' => 'application/json, text/event-stream', 'MCP-Protocol-Version' => '2025-06-18'])->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1,
            'method' => 'tools/call', 'params' => ['name' => 'update_settings', 'arguments' => $times === null ? ['clear' => ['approval_summary_time']] : ['approval_summary_time' => $times]]])->assertOk();
        $this->assertNotTrue($answer->json('result.isError'));
    }

    #[DataProvider('ways')]
    public function test_switched_off_what_waits_is_announced_and_switched_on_nothing_comes_twice(string $way): void
    {
        $this->withoutMiddleware(AuthenticateSession::class);
        Settings::set('public_url', 'https://club.example.org');
        Settings::set('ai_processing', 'all');
        $person = Person::factory()->create();
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $this->admin = self::loginAddress($person->id, 'ada@example.org');
        $this->actingAs($this->admin);

        $this->request('payment_reminders', 'Remind family Ash');
        app(Engine::class)->tick();
        $this->travelTo(Carbon::parse('2027-03-02 07:05'));
        app(Engine::class)->tick();
        $this->assertCount(1, $this->mails(), 'the summary with Ash');
        $this->travelTo(Carbon::parse('2027-03-02 09:00'));
        $this->request('waitlist_offers', 'Offer a place to Bay Birch');
        $expired = $this->request('form_reminders', 'Remind family Dogwood');
        $expired->forceFill(['expires_at' => now()->subHour()])->save();

        // Another time of day changes nothing.
        $this->setTimes($way, '08:00');
        $this->assertCount(1, $this->mails());

        // Off: Birch, whom no mail has named yet, at once – neither Ash again nor what has expired.
        $this->setTimes($way, null);
        $mail = $this->mails()->last();
        $this->assertCount(2, $this->mails());
        $this->assertStringContainsString('Bay Birch', (string) $mail?->html);
        $this->assertStringNotContainsString('family Ash', (string) $mail?->html);
        $this->assertStringNotContainsString('Dogwood', (string) $mail?->html);
        $this->setTimes($way, null);
        $this->assertCount(2, $this->mails(), 'saved again: nothing new');
        $this->request('form_reminders', 'Remind family Cedar');
        $this->assertCount(3, $this->mails(), 'at once, in a mail of its own');

        // On again in the evening: no summary at once, and the next one names only what comes from now on.
        $this->travelTo(Carbon::parse('2027-03-02 22:00'));
        $this->setTimes($way, '07:00');
        app(Engine::class)->tick();
        $this->assertCount(3, $this->mails());
        $this->request('invoice_corrections', 'Correct the invoice of Elm');
        $this->travelTo(Carbon::parse('2027-03-03 07:05'));
        app(Engine::class)->tick();
        $this->assertCount(4, $this->mails());
        $html = (string) $this->mails()->last()?->html;
        $this->assertStringContainsString('invoice of Elm', $html);
        foreach (['family Ash', 'Bay Birch', 'family Cedar'] as $known) {
            $this->assertStringNotContainsString($known, $html);
        }
    }
}
