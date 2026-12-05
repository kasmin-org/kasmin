<?php

namespace Tests\Feature\Lists;

use App\Filament\Pages\EventListsPage;
use App\Filament\Resources\Letters\Widgets\PrintJobsWidget;
use App\Livewire\CampFolderJob;
use App\Livewire\NotificationBell;
use App\Models\ApiToken;
use App\Models\AuditEvent;
use App\Models\Event;
use App\Models\Form;
use App\Models\NotificationEvent;
use App\Models\Participation;
use App\Models\Person;
use App\Models\PrintJob;
use App\Models\Role;
use App\Support\Auth\Permissions;
use App\Support\Forms\Forms;
use App\Support\Install\Defaults;
use App\Support\Lists\CampFolder;
use App\Support\Lists\CampFolderJobs;
use App\Support\Mail\PrintJobs;
use App\Support\People\Guardianships;
use App\Support\Privacy\Privacy;
use App\Support\Settings;
use App\Support\System\SystemStatus;
use App\Support\System\TimeBudget;
use Filament\Notifications\Notification;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Illuminate\View\ViewException;
use Livewire\Livewire;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/**
 * 0.49 (review 0.48 / 1A): the camp folder of a larger camp is made in the background in blocks, like the letters PDF (0.46)
 * and by the same engine – by the lists page (it asks by itself), REST/MCP (continue) and the cron job, each block with the
 * rights of who started it. One job per event; the file is private, for who may see the safety data of the event, deleted
 * after a day, and every download is in the audit log. Here 2 children make a block (CampFolderJobs::$perBlock), and the
 * time budget is used up after every block, so that every request makes exactly one.
 */
class CampFolderInBackgroundTest extends TestCase
{
    use RefreshDatabase;

    private Person $admin;

    private Event $event;

