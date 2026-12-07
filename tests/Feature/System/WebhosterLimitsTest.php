<?php

namespace Tests\Feature\System;

use App\Filament\Pages\AccountingReportsPage;
use App\Filament\Resources\PersonFields\Pages\ManagePersonFields;
use App\Models\Account;
use App\Models\ApiToken;
use App\Models\Group;
use App\Models\OutgoingMail;
use App\Models\Period;
use App\Models\Person;
use App\Models\PersonField;
use App\Models\PersonFieldValue;
use App\Models\Role;
use App\Support\Accounting\Journal;
use App\Support\Accounting\JournalPrint;
use App\Support\Accounting\Periods;
use App\Support\Accounting\ReportPack;
use App\Support\Install\Defaults;
use App\Support\Install\Requirements;
use App\Support\Mail\Composer;
use App\Support\Mail\Sender;
use App\Support\People\GroupMembers;
use App\Support\People\PersonFields;
use App\Support\System\Cron;
use App\Support\System\CronBudget;
use App\Support\System\CronTask;
use App\Support\System\CronTasks;
use App\Support\System\SystemStatus;
use App\Support\System\TimeBudget;
use Filament\Http\Middleware\AuthenticateSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * 0.45, limits of a web hosting (128 MB, 30 seconds per request): numbers in blocks, the journal in parts, the mail queue
 * within its time, groups in blocks, the memory in the system status and the notice without JavaScript. The heavy
 * operations themselves are measured by the suite tests/Webhoster (CI job "Webhoster limits").
 */
class WebhosterLimitsTest extends TestCase
{
    use RefreshDatabase;

