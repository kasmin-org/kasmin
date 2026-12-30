<?php

namespace Tests\Webhoster;

use App\Models\ImportBatch;
use App\Models\OutgoingMail;
use App\Support\Import\PeopleImporter;
use App\Support\System\Cron;
use App\Support\System\CronBudget;
use App\Support\System\CronCaller;
use App\Support\System\TimeBudget;
use App\Support\System\WebCronBrake;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/**
 * One call of the web cron at a hoster that switched proc_open() off: every due task runs in
 * the call itself, one after the other, within the one shared time budget – here the budget of a hoster that stops calls
 * after 23 seconds (20 s). With an import of 2,000 people and 100 mails waiting, the call stays within its budget (plus the
 * block that was running), 30 seconds and 128 MB; the next call goes on.
 */
class WebCronBudgetTest extends WebhosterTestCase
{
    protected function tearDown(): void
    {
        Cron::$procOpen = null;
        TimeBudget::$seconds = null;
        parent::tearDown();
    }

    public function test_one_call_without_proc_open_keeps_to_the_measured_budget(): void
    {
        $this->admin();
        config(['kasmin.hook_token' => str_repeat('h', 40), 'kasmin.cron_mode' => 'auto']);
        Cron::$procOpen = false;
        Http::fake(['*' => Http::response([], 200)]);
        $rows = [];
        for ($i = 0; $i < 2000; $i++) {
            $rows[] = ['source_id' => 'p'.$i, 'first_name' => 'First'.$i, 'last_name' => 'Family'.intdiv($i, 2), 'birth_date' => '1984-02-'.sprintf('%02d', 1 + $i % 28),
                'email' => 'person'.$i.'@example.org', 'street' => 'Lane '.$i, 'postal_code' => '1010', 'city' => 'Vienna', 'groups' => 'Adults'];
        }
        TimeBudget::$seconds = 0.0;
        $batch = app(PeopleImporter::class)->start($rows, 'club'); // one block in the request, the rest for the cron job
        TimeBudget::$seconds = null;
        DB::transaction(function () {
            for ($i = 0; $i < 100; $i++) {
                OutgoingMail::query()->create(['to_address' => 'guest'.$i.'@example.org', 'subject' => 'Welcome', 'html' => '<p>Hello</p>', 'text' => 'Hello']);
            }
        });
        CronBudget::update(['measured' => 23, 'measured_at' => now()->toIso8601String()], CronCaller::Web); // the hoster stops calls after 23 s
        $this->travelBack(); // the budget runs on the real clock
        $done = (int) ($batch->stats['done'] ?? 0);

        $answer = $this->measure('Web cron without proc_open(): every due task in one call, budget 20 s (import of 2,000 people and 100 mails waiting)',
            fn () => $this->getJson('/system/cron?token='.str_repeat('h', 40))->assertOk(), seconds: 27);
        $this->assertSame(['in_process', 20, 'measured'], [$answer->json('mode'), $answer->json('budget'), $answer->json('source')]);
        $this->assertContains('kasmin:mail:send', $answer->json('ran'));
        $this->assertGreaterThan(0, OutgoingMail::query()->where('status', 'sent')->count());
        $after = (int) (ImportBatch::query()->findOrFail($batch->id)->stats['done'] ?? 0);
        $this->assertGreaterThan($done, $after, 'the import went on in the same call');
        $this->assertFalse($answer->json('probe'), 'not quiet: no measurement');

        DB::table('system_meta')->where('key', WebCronBrake::KEY)->delete(); // as if a minute had passed (the budget runs on the real clock)
        $this->measure('Web cron without proc_open(): the next call goes on', fn () => $this->getJson('/system/cron?token='.str_repeat('h', 40))->assertOk(), seconds: 27);
        $next = (int) (ImportBatch::query()->findOrFail($batch->id)->stats['done'] ?? 0);
        // On a fast runner the first call may already finish the whole import; then the second call has nothing left.
        $after < count($rows) ? $this->assertGreaterThan($after, $next, 'the next call goes on') : $this->assertSame(count($rows), $next);
    }
}