    /** @var list<Person> */
    private array $children = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2027-06-01 12:00'));
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        $this->withoutMiddleware(AuthenticateSession::class);
        Storage::fake('local');
        $person = Person::factory()->create(['first_name' => 'Ada', 'last_name' => 'Admin', 'locale' => 'en']);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $this->admin = self::loginAddress($person->id, 'admin@example.org');
        $this->event = Event::query()->create(['title' => 'Camp 2027', 'starts_at' => '2027-08-01 09:00', 'ends_at' => '2027-08-08 16:00', 'status' => 'open']);
        $this->event->roles()->create(['role_key' => 'child', 'capacity' => 40]);
        $guardian = Person::factory()->create(['first_name' => 'Alex', 'last_name' => 'Ash', 'locale' => 'en', 'birth_date' => '1980-01-01']);
        $guardian->contactPoints()->create(['type' => 'phone', 'value' => '+43 1 234', 'is_primary' => true]);
        $sheet = Form::query()->where('key', 'safety_sheet')->with('fields')->firstOrFail();
        foreach (['Ann', 'Ben', 'Cat', 'Dan', 'Eve'] as $n => $name) {
            $child = Person::factory()->create(['first_name' => $name, 'last_name' => 'Ash', 'birth_date' => '2015-0'.($n + 1).'-03']);
            app(Guardianships::class)->add($child, $guardian, 'test');
            Participation::query()->create(['event_id' => $this->event->id, 'person_id' => $child->id, 'role_key' => 'child', 'status' => 'registered', 'registered_at' => now()]);
            app(Forms::class)->save($sheet, $child, ['diet' => 'none', 'allergies' => 'Nuts of '.$name, 'intolerances' => ':none', 'medical_needs' => ':none', 'swimmer' => 'yes'], null);
            $this->children[] = $child;
        }
        CampFolderJobs::$perBlock = 2;
        TimeBudget::$seconds = 0.0; // every request, every run of the cron job: one block
    }

    protected function tearDown(): void
    {
        CampFolderJobs::$perBlock = 30;
        TimeBudget::$seconds = null;
        parent::tearDown();
    }

    private function actAs(Person $person): void
    {
        $this->actingAs($person)->withSession(['two_factor_passed' => true]);
    }

    /** @param  array<string, string>  $permissions */
    private function role(string $key, array $permissions): Person
    {
        $role = Role::query()->create(['key' => $key, 'name' => ['en' => ucfirst($key)], 'is_admin' => true, 'permissions' => $permissions]);
        $person = Person::factory()->create(['locale' => 'en']);
        $acting = Auth::user();
        Auth::forgetUser(); // set up by the test, not by the person logged in
        $person->roleAssignments()->create(['role_id' => $role->id]);
        if ($acting !== null) {
            Auth::setUser($acting);
        }

        return self::loginAddress($person->id, $key.'@example.org');
    }

    /** The number of pages of a PDF: the /Count of its page tree and the page objects in it agree. */
    private static function pages(string $pdf): int
    {
        preg_match_all('#/Type /Page\b(?!s)#', $pdf, $objects);
        preg_match_all('#/Count (\d+)#', $pdf, $counts);
        $count = (int) max([0, ...array_map(intval(...), $counts[1])]);
        self::assertSame(count($objects[0]), $count, 'every page is in the page tree');

        return $count;
    }

    /** @param  TestResponse<Response>  $response */
    private static function file(TestResponse $response): string
    {
        $file = $response->baseResponse;
        self::assertInstanceOf(BinaryFileResponse::class, $file, 'a file from the disk, not from memory');

        return (string) file_get_contents($file->getFile()->getPathname());
    }

    private function url(string $path = ''): string
    {
        return '/api/v1/events/'.$this->event->public_id.'/camp-folder'.$path;
    }

    public function test_a_small_camp_at_once_a_larger_one_in_the_background_one_child_always_at_once(): void
    {
        $token = ApiToken::issue($this->admin, 'folder', ['events:read', 'health:read'])['plain'];
        $this->actAs($this->admin);
        // 5 children, 2 per block: the page offers "Make camp folder" (a POST), no link that makes it at once.
        Livewire::test(EventListsPage::class, ['event' => $this->event->id])->assertDontSeeHtml(route('admin.lists.folder', ['event' => $this->event->id]))
            ->assertSeeHtml('data-camp-folder-job');
        Livewire::test(CampFolderJob::class, ['event' => $this->event->id])->assertSee('More than 2 participants: the camp folder is made in the background')
            ->assertSeeHtml('wire:click="start"')->assertSee('Make camp folder')->assertDontSeeHtml('wire:poll');
        $this->get(route('admin.lists.folder', [$this->event]))->assertStatus(422)->assertSee('made in the background on the lists page');
        $this->withToken($token)->getJson($this->url())->assertStatus(422)->assertJson(['error' => 'too_large', 'participants' => 5, 'limit' => 2]);
        // The page of one child is made at once, on the page and over REST.
        $this->get(route('admin.lists.folder', [$this->event, $this->children[0]]))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->withToken($token)->get($this->url('?person='.$this->children[1]->public_id))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        // A small camp (one block) is still made at once.
        CampFolderJobs::$perBlock = 5;
        Livewire::test(EventListsPage::class, ['event' => $this->event->id])->assertSeeHtml(route('admin.lists.folder', ['event' => $this->event->id]))
            ->assertDontSeeHtml('data-camp-folder-job');
        $pdf = $this->get(route('admin.lists.folder', [$this->event]))->assertOk()->getContent();
        $this->assertSame(5, self::pages((string) $pdf));
        $this->withToken($token)->get($this->url())->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertSame(4, AuditEvent::query()->where('action', 'camp_folder.exported')->count(), 'every download that was made');
        $this->assertSame(0, PrintJob::query()->count());
        // No function needs more than 128 MB any more: no check of the camp folder in the system status (0.48 had one).
        $this->assertNull(collect(app(SystemStatus::class)->checks())->firstWhere('key', 'camp_folder'));
    }

    public function test_the_page_makes_the_folder_in_blocks_polls_and_offers_the_download(): void
    {
        $this->actAs($this->admin);
        // The message goes by itself after 10 s (as the letters PDF, review after 0.46.0).
        $part = Livewire::test(CampFolderJob::class, ['event' => $this->event->id])->call('start')->assertDispatched('print-jobs-changed')
            ->assertNotified(Notification::make()->title(__('lists.folder_jobs.started', ['count' => 5, 'blocks' => 3]))->body(__('lists.folder_jobs.started_hint'))->info()->duration(10000));
        $job = PrintJob::query()->sole();
        $this->assertSame([CampFolderJobs::KIND, 'running', 3, 1, 'page', $this->admin->id, $this->event->id], [$job->kind, $job->status, $job->blocks, $job->done, $job->channel, $job->created_by_id, $job->event_id]);
        $this->assertSame(array_map(fn (Person $p) => $p->id, $this->children), $job->person_ids, 'the people in the order of the pages (by name)');
        $this->assertSame([], $job->mail_ids);
        Storage::disk('local')->assertExists('print-jobs/'.$job->id.'/part-0.pdf');

        // The part of the page shows how far it is and asks by itself (Livewire poll), making a block with every question.
        $part->assertSee('Camp folder is being made … (block 2 of 3)')->assertSeeHtml('wire:poll.5s="tick"')->assertDontSeeHtml('wire:click="start"');
        $part->call('tick')->assertSee('block 3 of 3');
        $part->call('tick')->assertSee('Ready: 5 pages of 5 participants')->assertDontSeeHtml('wire:poll')->assertSee('Download camp folder')->assertSee('Make it again');
        $job->refresh();
        $this->assertSame(['done', 3, null, 5, 0, 5], [$job->status, $job->done, $job->running_key, $job->stats['children'] ?? null, $job->stats['without_sheet'] ?? null, $job->stats['pages'] ?? null]);
        Storage::disk('local')->assertMissing('print-jobs/'.$job->id.'/part-0.pdf');
        $this->assertTrue($job->expires_at?->eq(now()->addHours(PrintJobs::KEEP_HOURS)));

        // One file with a page per child; the download is in the audit log without values.
        $download = $this->get(route('admin.lists.folder-job', $job))->assertOk()->assertDownload('Camp-2027-Camp-folder.pdf')->assertHeader('Cache-Control', 'no-store, private');
        $pdf = (string) $download->streamedContent();
        $this->assertSame(5, self::pages($pdf));
        $audit = AuditEvent::query()->where('action', 'camp_folder.exported')->sole();
        $this->assertEquals(['event_id' => $this->event->id, 'job' => $job->id, 'pages' => 5], array_intersect_key((array) $audit->meta, array_flip(['event_id', 'job', 'pages'])));
        $this->assertStringNotContainsString('Nuts', (string) json_encode($audit->getAttributes()));
        $this->assertStringNotContainsString('Ann', (string) json_encode($job->getAttributes()), 'the job keeps ids, no names or health data');
    }

    public function test_the_cron_job_and_rest_go_on_with_a_job_of_the_page_and_the_starter_is_notified_at_the_bell(): void
    {
        $this->actAs($this->admin);
        Livewire::test(CampFolderJob::class, ['event' => $this->event->id])->call('start');
        $job = PrintJob::query()->sole();
        $this->assertSame(0, NotificationEvent::query()->whereNotNull('person_id')->count());
        Livewire::test(NotificationBell::class)->assertSeeHtml('wire:poll.15s'); // the bell asks while the folder is made
        // Page closed: the cron job makes one block per run (here), with the rights of who started it.
        Auth::forgetUser();
        Artisan::call('kasmin:continue');
        $this->assertSame(2, $job->refresh()->done);
        $this->assertNull(Auth::user(), 'the context of the cron job is restored');
        $token = ApiToken::issue($this->admin, 'script', ['events:read', 'health:read'])['plain'];
        $this->withToken($token)->postJson('/api/v1/camp-folder/jobs/'.$job->id.'/continue')->assertOk()->assertJsonPath('data.status', 'done')->assertJsonPath('data.children', 5);

        // "Camp folder ready" at the bell of the starter, with the download; seen with the download.
        $notice = NotificationEvent::query()->whereNotNull('person_id')->sole();
        $this->assertSame([$this->admin->id, PrintJobs::TOPIC, 'Camp folder ready: Camp 2027, 5 pages – download', route('admin.lists.folder-job', $job)], [$notice->person_id, $notice->topic, $notice->summary, $notice->url]);
        $this->actAs($this->admin);
        Livewire::test(NotificationBell::class)->assertSee('Camp folder ready: Camp 2027, 5 pages')->assertDontSeeHtml('wire:poll');
        $this->get((string) $notice->url)->assertOk();
        $this->assertNotNull($notice->refresh()->read_at);
    }

    public function test_one_job_per_event_a_double_click_or_a_second_person_gets_the_running_job(): void
    {
        CampFolderJobs::$perBlock = 1; // 5 blocks: every request below makes one
        $this->actAs($this->admin);
        Livewire::test(CampFolderJob::class, ['event' => $this->event->id])->call('start');
        Livewire::test(CampFolderJob::class, ['event' => $this->event->id])->call('start');
        $officer = $this->role('folder_officer', ['safety' => 'view', 'events' => 'view']);
        $this->actAs($officer);
        Livewire::test(CampFolderJob::class, ['event' => $this->event->id])->assertSee('block 3 of 5')->call('start');
        $token = ApiToken::issue($this->admin, 'script', ['events:read', 'health:read'])['plain'];
        $this->withToken($token)->postJson($this->url('/jobs'))->assertStatus(202)->assertJsonPath('data.id', PrintJob::query()->sole()->id)->assertJsonPath('data.block', 5);
        Artisan::call('kasmin:continue');
        $job = PrintJob::query()->sole();
        $this->assertSame([$officer->id], $job->watchers, 'the second person is told as well');
        $this->assertSame('done', $job->status, 'every request made the next block');
        $this->assertEqualsCanonicalizing([$this->admin->id, $officer->id], NotificationEvent::query()->whereNotNull('person_id')->pluck('person_id')->map(fn ($id) => (int) $id)->all());
        // Another event has a job of its own.
        $other = Event::query()->create(['title' => 'Autumn camp', 'starts_at' => '2027-10-01 09:00', 'ends_at' => '2027-10-03 16:00', 'status' => 'open']);
        Participation::query()->create(['event_id' => $other->id, 'person_id' => $this->children[0]->id, 'role_key' => 'child', 'status' => 'registered', 'registered_at' => now()]);
        $this->withToken($token)->postJson('/api/v1/events/'.$other->public_id.'/camp-folder/jobs')->assertCreated()->assertJsonPath('data.children', 1);
        $this->assertSame(2, PrintJob::query()->count());
    }

    public function test_every_block_uses_the_rights_of_the_starter(): void
    {
        $officer = $this->role('folder_officer', ['safety' => 'view', 'events' => 'view']);
        $this->actAs($officer);
        Livewire::test(CampFolderJob::class, ['event' => $this->event->id])->call('start');
        $job = PrintJob::query()->sole();
        // Who may not see the safety data gets nothing: no start, no download, no part of the page.
        $helper = $this->role('event_helper', ['events' => 'view']);
        $this->actAs($helper);
        Livewire::test(CampFolderJob::class, ['event' => $this->event->id])->assertDontSee('Camp folder')->call('start')->assertForbidden();
        $this->get(route('admin.lists.folder-job', $job))->assertForbidden();
        // The starter loses the safety data: the next block (here by the cron job) ends the job, its files go.
        Auth::forgetUser();
        DB::table('role_assignments')->where('person_id', $officer->id)->delete();
        Permissions::forget();
        Artisan::call('kasmin:continue');
        $job->refresh();
        $this->assertSame(['failed', null], [$job->status, $job->running_key]);
        $this->assertSame('The person who started this camp folder may not see the safety data of the event any more.', $job->error);
        Storage::disk('local')->assertMissing('print-jobs/'.$job->id);
        $this->assertSame(['The camp folder of Camp 2027 could not be made – see “Lists”'], NotificationEvent::query()->where('person_id', $officer->id)->pluck('summary')->all());

        // A token that loses the switch for health data (or is revoked) ends its job as well.
        $issued = ApiToken::issue($this->admin, 'script', ['events:read', 'health:read']);
        $this->withToken($issued['plain'])->postJson($this->url('/jobs'))->assertStatus(202);
        $api = PrintJob::query()->latest('id')->firstOrFail();
        $this->assertSame(['api', $issued['token']->id, null], [$api->channel, $api->api_token_id, $api->created_by_id]);
        $issued['token']->forceFill(['safety_data' => false])->save();
        Artisan::call('kasmin:continue');
        $this->assertSame(['failed', 'The API token that started this camp folder may not read health data any more.'], [$api->refresh()->status, $api->error]);
    }

    public function test_rest_starts_follows_continues_and_downloads_a_job(): void
    {
        $token = ApiToken::issue($this->admin, 'script', ['events:read', 'health:read'])['plain'];
        $start = $this->withToken($token)->postJson($this->url('/jobs'))->assertStatus(202)
            ->assertJson(['data' => ['kind' => 'camp_folder', 'event' => $this->event->public_id, 'status' => 'running', 'block' => 2, 'blocks' => 3, 'people' => 5, 'file_available' => false]]);
        $id = (int) $start->json('data.id');
        $this->withToken($token)->getJson('/api/v1/camp-folder/jobs/'.$id)->assertOk()->assertJsonPath('data.status', 'running');
        $this->withToken($token)->getJson('/api/v1/camp-folder/jobs/'.$id.'/download')->assertStatus(409);
        $this->withToken($token)->postJson('/api/v1/camp-folder/jobs/'.$id.'/continue')->assertStatus(202);
        $this->withToken($token)->postJson('/api/v1/camp-folder/jobs/'.$id.'/continue')->assertOk()->assertJsonPath('data.status', 'done')->assertJsonPath('data.pages', 5);
        $this->assertSame(5, self::pages(self::file($this->withToken($token)->get('/api/v1/camp-folder/jobs/'.$id.'/download')->assertOk())));
        $this->assertSame(['api'], AuditEvent::query()->where('action', 'camp_folder.exported')->get()->map(fn (AuditEvent $e) => $e->meta['channel'] ?? null)->all());
        // Without health:read: nothing – not the start, not the status, not the file; the letters never give it.
        $plain = ApiToken::issue($this->admin, 'no health', ['events:read', 'mail:read', 'finance:read'])['plain'];
        $this->withToken($plain)->postJson($this->url('/jobs'))->assertForbidden();
        $this->withToken($plain)->getJson('/api/v1/camp-folder/jobs/'.$id)->assertForbidden();
        $this->withToken($plain)->getJson('/api/v1/camp-folder/jobs/'.$id.'/download')->assertForbidden();
        $this->withToken($plain)->getJson('/api/v1/letters/jobs/'.$id)->assertNotFound();
        $this->withToken($plain)->getJson('/api/v1/letters/jobs/'.$id.'/download')->assertNotFound();
        $this->withToken($plain)->postJson('/api/v1/letters/jobs/'.$id.'/printed')->assertForbidden();
        $this->withToken(ApiToken::issue($this->admin, 'w', ['mail:write', 'mail:read'])['plain'])->postJson('/api/v1/letters/jobs/'.$id.'/printed')->assertNotFound();
        // After a day the file is gone: 410.
        $this->travel(PrintJobs::KEEP_HOURS + 1)->hours();
        Artisan::call('kasmin:continue');
        $this->withToken($token)->getJson('/api/v1/camp-folder/jobs/'.$id.'/download')->assertStatus(410)->assertJsonPath('data.status', 'expired');
        // An event without participants has no camp folder.
        $empty = Event::query()->create(['title' => 'Empty', 'starts_at' => '2027-09-01 09:00', 'ends_at' => '2027-09-02 16:00', 'status' => 'open']);
        $this->withToken($token)->postJson('/api/v1/events/'.$empty->public_id.'/camp-folder/jobs')->assertStatus(422)->assertJsonPath('message', 'Nobody takes part in this event: there is no camp folder.');
    }

    public function test_the_letters_page_and_its_download_never_show_a_camp_folder(): void
    {
        $this->actAs($this->admin);
        Livewire::test(CampFolderJob::class, ['event' => $this->event->id])->call('start');
        $job = PrintJob::query()->sole();
        $this->assertFalse(PrintJobs::maySee($job, true));
        $this->assertSame([], PrintJobs::forPerson($this->admin, true)->all());
        Livewire::test(PrintJobsWidget::class)->assertDontSee('block');
        $this->get(route('admin.print-jobs.download', $job))->assertForbidden();
    }

    public function test_mcp_passes_start_status_and_continue_through_to_rest_only_with_the_ai_processing_of_all_data(): void
    {
        Settings::set('ai_processing', 'all');
        $mcp = ApiToken::issue($this->admin, 'assistant', ['events:read', 'health:read'], true)['plain'];
        $call = function (string $name, array $arguments) use ($mcp): array {
            $response = $this->withToken($mcp)->withHeaders(['Accept' => 'application/json, text/event-stream', 'MCP-Protocol-Version' => '2025-06-18'])
                ->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $name, 'arguments' => $arguments]])->assertOk();

            return ['error' => (bool) $response->json('result.isError'), 'text' => (string) $response->json('result.content.0.text')];
        };
        $start = $call('start_camp_folder', ['id' => $this->event->public_id]);
        $this->assertFalse($start['error'], $start['text']);
        $job = (array) (json_decode($start['text'], true)['data'] ?? []);
        $this->assertSame(['running', 2, 3], [$job['status'] ?? null, $job['block'] ?? null, $job['blocks'] ?? null]);
        $this->assertSame('mcp', PrintJob::query()->sole()->channel);
        $this->assertStringContainsString('"status":"running"', $call('get_camp_folder', ['id' => $job['id']])['text']);
        $call('continue_camp_folder', ['id' => $job['id']]);
        $this->assertStringContainsString('"status":"done"', $call('continue_camp_folder', ['id' => $job['id']])['text']);
        // Without the AI processing of all data the MCP token may not read health data: the cron job ends its job as well.
        $this->withToken($mcp)->postJson($this->url('/jobs')); // a new job of the same token (the first one is done)
        Settings::set('ai_processing', 'non_confidential');
        $this->withToken($mcp)->postJson($this->url('/jobs'))->assertForbidden(); // the tool is not even offered then
        Artisan::call('kasmin:continue');
        $this->assertSame('failed', PrintJob::query()->latest('id')->firstOrFail()->status);
    }

    public function test_a_child_who_left_or_has_no_sheet_gets_no_page_and_anonymising_ends_the_folder(): void
    {
        $token = ApiToken::issue($this->admin, 'script', ['events:read', 'health:read'])['plain'];
        $id = (int) $this->withToken($token)->postJson($this->url('/jobs'))->assertStatus(202)->json('data.id');
        // Cat leaves the camp after the start: no page (counted with those without a safety sheet).
        $this->event->participations()->where('person_id', $this->children[2]->id)->update(['status' => 'cancelled']);
        $this->withToken($token)->postJson('/api/v1/camp-folder/jobs/'.$id.'/continue');
        $done = $this->withToken($token)->postJson('/api/v1/camp-folder/jobs/'.$id.'/continue')->assertOk();
        $this->assertSame(['done', 4, 1, 4], [$done->json('data.status'), $done->json('data.children'), $done->json('data.without_sheet'), $done->json('data.pages')]);
        $file = (string) PrintJob::query()->findOrFail($id)->file;
        Storage::disk('local')->assertExists($file);

        // Anonymising a child of the file deletes it at once (name and health data), a running folder fails.
        $again = (int) $this->withToken($token)->postJson($this->url('/jobs'))->json('data.id');
        $this->actAs($this->admin);
        app(Privacy::class)->anonymise($this->children[0], 'request');
        $this->assertSame('expired', PrintJob::query()->findOrFail($id)->status);
        Storage::disk('local')->assertMissing($file);
        $this->assertSame(['failed', 'A person of this camp folder was anonymised; make the camp folder again.'], [PrintJob::query()->findOrFail($again)->status, PrintJob::query()->findOrFail($again)->error]);
    }

    /**
     * Review before 0.49: every page of a child names its legal guardian with phone and e-mail (and their emergency
     * contacts). Anonymising only the guardian left them in the finished file for a day, and a running folder printed them
     * on the blocks made before.
     */
    public function test_anonymising_a_legal_guardian_ends_the_folders_with_their_name_and_phone(): void
    {
        $token = ApiToken::issue($this->admin, 'script', ['events:read', 'health:read'])['plain'];
        $id = (int) $this->withToken($token)->postJson($this->url('/jobs'))->assertStatus(202)->json('data.id');
        $this->withToken($token)->postJson('/api/v1/camp-folder/jobs/'.$id.'/continue');
        $this->withToken($token)->postJson('/api/v1/camp-folder/jobs/'.$id.'/continue')->assertOk()->assertJsonPath('data.status', 'done');
        $file = (string) PrintJob::query()->findOrFail($id)->file;
        $again = (int) $this->withToken($token)->postJson($this->url('/jobs'))->assertStatus(202)->json('data.id');
        // A camp folder without this guardian stays.
        $other = Event::query()->create(['title' => 'Autumn camp', 'starts_at' => '2027-10-01 09:00', 'ends_at' => '2027-10-03 16:00', 'status' => 'open']);
        $stranger = Person::factory()->create(['first_name' => 'Zoe', 'last_name' => 'Zed', 'birth_date' => '2015-01-01']);
        Participation::query()->create(['event_id' => $other->id, 'person_id' => $stranger->id, 'role_key' => 'child', 'status' => 'registered', 'registered_at' => now()]);
        app(Forms::class)->save(Form::query()->where('key', 'safety_sheet')->with('fields')->firstOrFail(), $stranger, ['diet' => 'none', 'allergies' => ':none', 'intolerances' => ':none', 'medical_needs' => ':none', 'swimmer' => 'yes'], null);
        $own = (int) $this->withToken($token)->postJson('/api/v1/events/'.$other->public_id.'/camp-folder/jobs')->assertCreated()->json('data.id');

        $this->actAs($this->admin);
        $alex = Person::query()->where('first_name', 'Alex')->firstOrFail();
        // A legal guardian of children is anonymised only after its guardianships ended (review 0.44, 4B).
        $alex->wards()->get()->each(fn (Person $kid) => app(Guardianships::class)->end($kid, $alex, 'test'));
        app(Privacy::class)->anonymise($alex, 'request');
        $this->assertSame('expired', PrintJob::query()->findOrFail($id)->status);
        Storage::disk('local')->assertMissing($file);
        $this->assertSame(['failed', 'A person of this camp folder was anonymised; make the camp folder again.'], [PrintJob::query()->findOrFail($again)->status, PrintJob::query()->findOrFail($again)->error]);
        $this->assertSame('done', PrintJob::query()->findOrFail($own)->status);
    }

    /** Starts the camp folder over REST and makes it to the end (three blocks of two). */
    private function made(string $token): PrintJob
    {
        $id = (int) $this->withToken($token)->postJson($this->url('/jobs'))->assertStatus(202)->json('data.id');
        $this->withToken($token)->postJson('/api/v1/camp-folder/jobs/'.$id.'/continue');
        $this->withToken($token)->postJson('/api/v1/camp-folder/jobs/'.$id.'/continue')->assertOk()->assertJsonPath('data.status', 'done');

        return PrintJob::query()->findOrFail($id);
    }

    /** Review 0.49 / 7B (feedback round 02e): the people of a job are kept only while it is made, then only their number. */
    public function test_a_job_forgets_its_people_when_it_ends_and_keeps_their_number(): void
    {
        $token = ApiToken::issue($this->admin, 'script', ['events:read', 'health:read'])['plain'];
        $id = (int) $this->withToken($token)->postJson($this->url('/jobs'))->assertStatus(202)->json('data.id');
        $this->assertCount(5, (array) PrintJob::query()->findOrFail($id)->person_ids, 'needed while it is made');
        $this->withToken($token)->postJson('/api/v1/camp-folder/jobs/'.$id.'/continue');
        $this->withToken($token)->postJson('/api/v1/camp-folder/jobs/'.$id.'/continue')->assertOk()->assertJsonPath('data.status', 'done')->assertJsonPath('data.people', 5);
        $job = PrintJob::query()->findOrFail($id);
        $this->assertSame([null, 5], [$job->person_ids, $job->stats['people'] ?? null]);
        $this->withToken($token)->getJson('/api/v1/camp-folder/jobs/'.$id)->assertOk()->assertJsonPath('data.people', 5);

        // A failed job as well (anonymising a child ends the running one).
        $again = (int) $this->withToken($token)->postJson($this->url('/jobs'))->json('data.id');
        $this->actAs($this->admin);
        app(Privacy::class)->anonymise($this->children[4], 'request');
        $failed = PrintJob::query()->findOrFail($again);
        $this->assertSame(['failed', null, 5], [$failed->status, $failed->person_ids, $failed->stats['people'] ?? null]);
        $this->assertSame('expired', PrintJob::query()->findOrFail($id)->status, 'the finished one goes too: the child is registered for its event');

        // Jobs that ended before the update forget their people with the migration.
        $old = PrintJob::query()->findOrFail($id);
        $old->forceFill(['person_ids' => [1, 2, 3], 'stats' => ['children' => 3]])->save();
        $running = PrintJob::query()->create(['kind' => CampFolderJobs::KIND, 'event_id' => $this->event->id, 'status' => PrintJobs::RUNNING, 'person_ids' => [7, 8], 'mail_ids' => [], 'blocks' => 1, 'done' => 0, 'stats' => []]);
        (require database_path('migrations/2028_01_05_000200_forget_the_people_of_finished_camp_folders.php'))->up();
        $old->refresh();
        $this->assertSame([null, 3, 3], [$old->person_ids, $old->stats['people'] ?? null, $old->stats['children'] ?? null]);
        $this->assertSame([7, 8], $running->refresh()->person_ids, 'a running job still needs them');
    }

    /** Review 0.49 / 8B: "Make it again" – the file of the folder before goes as soon as the new one is done, not a day later. */
    public function test_a_new_folder_of_the_event_deletes_the_file_of_the_one_before_once_it_is_done(): void
    {
        $token = ApiToken::issue($this->admin, 'script', ['events:read', 'health:read'])['plain'];
        $first = $this->made($token);
        $id = (int) $this->withToken($token)->postJson($this->url('/jobs'))->assertStatus(202)->json('data.id');
        $this->withToken($token)->postJson('/api/v1/camp-folder/jobs/'.$id.'/continue');
        // While the new one is made, the one before can still be downloaded.
        $this->assertSame('done', $first->refresh()->status);
        Storage::disk('local')->assertExists((string) $first->file);
        $this->withToken($token)->postJson('/api/v1/camp-folder/jobs/'.$id.'/continue')->assertOk()->assertJsonPath('data.status', 'done');
        $this->assertSame(['expired', null], [$first->refresh()->status, $first->file]);
        Storage::disk('local')->assertMissing('print-jobs/'.$first->id);
        $new = PrintJob::query()->findOrFail($id);
        Storage::disk('local')->assertExists((string) $new->file);
        $this->assertSame($new->id, CampFolderJobs::latest($this->event)?->id);

        // The folder of another event stays.
        $other = Event::query()->create(['title' => 'Autumn camp', 'starts_at' => '2027-10-01 09:00', 'ends_at' => '2027-10-03 16:00', 'status' => 'open']);
        Participation::query()->create(['event_id' => $other->id, 'person_id' => $this->children[0]->id, 'role_key' => 'child', 'status' => 'registered', 'registered_at' => now()]);
        $own = (int) $this->withToken($token)->postJson('/api/v1/events/'.$other->public_id.'/camp-folder/jobs')->assertCreated()->json('data.id');
        $this->assertSame(['done', 'done'], [PrintJob::query()->findOrFail($own)->status, $new->refresh()->status]);
    }

    /** Review 0.49 / 9B: deleting the event deletes the files of its camp folders at once, not at the next run of the cron job. */
    public function test_deleting_the_event_deletes_the_files_of_its_folders_at_once(): void
    {
        $token = ApiToken::issue($this->admin, 'script', ['events:read', 'health:read'])['plain'];
        $done = $this->made($token);
        $running = (int) $this->withToken($token)->postJson($this->url('/jobs'))->assertStatus(202)->json('data.id');
        Storage::disk('local')->assertExists((string) $done->file);
        Storage::disk('local')->assertExists('print-jobs/'.$running.'/part-0.pdf');
        $other = Event::query()->create(['title' => 'Autumn camp', 'starts_at' => '2027-10-01 09:00', 'ends_at' => '2027-10-03 16:00', 'status' => 'open']);
        Participation::query()->create(['event_id' => $other->id, 'person_id' => $this->children[0]->id, 'role_key' => 'child', 'status' => 'registered', 'registered_at' => now()]);
        $kept = PrintJob::query()->findOrFail((int) $this->withToken($token)->postJson('/api/v1/events/'.$other->public_id.'/camp-folder/jobs')->assertCreated()->json('data.id'));

        $this->event->participations()->delete();
        DB::transaction(fn () => $this->event->delete());
        $this->assertSame(0, PrintJob::query()->where('event_id', $this->event->id)->count());
        Storage::disk('local')->assertMissing('print-jobs/'.$done->id);
        Storage::disk('local')->assertMissing('print-jobs/'.$running);
        Storage::disk('local')->assertExists((string) $kept->file);

        // A deletion that is rolled back keeps the files.
        $folder = $this->withToken($token)->postJson('/api/v1/events/'.$other->public_id.'/camp-folder/jobs')->json('data.id');
        try {
            DB::transaction(function () use ($other) {
                $other->participations()->delete();
                $other->delete();
                throw new \RuntimeException('changed my mind');
            });
        } catch (\RuntimeException) {
        }
        $this->assertTrue(Event::query()->whereKey($other->id)->exists());
        Storage::disk('local')->assertExists((string) PrintJob::query()->findOrFail((int) $folder)->file);
    }

    /**
     * Review before 0.49: a database error in the template of a block comes wrapped (ViewException) and repeats the SQL with
     * its values. The job kept that message as its error – on the lists page, in REST and MCP –; now only the SQLSTATE, as for
     * a database error that comes by itself (letters PDF, 0.46).
     */
    public function test_a_wrapped_database_error_fails_the_job_without_the_values(): void
    {
        $query = new QueryException('sqlite', 'select * from form_responses where note = ?', ['Nuts of Ann'], new \PDOException('SQLSTATE[HY000]: General error: disk I/O error'));
        $this->partialMock(CampFolder::class, fn ($mock) => $mock->shouldReceive('block')->andThrow(new ViewException($query->getMessage().' (View: camp-folder.blade.php)', 0, 1, __FILE__, __LINE__, $query)));
        $token = ApiToken::issue($this->admin, 'script', ['events:read', 'health:read'])['plain'];
        $answer = $this->withToken($token)->postJson($this->url('/jobs'))->assertCreated()->assertJsonPath('data.status', 'failed');
        $this->assertStringNotContainsString('Nuts', (string) $answer->json('data.error'));
        $this->assertStringContainsString('Database error (SQLSTATE', (string) PrintJob::query()->sole()->error);
    }

    public function test_a_block_stopped_three_times_without_an_end_fails(): void
    {
        $token = ApiToken::issue($this->admin, 'script', ['events:read', 'health:read'])['plain'];
        $id = (int) $this->withToken($token)->postJson($this->url('/jobs'))->json('data.id');
        $job = PrintJob::query()->findOrFail($id);
        // The hoster stopped the process three times in block 2 (as if it never came back).
        $job->forceFill(['stats' => [...(array) $job->stats, 'attempt' => ['done' => 1, 'count' => PrintJobs::ATTEMPTS]]])->save();
        $this->withToken($token)->postJson('/api/v1/camp-folder/jobs/'.$id.'/continue')->assertOk()->assertJsonPath('data.status', 'failed');
        $this->assertStringContainsString('Block 2 of 3 was stopped 3 times', (string) $job->refresh()->error);
        Storage::disk('local')->assertMissing('print-jobs/'.$id);
    }
}