    private Person $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2027-03-15 10:00'));
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        $this->withoutMiddleware(AuthenticateSession::class);
        $person = Person::factory()->create(['first_name' => 'Ada', 'last_name' => 'Admin', 'birth_date' => '1980-01-01']);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $this->admin = self::loginAddress($person->id, 'admin@example.org');
    }

    protected function tearDown(): void
    {
        TimeBudget::$seconds = null;
        JournalPrint::$linesPerPdf = 12000;
        parent::tearDown();
    }

    private function actAsAdmin(): void
    {
        $this->actingAs($this->admin)->withSession(['two_factor_passed' => true]);
    }

    public function test_the_time_budget_is_two_thirds_of_the_time_limit_and_at_most_twenty_seconds(): void
    {
        $before = ini_get('max_execution_time');
        try {
            set_time_limit(30);
            $this->assertSame(20.0, TimeBudget::seconds());
            set_time_limit(9);
            $this->assertSame(6.0, TimeBudget::seconds());
            set_time_limit(300);
            $this->assertSame(20.0, TimeBudget::seconds(), 'the web cron runs all tasks in one call');
            set_time_limit(0);
            $this->assertSame(20.0, TimeBudget::seconds(), 'command line');
        } finally {
            set_time_limit((int) $before);
        }
        $this->assertTrue((new TimeBudget(0.0))->over());
        $this->assertFalse((new TimeBudget(5.0))->over());
    }

    public function test_numbers_for_many_people_are_given_in_blocks_and_the_cron_job_gives_the_rest(): void
    {
        TimeBudget::$seconds = 0.0; // one block per call
        $ids = [];
        for ($i = 0; $i < 230; $i++) {
            $ids[] = (int) Person::factory()->create(['first_name' => 'P'.$i, 'last_name' => 'Example'])->id;
        }
        $field = PersonField::query()->create(['name' => 'Member number', 'type' => 'auto_number', 'auto_assign' => 'manual', 'number_format' => 'M-{number}']);
        // A number typed in by hand is skipped.
        PersonFieldValue::query()->create(['person_id' => $ids[150], 'person_field_id' => $field->id, 'text_value' => 'M-5', 'unique_value' => 'm-5']);

        // 231 people (the administrator first), one of them with a number: 100 now, 130 wait.
        $this->assertSame(['assigned' => PersonFields::NUMBER_BLOCK, 'remaining' => 130], app(PersonFields::class)->assignInTime($field));
        $this->assertSame(['all' => true], $field->refresh()->numbers_pending);
        $this->assertSame(130, app(PersonFields::class)->pendingCount($field));
        Artisan::call('kasmin:continue');
        Artisan::call('kasmin:continue');
        $this->assertNull($field->refresh()->numbers_pending);
        $this->assertSame(231, PersonFieldValue::query()->where('person_field_id', $field->id)->count());
        $numbers = PersonFieldValue::query()->where('person_field_id', $field->id)->pluck('text_value')->all();
        $this->assertSame(231, count(array_unique($numbers)), 'never twice');
        $this->assertNotContains('M-232', $numbers, 'one after the other, M-5 skipped');
        $this->assertSame(['M-2', 'M-6', 'M-7'], PersonFieldValue::query()->where('person_field_id', $field->id)->whereIn('person_id', [$ids[0], $ids[3], $ids[4]])->orderBy('person_id')->pluck('text_value')->all());
        $this->assertSame(232, $field->refresh()->next_number);
        $this->assertSame(230, DB::table('audit_events')->where('action', 'person.number_assigned')->count(), 'every number in the log of its person');

        // A selection that does not fit waits as a selection; REST says how many wait.
        $other = PersonField::query()->create(['name' => 'Badge', 'type' => 'auto_number', 'auto_assign' => 'manual']);
        $token = ApiToken::issue($this->admin, 'numbers', ['people:write', 'people:read'])['plain'];
        $public = Person::query()->whereIn('id', array_slice($ids, 0, 120))->pluck('public_id')->map(fn ($id) => (string) $id)->all();
        $this->withToken($token)->postJson('/api/v1/person-fields/'.$other->id.'/numbers', ['people' => $public])->assertOk()
            ->assertJsonPath('data.assigned', 100)->assertJsonPath('data.remaining', 20);
        $this->assertSame(array_slice($ids, 0, 120), $other->refresh()->numbers_pending['people'] ?? null);
        Artisan::call('kasmin:continue');
        $this->assertSame(120, PersonFieldValue::query()->where('person_field_id', $other->id)->count(), 'only the selection');
        $this->assertNull($other->refresh()->numbers_pending);

        // The page shows what waits and says it after the action.
        $third = PersonField::query()->create(['name' => 'Locker', 'type' => 'auto_number', 'auto_assign' => 'manual']);
        $this->actAsAdmin();
        Livewire::test(ManagePersonFields::class)->callTableAction('assign_missing', $third)->assertNotified();
        $this->assertSame(131, app(PersonFields::class)->pendingCount($third->refresh()));
        Livewire::test(ManagePersonFields::class)->assertSee('131 still to give');
    }

    public function test_a_long_journal_is_printed_in_parts_by_days_and_the_pack_lists_them(): void
    {
        app(Periods::class)->create('2026', '2026-01-01', '2026-12-31');
        $food = Account::query()->where('type', 'expense')->orderBy('id')->firstOrFail();
        foreach (['2026-01-10', '2026-01-10', '2026-02-01', '2026-03-05', '2026-03-05', '2026-11-30'] as $n => $date) {
            app(Journal::class)->post(['date' => $date, 'text' => 'Shop '.$n], [['account' => $food, 'debit' => 1000 + $n], ['account' => 'bank', 'credit' => 1000 + $n]]);
        }
        $print = app(JournalPrint::class);
        $from = Carbon::parse('2026-01-01');
        $to = Carbon::parse('2026-12-31');
        $this->assertCount(1, $print->parts($from, $to), 'a short journal is one PDF');
        // A booking of two lines counts four (two for number, date and text); a day is never split.
        JournalPrint::$linesPerPdf = 9;
        $parts = array_map(fn (array $p) => [$p['from']->toDateString(), $p['to']->toDateString()], $print->parts($from, $to));
        $this->assertSame([['2026-01-01', '2026-01-31'], ['2026-02-01', '2026-03-04'], ['2026-03-05', '2026-11-29'], ['2026-11-30', '2026-12-31']], $parts);
        $this->assertSame('Journal 2026, part 2 of 4 (01/02/2026 – 04/03/2026)', JournalPrint::partTitle('Journal 2026', $print->parts($from, $to), 2));

        $period = Period::query()->where('name', '2026')->firstOrFail();
        $token = ApiToken::issue($this->admin, 'reports', ['finance:read'])['plain'];
        $pdf = $this->withToken($token)->get('/api/v1/accounting/reports/journal?format=pdf&part=2&period='.$period->id)->assertOk();
        $this->assertSame((string) count($parts), $pdf->headers->get('X-Journal-Parts'));
        $this->withToken($token)->getJson('/api/v1/accounting/reports/journal?format=pdf&part=9&period='.$period->id)->assertStatus(422)->assertJsonValidationErrors('part');

        $this->actingAs($this->admin);
        $html = view('pdf.report-pack', ['pack' => app(ReportPack::class)->build($period, journal: false), 'journal' => null, 'journalParts' => ['Part 1: 01/01/2026 – 01/31/2026', 'Part 2: 02/01/2026 – 12/31/2026']])->render();
        $this->assertStringContainsString('it is printed in 2 parts', $html);
        $this->assertStringContainsString('Part 2: 02/01/2026 – 12/31/2026', $html);
        $this->assertStringStartsWith('%PDF', app(ReportPack::class)->pdf($period));

        $this->actAsAdmin();
        Livewire::test(AccountingReportsPage::class)->set('period', $period->id)->set('report', 'journal')->assertSee('Part '.count($parts).':')
            ->set('part', 2)->call('export', 'pdf')->assertFileDownloaded();
    }

    public function test_the_mail_queue_stops_when_its_time_is_used_up(): void
    {
        foreach (range(1, 3) as $i) {
            $person = Person::factory()->create(['first_name' => 'M'.$i, 'last_name' => 'Example']);
            $person->contactPoints()->create(['type' => 'email', 'value' => 'm'.$i.'@example.org', 'purposes' => ['information'], 'is_primary' => true]);
            app(Composer::class)->queue('application_welcome', $person);
        }
        $this->assertSame(3, OutgoingMail::query()->where('status', 'queued')->count());
        TimeBudget::$seconds = 0.0;
        $this->assertSame(1, app(Sender::class)->process()['sent'], 'one mail, then the next run');
        TimeBudget::$seconds = null;
        $this->assertSame(2, app(Sender::class)->process()['sent']);
    }

    public function test_groups_with_rules_are_worked_out_in_blocks_of_people(): void
    {
        // 1,203 people in three inserts (0.47: one by one through the model, with an entry in the audit log each, this took
        // most of the time of the test); the rule only reads the table people.
        $now = now();
        foreach (array_chunk(range(0, 1202), 500) as $block) {
            Person::query()->insert(array_map(fn (int $i) => [
                'public_id' => (new Person)->newUniqueId(), 'first_name' => 'G'.$i, 'last_name' => 'Example', 'locale' => 'en',
                'birth_date' => $i % 3 === 0 ? '2016-01-01' : '1990-01-01', 'created_at' => $now, 'updated_at' => $now,
            ], $block));
        }
        $group = Group::query()->create(['name' => 'Children 8 to 14', 'kind' => 'dynamic', 'filter' => ['match' => 'all', 'rules' => [['field' => 'age', 'min' => 8, 'max' => 14]]]]);
        $queries = 0;
        DB::listen(function ($query) use (&$queries) {
            $queries += preg_match('/^select \* from ["`]'.DB::getTablePrefix().'people["`] where .*limit 500$/', $query->sql) === 1 ? 1 : 0;
        });
        $this->assertSame(401, app(GroupMembers::class)->update($group));
        $this->assertSame(3, $queries, 'three blocks of 500 people');
        $this->assertSame(0, app(GroupMembers::class)->update($group));
    }

    public function test_the_system_status_warns_below_128_mb_and_recommends_256_mb(): void
    {
        foreach ([[96, 'warning', 'only 96 MB'], [128, 'ok', '256 MB are recommended'], [200, 'ok', '256 MB are recommended'], [256, 'ok', '256 MB (needed: 128 MB)'], [null, 'ok', 'no limit']] as [$mb, $status, $text]) {
            [$is, $key] = Requirements::memoryStatus($mb);
            $this->assertSame($status, $is, (string) $mb);
            $this->assertStringContainsString($text, (string) __($key, ['mb' => $mb, 'needed' => 128, 'recommended' => 256]), (string) $mb);
        }
        $this->assertNotNull(collect(app(SystemStatus::class)->checks())->firstWhere('key', 'memory'));
        Artisan::call('kasmin:requirements');
        $json = (array) json_decode(Artisan::output(), true);
        $this->assertSame([128, 256], [$json['memory_mb'] ?? null, $json['recommended_memory_mb'] ?? null]);
        $this->assertSame([128, 256], [Requirements::memoryMb(), Requirements::recommendedMemoryMb()]);
    }

    public function test_without_javascript_the_admin_interface_is_covered_by_a_notice_the_portal_is_not(): void
    {
        // The admin interface: every page has the blocking notice.
        $this->actAsAdmin();
        foreach (['/admin', '/admin/people', '/admin/system'] as $url) {
            $html = (string) $this->get($url)->assertOk()->getContent();
            $this->assertStringContainsString('data-needs-javascript', $html, $url);
            $this->assertStringContainsString('The administration of Kasmin needs JavaScript', $html, $url);
            // 0.48 (review 0.45 / 2B): not "the portal works without": some of its forms need JavaScript.
            $this->assertStringContainsString('self-registration, forms with an e-mail field and fields such as', $html, $url);
        }
        auth()->logout();
        // The login page on the way to the admin interface: blocking; otherwise (portal) only a hint.
        $this->get('/admin/people')->assertRedirect('/login');
        $this->get('/login')->assertOk()->assertSeeHtml('data-needs-javascript')->assertDontSeeHtml('data-needs-javascript-hint');
        $this->flushSession();
        $this->get('/login')->assertOk()->assertSeeHtml('data-needs-javascript-hint')->assertDontSeeHtml('data-needs-javascript ')
            ->assertSee('Logging in to the portal works without it');
        // The portal and the forms of the portal: no notice.
        $guardian = self::loginAddress(Person::factory()->create(['first_name' => 'Gina', 'last_name' => 'Guardian', 'birth_date' => '1985-01-01'])->id, 'gina@example.org');
        $this->actingAs($guardian);
        $this->get('/portal')->assertOk()->assertDontSeeHtml('needs-javascript');
        app()->setLocale('de');
        $this->assertSame('Bitte schalten Sie JavaScript ein', __('system.javascript.title'));
    }

    // --- Review 0.45 ---------------------------------------------------------------------------------------------------

    public function test_people_who_start_to_wait_while_the_cron_job_gives_numbers_keep_waiting(): void
    {
        $field = PersonField::query()->create(['name' => 'Member number', 'type' => 'auto_number', 'auto_assign' => 'manual']);
        $a = (int) Person::factory()->create(['first_name' => 'Ann', 'last_name' => 'Example'])->id;
        $b = (int) Person::factory()->create(['first_name' => 'Ben', 'last_name' => 'Example'])->id;
        $c = (int) Person::factory()->create(['first_name' => 'Cleo', 'last_name' => 'Example'])->id;
        $field->forceFill(['numbers_pending' => ['people' => [$a, $b]]])->saveQuietly();
        // While the cron job gives Ann and Ben their numbers, a click adds Cleo to those who wait (another request).
        $once = false;
        PersonFieldValue::created(function () use (&$once, $field, $a, $b, $c): void {
            if (! $once) {
                $once = true;
                DB::table('person_fields')->where('id', $field->id)->update(['numbers_pending' => json_encode(['people' => [$a, $b, $c]])]);
            }
        });

        Artisan::call('kasmin:continue');
        $this->assertSame(2, PersonFieldValue::query()->where('person_field_id', $field->id)->count());
        $this->assertContains($c, $field->refresh()->numbers_pending['people'] ?? [], 'Cleo still waits');
        Artisan::call('kasmin:continue');
        $this->assertSame(1, PersonFieldValue::query()->where('person_field_id', $field->id)->where('person_id', $c)->count());
        $this->assertNull($field->refresh()->numbers_pending);
    }

    public function test_every_part_of_a_long_journal_brings_its_sums_forward_and_the_last_ends_with_the_total(): void
    {
        app(Periods::class)->create('2026', '2026-01-01', '2026-12-31');
        $food = Account::query()->where('type', 'expense')->orderBy('id')->firstOrFail();
        foreach (['2026-01-10' => 1000, '2026-02-01' => 2000, '2026-03-05' => 4000] as $date => $cents) {
            app(Journal::class)->post(['date' => $date, 'text' => 'Shop'], [['account' => $food, 'debit' => $cents], ['account' => 'bank', 'credit' => $cents]]);
        }
        $from = Carbon::parse('2026-01-01');
        $to = Carbon::parse('2026-12-31');
        $print = app(JournalPrint::class);
        $this->assertSame('Total', trim(substr((string) collect($print->lines($from, $to))->last(), 30, 50)), 'one part: as before');
        JournalPrint::$linesPerPdf = 4; // one booking per part
        $parts = $print->parts($from, $to);
        $this->assertCount(3, $parts);
        $text = fn (int $part) => implode("\n", $print->lines($parts[$part]['from'], $parts[$part]['to'], $from, $part === 2));
        $first = $text(0);
        $this->assertStringNotContainsString('Brought forward', $first);
        $this->assertMatchesRegularExpression('/Total of this part\s+10,00 €\s+10,00 €/', $first);
        $this->assertMatchesRegularExpression('/Carried forward to the next part\s+10,00 €\s+10,00 €/', $first);
        $second = $text(1);
        $this->assertMatchesRegularExpression('/Brought forward from the parts before\s+10,00 €\s+10,00 €/', $second);
        $this->assertMatchesRegularExpression('/Total of this part\s+20,00 €\s+20,00 €/', $second);
        $this->assertMatchesRegularExpression('/Carried forward to the next part\s+30,00 €\s+30,00 €/', $second);
        $last = $text(2);
        $this->assertMatchesRegularExpression('/Brought forward from the parts before\s+30,00 €\s+30,00 €/', $last);
        $this->assertMatchesRegularExpression('/Total of this part\s+40,00 €\s+40,00 €/', $last);
        $this->assertMatchesRegularExpression('/Total\s+70,00 €\s+70,00 €/', (string) collect($print->lines($parts[2]['from'], $parts[2]['to'], $from, true))->last());
        $this->assertStringStartsWith('%PDF', $print->pdf('Journal 2026', $from, $to, 2));
    }

    public function test_the_help_text_of_proc_open_says_that_the_tasks_then_run_in_the_call_itself(): void
    {
        // 0.48 (review 0.45 / 1A): without proc_open() the cron job runs its tasks in the call itself – not only the heartbeat.
        $purpose = collect(app(Requirements::class)->details())->firstWhere('name', 'proc_open()')['purpose'] ?? '';
        $this->assertStringContainsString('all tasks run one after the other in the call itself', $purpose);
        $this->assertStringNotContainsString('only the heartbeat runs:', $purpose);
        app()->setLocale('de');
        $this->assertStringContainsString('laufen alle Aufgaben nacheinander im Aufruf selbst', (string) (collect(app(Requirements::class)->details())->firstWhere('name', 'proc_open()')['purpose'] ?? ''));
    }

    // --- Review after the release 0.45.0 -----------------------------------------------------------------------------

    public function test_a_web_cron_call_the_hoster_stops_does_not_hold_the_lock_of_a_task_for_a_day(): void
    {
        $task = fn (string $name): CronTask => CronTasks::find($name) ?? $this->fail($name.' is not a task of the cron job');
        // The tasks of every call keep to the shared budget (at most 5 minutes): their lock ends after 10 minutes; the other
        // tasks of every call or hour after an hour (the default of Laravel's scheduler was 24 hours).
        foreach (['kasmin:mail:send', 'kasmin:continue'] as $name) {
            $this->assertSame(10, $task($name)->lockMinutes, $name);
            $this->assertGreaterThan(CronBudget::MAX_SECONDS, $task($name)->lockMinutes * 60, 'longer than the longest budget');
        }
        foreach (['kasmin-auto-update', 'kasmin:mail:fetch', 'kasmin:groups:update', 'kasmin:events:status', 'kasmin:automations:run', 'kasmin:webhooks:deliver'] as $name) {
            $this->assertGreaterThan(0, $task($name)->lockMinutes, $name);
            $this->assertLessThanOrEqual(60, $task($name)->lockMinutes, $name);
        }

        // The hoster stopped the call while the mail queue was being sent: nobody removed its lock.
        $this->assertTrue(Cache::lock('kasmin-cron:kasmin:mail:send', 600)->get());
        $cron = new Cron([CronTasks::find('kasmin:mail:send') ?? $this->fail()]);
        config(['kasmin.cron_mode' => 'in_process']);
        $this->travel(9)->minutes();
        $this->assertSame([], $cron->run(probeNow: false)['ran'], 'the next calls skip the mail queue');
        $this->travel(2)->minutes();
        $this->assertSame(['kasmin:mail:send'], $cron->run(probeNow: false)['ran'], 'after 10 minutes the mails go out again');
    }
}
