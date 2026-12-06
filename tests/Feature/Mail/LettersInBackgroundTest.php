<?php

namespace Tests\Feature\Mail;

use App\Filament\Resources\Letters\Pages\ListLetters;
use App\Filament\Resources\Letters\Widgets\PrintJobsWidget;
use App\Livewire\NotificationBell;
use App\Mcp\ApiTool;
use App\Mcp\Tools\DownloadLettersPdf;
use App\Mcp\Tools\GetLettersPdf;
use App\Models\ApiToken;
use App\Models\AuditEvent;
use App\Models\NotificationEvent;
use App\Models\NotificationSubscription;
use App\Models\OutgoingMail;
use App\Models\Person;
use App\Models\PrintJob;
use App\Models\Role;
use App\Support\Api\ApiContext;
use App\Support\Auth\Permissions;
use App\Support\Finance\Invoices;
use App\Support\Install\Defaults;
use App\Support\Mail\Composer;
use App\Support\Mail\Labels;
use App\Support\Mail\Letters;
use App\Support\Mail\Notifier;
use App\Support\Mail\PrintJobs;
use App\Support\Privacy\Privacy;
use App\Support\Settings;
use App\Support\System\TimeBudget;
use Filament\Notifications\Notification;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Laravel\Mcp\Response as McpResponse;
use Livewire\Livewire;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/**
 * 0.46 (B10): a letters PDF or the address labels of more than 40 letters are made in the background, in blocks of 40, and
 * joined into one file – by the page "To print" (it asks by itself), by REST/MCP (continue) and by the cron job, each block
 * with the rights of who started it. One job per selection; the file is private, for who may see its letters, and deleted
 * after a day; the bell tells the starter when it is ready. Here 2 letters make a block (Letters::$perPdf), and the time
 * budget is used up after every block, so that every request makes exactly one.
 */
class LettersInBackgroundTest extends TestCase
{
    use RefreshDatabase;

    private Person $admin;

    private Person $kim;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2027-03-01 12:00'));
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        Settings::set('ai_processing', 'non_confidential');
        Settings::set('organisation_iban', 'AT61 1904 3002 3457 3201');
        $this->withoutMiddleware(AuthenticateSession::class);
        Storage::fake('local');
        $person = Person::factory()->create(['first_name' => 'Ada', 'last_name' => 'Admin', 'locale' => 'en']);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $this->admin = self::loginAddress($person->id, 'admin@example.org');
        $this->kim = Person::factory()->create(['first_name' => 'Kim', 'last_name' => 'Krause', 'birth_date' => '1950-04-01', 'locale' => 'en',
            'street' => 'Garden lane 4', 'postal_code' => '1234', 'city' => 'Hilltown', 'country' => 'AT', 'postal_mail' => true]);
        Letters::$perPdf = 2;
        TimeBudget::$seconds = 0.0; // every request, every run of the cron job: one block
    }

    protected function tearDown(): void
    {
        Letters::$perPdf = 40;
        Labels::$perPdf = 200;
        TimeBudget::$seconds = null;
        parent::tearDown();
    }

    private function actAs(Person $person): void
    {
        $this->actingAs($person)->withSession(['two_factor_passed' => true]);
    }

    /** @return list<int> the ids of n letters to Kim */
    private function letters(int $n): array
    {
        $ids = [];
        for ($i = 0; $i < $n; $i++) {
            $ids[] = (int) app(Composer::class)->queue('application_welcome', $this->kim)?->id;
        }

        return $ids;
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

    public function test_up_to_forty_letters_at_once_more_in_the_background(): void
    {
        Letters::$perPdf = 40;
        $this->assertFalse(PrintJobs::inBackground(40));
        $this->assertTrue(PrintJobs::inBackground(41));
        $this->assertSame([[0, 40], [40, 80], [80, 120]], PrintJobs::bounds('letters', 120, []));
        $this->assertSame([[0, 40], [40, 41]], PrintJobs::bounds('letters', 41, []));
        // Labels: whole sheets of at most 200 labels (3 × 8: 192), the first one from the start label on.
        $this->assertSame([[0, 192], [192, 250]], PrintJobs::bounds('labels', 250, ['layout' => '3x8', 'start' => 1]));
        $this->assertSame([[0, 188], [188, 250]], PrintJobs::bounds('labels', 250, ['layout' => '3x8', 'start' => 5]));
        $this->assertSame([[0, 196], [196, 250]], PrintJobs::bounds('labels', 250, ['layout' => '2x7', 'start' => 1]));
        // Another block in the same request only when it fits into the memory left (a fifth of memory_limit to spare).
        $limit = (string) ini_get('memory_limit');
        try {
            ini_set('memory_limit', (intdiv(memory_get_usage(), 1048576) + 200).'M');
            $this->assertTrue(PrintJobs::fitsInMemory(40 * 1048576));
            $this->assertFalse(PrintJobs::fitsInMemory(190 * 1048576));
        } finally {
            ini_set('memory_limit', $limit);
        }
    }

    public function test_the_page_makes_the_pdf_in_blocks_polls_and_offers_the_download(): void
    {
        $ids = $this->letters(5);
        $this->actAs($this->admin);
        // The message goes by itself after 10 s (review after 0.46.0: it stayed and covered the bell on phone and desktop).
        Livewire::test(ListLetters::class)->callAction('print_all', ['mark' => true])->assertNotified(Notification::make()
            ->title(__('letters.jobs.started_letters', ['count' => 5, 'blocks' => 3]))->body(__('letters.jobs.started_hint'))->info()->duration(10000));
        $job = PrintJob::query()->sole();
        $this->assertSame(['running', 3, 1, 'page', $this->admin->id], [$job->status, $job->blocks, $job->done, $job->channel, $job->created_by_id]);
        $this->assertSame($ids, $job->mail_ids);
        Storage::disk('local')->assertExists('print-jobs/'.$job->id.'/part-0.pdf');

        // The page shows how far it is and asks by itself (Livewire poll), making a block with every question.
        $widget = Livewire::test(PrintJobsWidget::class)->assertSee('PDF is being made … (block 2 of 3)')->assertSeeHtml('wire:poll.5s="tick"');
        $widget->call('tick')->assertSee('block 3 of 3');
        $widget->call('tick')->assertSee('Ready: 5 letters')->assertDontSeeHtml('wire:poll')->assertSee('Download');
        $job->refresh();
        $this->assertSame(['done', 3, null], [$job->status, $job->done, $job->running_key]);
        Storage::disk('local')->assertMissing('print-jobs/'.$job->id.'/part-0.pdf');
        $this->assertSame(5, count($job->stats['printed'] ?? []));
        $this->assertTrue($job->expires_at?->eq(now()->addHours(PrintJobs::KEEP_HOURS)));

        // One file with every letter; the letters are still waiting: the download marks nothing (0.46.1, the button does).
        $this->assertSame(5, Letters::waiting()->count());
        $download = $this->get(route('admin.print-jobs.download', $job))->assertOk()->assertDownload('letters-2027-03-01.pdf');
        $pdf = (string) $download->streamedContent();
        $this->assertStringStartsWith('%PDF-', $pdf);
        $this->assertSame(5, self::pages($pdf), 'one page per letter, in one file');
        $this->assertSame(5, Letters::waiting()->count());
    }

    public function test_the_cron_job_and_rest_go_on_with_a_job_of_the_page_and_the_starter_is_notified_at_the_bell(): void
    {
        $this->letters(5);
        $this->actAs($this->admin);
        Livewire::test(ListLetters::class)->callAction('print_all', ['mark' => false]);
        $job = PrintJob::query()->sole();
        $this->assertSame(0, NotificationEvent::query()->count());
        // Page closed: the cron job makes one block per run (here), with the rights of who started it.
        Auth::forgetUser();
        Artisan::call('kasmin:continue');
        $this->assertSame(2, $job->refresh()->done);
        $this->assertNull(Auth::user(), 'the context of the cron job is restored');
        // REST continue of another token goes on as well.
        $token = ApiToken::issue($this->admin, 'script', ['mail:read'])['plain'];
        $this->withToken($token)->postJson('/api/v1/letters/jobs/'.$job->id.'/continue')->assertOk()->assertJsonPath('data.status', 'done')->assertJsonPath('data.letters', 5);

        // The starter gets a notification at the bell with the download (it was not done in the click).
        $notice = NotificationEvent::query()->sole();
        $this->assertSame([$this->admin->id, PrintJobs::TOPIC, 'Letters PDF ready: 5 letters – download', route('admin.print-jobs.download', $job)], [$notice->person_id, $notice->topic, $notice->summary, $notice->url]);
        $this->actAs($this->admin);
        Livewire::test(NotificationBell::class)->assertSee('Letters PDF ready: 5 letters')->assertSeeHtml('Notifications, 1 new')->assertDontSeeHtml('wire:poll')
            ->call('markRead')->assertSeeHtml('aria-label="Notifications"');
        $this->assertNotNull($notice->refresh()->read_at);
        $this->get('/admin/notifications')->assertOk()->assertSee('Letters PDF ready: 5 letters');
        // Nobody else sees it; it is no topic of digests.
        $other = $this->role('letter_reader', ['mailings' => 'edit', 'people' => 'view']);
        $this->actAs($other);
        Livewire::test(NotificationBell::class)->assertDontSee('Letters PDF ready')->assertSee('Nothing for you yet');
        $this->assertSame(0, Notifier::unread($other)->count());
        $this->assertNotContains(PrintJobs::TOPIC, NotificationSubscription::TOPICS);
    }

    public function test_the_bell_polls_only_while_a_pdf_of_the_person_is_made(): void
    {
        $this->letters(3);
        $this->actAs($this->admin);
        $bell = Livewire::test(NotificationBell::class)->assertDontSeeHtml('wire:poll');
        Livewire::test(ListLetters::class)->callAction('print_all', ['mark' => false])->assertDispatched('print-jobs-changed');
        // The bell of the same page starts to poll when the page tells that a PDF was started (review 0.46).
        $bell->dispatch('print-jobs-changed')->assertSeeHtml('wire:poll.15s');
        Livewire::test(NotificationBell::class)->assertSeeHtml('wire:poll.15s');
        $this->get('/admin/letters')->assertOk()->assertSeeHtml('aria-label="Notifications"')->assertSeeHtml('wire:poll.15s');
    }

    public function test_a_double_click_or_a_second_person_gets_the_running_job(): void
    {
        $this->letters(5);
        $this->actAs($this->admin);
        Livewire::test(ListLetters::class)->callAction('print_all', ['mark' => false]);
        Livewire::test(ListLetters::class)->callAction('print_all', ['mark' => false]);
        $this->assertSame(1, PrintJob::query()->count(), 'a second click: the same job');
        $job = PrintJob::query()->sole();
        $this->assertSame(2, $job->done, 'the second click made the next block of it');
        // The database refuses a second running job of the same selection, also when two requests meet.
        try {
            PrintJob::query()->create(['kind' => 'letters', 'status' => 'running', 'running_key' => $job->running_key, 'mail_ids' => $job->mail_ids]);
            $this->fail('one running job per selection');
        } catch (UniqueConstraintViolationException) {
        }

        $board = $this->role('letter_writer', ['mailings' => 'edit']);
        $this->actAs($board);
        Livewire::test(ListLetters::class)->callAction('print_all', ['mark' => true])->assertFileDownloaded();
        $job->refresh();
        $this->assertSame(1, PrintJob::query()->count(), 'a second person: the same job');
        $this->assertSame([$board->id], $job->watchers);
        Livewire::test(PrintJobsWidget::class)->assertSee('Letters PDF (5 letters)')->assertSee('Mark as printed');
        // That click made the last block and the file: downloaded at once, marked by nobody (0.46.1: only the button marks,
        // by who presses it – question 9 of the review list); both are told at the bell.
        $this->assertSame(5, Letters::waiting()->count());

        $this->assertSame('done', $job->refresh()->status);
        $this->assertEqualsCanonicalizing([$this->admin->id, $board->id], NotificationEvent::query()->pluck('person_id')->map(fn ($id) => (int) $id)->all(), 'who asked as well is told too');
        // Once done, the same selection makes a new job.
        app(Letters::class)->unmark($job->mail_ids);
        $this->actAs($this->admin);
        Livewire::test(ListLetters::class)->callAction('print_all', ['mark' => false]);
        $this->assertSame(2, PrintJob::query()->count());
    }

    /**
     * Review before 0.65 (91B): the click that makes the last block downloads the file at once – that download is in the audit
     * log as well (channel admin, the job and its pages, no address), like the download of the job later.
     */
    public function test_review_065_the_download_with_the_last_block_is_logged(): void
    {
        $this->letters(3);
        $this->actAs($this->admin);
        Livewire::test(ListLetters::class)->callAction('print_all', ['mark' => false]);
        $this->assertSame(0, AuditEvent::query()->where('action', 'letters.pdf_downloaded')->count(), 'not done yet: nothing downloaded');
        Livewire::test(ListLetters::class)->callAction('print_all', ['mark' => false])->assertFileDownloaded();
        $job = PrintJob::query()->sole();
        $this->assertSame('done', $job->status);
        $logged = AuditEvent::query()->where('action', 'letters.pdf_downloaded')->sole();
        $this->assertEquals(['job' => $job->id, 'pages' => $job->stats['pages'] ?? null, 'channel' => 'admin'], $logged->meta); // JSON: MySQL orders the keys
        $this->assertSame($this->admin->id, (int) $logged->actor_id);
        $this->assertStringNotContainsString('Krause', (string) json_encode($logged->meta));
    }

    public function test_every_block_uses_the_rights_of_the_starter(): void
    {
        // A treasurer sees only the letters about invoices (F2): the job of the page has only those.
        $invoices = app(Invoices::class);
        for ($i = 0; $i < 3; $i++) {
            $invoices->send($invoices->issue($invoices->single($this->kim, [['description' => 'Fee '.$i, 'amount_cents' => 1000 + $i]])));
        }
        $mailing = $this->letters(2);
        $treasurer = Person::factory()->create(['locale' => 'en']);
        $treasurer->roleAssignments()->create(['role_id' => Role::query()->where('key', 'treasurer')->value('id')]);
        $treasurer = self::loginAddress($treasurer->id, 'treasurer@example.org');
        $this->actAs($treasurer);
        Livewire::test(ListLetters::class)->callAction('print_all', ['mark' => false]);
        $job = PrintJob::query()->sole();
        $this->assertSame(3, count($job->mail_ids));
        $this->assertEmpty(array_intersect($mailing, $job->mail_ids));
        // Made by the cron job with the treasurer's rights; who has neither the mailings nor the finance gets nothing.
        $nobody = $this->role('event_helper', ['events' => 'view']);
        Auth::forgetUser();
        Artisan::call('kasmin:continue');
        Artisan::call('kasmin:continue');
        $this->assertSame('done', $job->refresh()->status);
        $this->actAs($nobody);
        $this->get(route('admin.print-jobs.download', $job))->assertForbidden();

        // A job with the letters of a mailing (somebody with the mailings): the treasurer may not download it (F2), nor see
        // it via REST.
        $writer = $this->role('letter_writer', ['mailings' => 'edit']);
        $this->actAs($writer);
        $all = Letters::waiting()->pluck('id')->map(fn ($id) => (int) $id)->all();
        Livewire::test(ListLetters::class)->callAction('print_all', ['mark' => false]);
        $big = PrintJob::query()->latest('id')->firstOrFail();
        $this->assertSame($all, $big->mail_ids);
        $this->actAs($treasurer);
        $this->get(route('admin.print-jobs.download', $big))->assertForbidden();
        Livewire::test(PrintJobsWidget::class)->assertDontSee('5 letters');
        $finance = ApiToken::issue($this->admin, 'finance', ['finance:read'])['plain'];
        $this->withToken($finance)->getJson('/api/v1/letters/jobs/'.$big->id)->assertNotFound();

        // The starter loses the right to the letters: the next block (here by the cron job) ends the job, its files go.
        Auth::forgetUser();
        DB::table('role_assignments')->where('person_id', $writer->id)->delete();
        Permissions::forget();
        Artisan::call('kasmin:continue');
        $big->refresh();
        $this->assertSame(['failed', null], [$big->status, $big->running_key]);
        $this->assertStringContainsString('may not see the letters any more', (string) $big->error);
        Storage::disk('local')->assertMissing('print-jobs/'.$big->id);
        $this->assertSame([$writer->id], NotificationEvent::query()->where('summary', 'like', '%could not be made%')->pluck('person_id')->map(fn ($id) => (int) $id)->all());
    }

    public function test_a_job_of_a_revoked_token_fails(): void
    {
        $this->letters(5);
        $issued = ApiToken::issue($this->admin, 'script', ['mail:read']);
        $this->withToken($issued['plain'])->postJson('/api/v1/letters/jobs')->assertStatus(202)->assertJsonPath('data.block', 2)->assertJsonPath('data.blocks', 3);
        $job = PrintJob::query()->sole();
        $this->assertSame(['api', $issued['token']->id, null], [$job->channel, $job->api_token_id, $job->created_by_id]);
        $issued['token']->forceFill(['revoked_at' => now()])->save();
        Artisan::call('kasmin:continue');
        $this->assertSame('failed', $job->refresh()->status);
        $this->assertStringContainsString('revoked or expired', (string) $job->error);
        $this->assertSame(0, NotificationEvent::query()->count(), 'a token is no person at the bell');
    }

    public function test_a_block_stopped_three_times_without_an_end_fails_and_its_files_are_deleted(): void
    {
        $this->letters(5);
        $this->actAs($this->admin);
        Livewire::test(ListLetters::class)->callAction('print_all', ['mark' => false]);
        $job = PrintJob::query()->sole();
        Storage::disk('local')->assertExists('print-jobs/'.$job->id.'/part-0.pdf');
        // The hoster stopped the process three times in block 2 (time or memory limit): the starts are counted before.
        $stats = (array) $job->stats;
        $stats['attempt'] = ['done' => 1, 'count' => PrintJobs::ATTEMPTS];
        $job->forceFill(['stats' => $stats])->save();
        Artisan::call('kasmin:continue');
        $job->refresh();
        $this->assertSame(['failed', 1, null], [$job->status, $job->done, $job->running_key]);
        $this->assertStringContainsString('Block 2 of 3 was stopped 3 times', (string) $job->error);
        Storage::disk('local')->assertMissing('print-jobs/'.$job->id.'/part-0.pdf');
        $this->assertArrayNotHasKey('attempt', (array) $job->stats);
        // Two stops are no reason yet.
        $this->actAs($this->admin);
        Livewire::test(ListLetters::class)->callAction('print_all', ['mark' => false]);
        $again = PrintJob::query()->latest('id')->firstOrFail();
        $stats = (array) $again->stats;
        $stats['attempt'] = ['done' => 1, 'count' => PrintJobs::ATTEMPTS - 1];
        $again->forceFill(['stats' => $stats])->save();
        Artisan::call('kasmin:continue');
        $this->assertSame(['running', 2], [$again->refresh()->status, $again->done]);
    }

    public function test_the_file_is_private_and_deleted_after_a_day(): void
    {
        $this->letters(3);
        $this->actAs($this->admin);
        Livewire::test(ListLetters::class)->callAction('print_all', ['mark' => false]);
        Artisan::call('kasmin:continue');
        $job = PrintJob::query()->sole();
        $this->assertSame('done', $job->status);
        $this->assertStringStartsWith('print-jobs/', (string) $job->file);
        $this->assertFalse(str_starts_with(Storage::disk('local')->path((string) $job->file), public_path()), 'not in the public folder');
        auth()->logout();
        $this->get(route('admin.print-jobs.download', $job))->assertRedirect();

        $this->travel(PrintJobs::KEEP_HOURS)->hours();
        $this->travel(1)->minutes();
        $this->actAs($this->admin);
        $this->get(route('admin.print-jobs.download', $job))->assertStatus(410);
        Artisan::call('kasmin:continue');
        $job->refresh();
        $this->assertSame(['expired', null], [$job->status, $job->file]);
        Storage::disk('local')->assertMissing('print-jobs/'.$job->id);
        $this->get(route('admin.print-jobs.download', $job))->assertStatus(410);
        // The job itself goes after 30 days.
        $this->travel(PrintJobs::KEEP_DAYS + 1)->days();
        Artisan::call('kasmin:continue');
        $this->assertSame(0, PrintJob::query()->count());
    }

    public function test_address_labels_of_many_letters_fill_whole_sheets_in_one_file(): void
    {
        Labels::$perPdf = 14; // one sheet of 2 × 7 per block
        $ids = $this->letters(30);
        $nowhere = Person::factory()->create(['first_name' => 'No', 'last_name' => 'Where', 'locale' => 'en', 'postal_mail' => true]);
        app(Composer::class)->queue('application_welcome', $nowhere);
        $this->actAs($this->admin);
        Livewire::test(ListLetters::class)->callAction('labels_all', ['layout' => '2x7', 'start' => 3])->assertNotified();
        $job = PrintJob::query()->sole();
        // assertEquals for the options: MySQL keeps the keys of a JSON object in an order of its own.
        $this->assertSame(['labels', $ids, 1], [$job->kind, $job->mail_ids, (int) ($job->stats['without_address'] ?? 0)], 'without an address: left out at once');
        $this->assertEquals(['layout' => '2x7', 'start' => 3], $job->options);
        // 30 labels from label 3: 12 + 14 + 4 on three sheets.
        $this->assertSame([[0, 12], [12, 26], [26, 30]], $job->stats['bounds'] ?? null);
        Artisan::call('kasmin:continue');
        Artisan::call('kasmin:continue');
        $job->refresh();
        $this->assertSame(['done', 30], [$job->status, (int) ($job->stats['letters'] ?? 0)]);
        $pdf = (string) $this->get(route('admin.print-jobs.download', $job))->assertOk()->assertDownload('address-labels-2027-03-01.pdf')->streamedContent();
        $this->assertSame(3, self::pages($pdf));
        $this->assertSame(1, AuditEvent::query()->where('action', 'labels.printed')->count(), 'one entry in the audit log for the file');
        $this->assertSame(31, Letters::waiting()->count(), 'labels mark nothing');
        // Up to 40 letters stay immediate.
        Letters::$perPdf = 40;
        Livewire::test(ListLetters::class)->callTableBulkAction('labels', OutgoingMail::query()->whereKey(array_slice($ids, 0, 3))->get(), ['layout' => '3x8'])->assertFileDownloaded();
        $this->assertSame(1, PrintJob::query()->count());
    }

    public function test_rest_starts_follows_continues_and_downloads_a_job(): void
    {
        $ids = $this->letters(5);
        $token = ApiToken::issue($this->admin, 'script', ['mail:read', 'people:read'])['plain'];
        $none = ApiToken::issue($this->admin, 'none', ['events:read'])['plain'];
        $this->withToken($none)->postJson('/api/v1/letters/jobs')->assertForbidden();
        $this->withToken($token)->postJson('/api/v1/letters/jobs', ['ids' => [999]])->assertUnprocessable();

        // 202 while it runs: block 2 of 2 is next (the request made block 1 within its time).
        $start = $this->withToken($token)->postJson('/api/v1/letters/jobs', ['ids' => implode(',', array_slice($ids, 0, 4))])->assertStatus(202);
        $id = (int) $start->json('data.id');
        $this->assertSame(['letters', 'running', 2, 2, 4], [$start->json('data.kind'), $start->json('data.status'), $start->json('data.block'), $start->json('data.blocks'), $start->json('data.selected')]);
        $this->withToken($token)->getJson('/api/v1/letters/jobs/'.$id)->assertStatus(200)->assertJsonPath('data.status', 'running');
        $this->withToken($token)->get('/api/v1/letters/jobs/'.$id.'/download')->assertStatus(409);
        $this->withToken($none)->getJson('/api/v1/letters/jobs/'.$id)->assertForbidden();
        // The same selection gives the same job (and goes on with it: here done, 201).
        $this->assertSame($id, (int) $this->withToken($token)->postJson('/api/v1/letters/jobs', ['ids' => array_slice($ids, 0, 4)])->assertCreated()->json('data.id'));
        $done = $this->withToken($token)->postJson('/api/v1/letters/jobs/'.$id.'/continue')->assertOk();
        $this->assertSame(['done', 4, array_slice($ids, 0, 4)], [$done->json('data.status'), $done->json('data.letters'), $done->json('data.printed_ids')]);
        $file = $this->withToken($token)->get('/api/v1/letters/jobs/'.$id.'/download')->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertSame(4, self::pages(self::file($file)));
        $this->assertSame(5, Letters::waiting()->count(), 'REST marks nothing; printed_ids go to POST /letters/printed');

        // Labels need people:read, as GET /labels.
        $mailOnly = ApiToken::issue($this->admin, 'mail', ['mail:read'])['plain'];
        $this->withToken($mailOnly)->postJson('/api/v1/letters/jobs', ['kind' => 'labels'])->assertForbidden();
        $labels = $this->withToken($token)->postJson('/api/v1/letters/jobs', ['kind' => 'labels', 'layout' => '3x7', 'start' => 2])->assertCreated();
        $this->assertSame(['labels', 'done', 1], [$labels->json('data.kind'), $labels->json('data.status'), $labels->json('data.blocks')]);
        $this->assertEquals(['layout' => '3x7', 'start' => 2], $labels->json('data.options')); // MySQL orders the keys of JSON
        $this->assertSame(1, $labels->json('data.pages'), 'a job of one block knows its pages as well (review after 0.46.0)');
        $this->withToken($mailOnly)->getJson('/api/v1/letters/jobs/'.$labels->json('data.id'))->assertForbidden();

        $this->travel(PrintJobs::KEEP_HOURS + 1)->hours();
        $this->withToken($token)->get('/api/v1/letters/jobs/'.$id.'/download')->assertStatus(410);
    }

    public function test_mcp_passes_start_status_continue_and_download_through_to_rest(): void
    {
        $this->letters(3);
        $mcp = ApiToken::issue($this->admin, 'assistant', ['mail:read'], true)['plain'];
        $answer = null;
        $call = function (string $name, array $arguments) use ($mcp, &$answer): array {
            $answer = $this->withToken($mcp)->withHeaders(['Accept' => 'application/json, text/event-stream', 'MCP-Protocol-Version' => '2025-06-18'])
                ->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $name, 'arguments' => $arguments]])->assertOk();
            $this->assertFalse((bool) $answer->json('result.isError'), (string) $answer->json('result.content.0.text'));

            return (array) json_decode((string) $answer->json('result.content.0.text'), true);
        };
        $job = $call('start_letters_pdf', [])['data'] ?? [];
        $this->assertSame(['running', 2, 2], [$job['status'] ?? null, $job['block'] ?? null, $job['blocks'] ?? null]);
        $this->assertSame('running', $call('get_letters_pdf', ['id' => $job['id']])['data']['status'] ?? null);
        $this->assertSame('done', $call('continue_letters_pdf', ['id' => $job['id']])['data']['status'] ?? null);
        // Package 05: the data of the file in a text, the file itself as an embedded resource (base64).
        $file = $call('download_letters_pdf', ['id' => $job['id']])['data'] ?? [];
        $this->assertSame(['letters-2027-03-01.pdf', 'application/pdf', 'base64'], [$file['file_name'] ?? null, $file['content_type'] ?? null, $file['encoding'] ?? null]);
        $this->assertSame(['resource', 'application/pdf'], [$answer?->json('result.content.1.type'), $answer?->json('result.content.1.resource.mimeType')]);
        $this->assertSame(3, self::pages((string) base64_decode((string) $answer?->json('result.content.1.resource.blob'), true)));
        $this->assertSame('mcp', PrintJob::query()->sole()->channel);

        // Review 0.46: a tool not made for files refuses an API answer that is a file, not passing it on as a blob or base64;
        // the tools of the files (package 05) only up to ApiTool::$maxFileBytes.
        $outer = request();
        $this->app->instance('request', Request::create('/mcp', 'POST', [], [], [], ['HTTP_AUTHORIZATION' => 'Bearer '.$mcp]));
        ApiContext::set(ApiToken::query()->where('mcp', true)->sole(), true);
        try {
            $call = new \ReflectionMethod(GetLettersPdf::class, 'call');
            foreach (['/letters/jobs/'.$job['id'].'/download', '/letters/pdf'] as $path) {
                $refused = $call->invoke(new GetLettersPdf, 'GET', $path, []);
                $this->assertInstanceOf(McpResponse::class, $refused);
                $this->assertTrue($refused->isError(), $path);
                $this->assertStringContainsString('does not give files over MCP', (string) $refused->content(), $path);
            }
            ApiTool::$maxFileBytes = 1000;
            $refused = (new \ReflectionMethod(DownloadLettersPdf::class, 'callFileEndpoint'))->invoke(new DownloadLettersPdf, ['id' => $job['id']], ['job' => 'id']);
            $this->assertInstanceOf(McpResponse::class, $refused);
            $this->assertTrue($refused->isError());
            $this->assertStringContainsString('more than MCP hands over', (string) $refused->content());
        } finally {
            ApiTool::$maxFileBytes = 8 * 1048576;
            ApiContext::set(null);
            $this->app->instance('request', $outer);
        }
    }

    // Review before the release 0.46: joining that is stopped in the middle or done twice, rights lost in part, files left.

    /** A job of the page made up to the last step (all blocks done, the file not joined yet). */
    private function jobBeforeJoining(int $letters): PrintJob
    {
        $this->letters($letters);
        $this->actAs($this->admin);
        Livewire::test(ListLetters::class)->callAction('print_all', ['mark' => true]);
        $job = PrintJob::query()->sole();
        $method = new \ReflectionMethod(PrintJobs::class, 'block');
        while ($job->done < $job->blocks) {
            $job = $method->invoke(app(PrintJobs::class), $job);
        }
        $this->assertSame(['running', 3, 3], [$job->status, $job->blocks, $job->done]);

        return $job;
    }

    public function test_a_part_that_is_gone_before_joining_fails_the_job_instead_of_a_file_without_its_letters(): void
    {
        // The process that joined was stopped after it had deleted the first part (or the part was lost otherwise).
        $job = $this->jobBeforeJoining(5);
        Storage::disk('local')->delete('print-jobs/'.$job->id.'/part-0.pdf');
        Artisan::call('kasmin:continue');
        $job->refresh();
        $this->assertSame(['failed', null], [$job->status, $job->file], 'no file without the letters of block 1');
        $this->assertStringContainsString('block 1 is missing', (string) $job->error);
        Storage::disk('local')->assertMissing('print-jobs/'.$job->id);
        $this->assertSame(5, Letters::waiting()->count(), 'nothing marked as printed');
    }

    public function test_a_second_process_that_joins_after_the_first_one_leaves_the_finished_file_alone(): void
    {
        $job = $this->jobBeforeJoining(5);
        $late = PrintJob::query()->findOrFail($job->id); // read by a second process before the first one finished
        $this->assertSame('done', app(PrintJobs::class)->continue($job)->status);
        $file = (string) $job->refresh()->file;
        Storage::disk('local')->assertExists($file);
        // The second one (its lock ran out) joins as well: its parts are gone; and it would fail the job.
        $finish = new \ReflectionMethod(PrintJobs::class, 'finish');
        $this->assertSame('done', $finish->invoke(app(PrintJobs::class), $late)->status);
        $fail = new \ReflectionMethod(PrintJobs::class, 'fail');
        $this->assertSame('done', $fail->invoke(app(PrintJobs::class), $late, 'stopped')->status);
        $job->refresh();
        $this->assertSame(['done', $file, null], [$job->status, $job->file, $job->error]);
        Storage::disk('local')->assertExists($file);
        $this->assertSame(5, self::pages((string) Storage::disk('local')->get($file)));
        $this->assertSame([$file], Storage::disk('local')->files('print-jobs/'.$job->id), 'only the file: no parts, no half joined file');
    }

    public function test_a_starter_who_may_see_only_some_of_the_letters_any_more_ends_the_job(): void
    {
        $invoices = app(Invoices::class);
        for ($i = 0; $i < 3; $i++) {
            $invoices->send($invoices->issue($invoices->single($this->kim, [['description' => 'Fee '.$i, 'amount_cents' => 1000 + $i]])));
        }
        $this->letters(2); // letters of a mailing
        $writer = $this->role('letter_writer', ['mailings' => 'edit', 'finance' => 'view']);
        $this->actAs($writer);
        Livewire::test(ListLetters::class)->callAction('print_all', ['mark' => false]);
        $job = PrintJob::query()->sole();
        $this->assertSame([5, 1], [count($job->mail_ids), $job->done]);
        // The mailings are taken away, the finance stays: the letters of the mailing may not go into the file any more.
        Auth::forgetUser();
        Role::query()->where('key', 'letter_writer')->firstOrFail()->forceFill(['permissions' => ['finance' => 'view']])->save();
        Permissions::forget();
        Artisan::call('kasmin:continue');
        Artisan::call('kasmin:continue');
        $job->refresh();
        $this->assertSame('failed', $job->status, 'not a file with some of the letters, the others counted as "without an address"');
        $this->assertStringContainsString('may not see all its letters any more', (string) $job->error);
        Storage::disk('local')->assertMissing('print-jobs/'.$job->id);
    }

    public function test_files_of_no_running_or_finished_job_are_deleted_by_the_cron_job(): void
    {
        $this->letters(5);
        $this->actAs($this->admin);
        Livewire::test(ListLetters::class)->callAction('print_all', ['mark' => false]);
        $job = PrintJob::query()->sole();
        // A block that ended after its job failed, and the folder of a job deleted by hand.
        Storage::disk('local')->put('print-jobs/'.($job->id + 7).'/part-3.pdf', '%PDF-1.7');
        $failed = PrintJob::query()->create(['kind' => 'letters', 'status' => 'failed', 'mail_ids' => [1], 'channel' => 'page']);
        Storage::disk('local')->put('print-jobs/'.$failed->id.'/part-1.pdf', '%PDF-1.7');
        Auth::forgetUser();
        Artisan::call('kasmin:continue');
        Storage::disk('local')->assertMissing('print-jobs/'.($job->id + 7));
        Storage::disk('local')->assertMissing('print-jobs/'.$failed->id);
        Storage::disk('local')->assertExists('print-jobs/'.$job->id.'/part-1.pdf'); // the running job keeps its parts
    }

    public function test_the_page_shows_the_own_job_also_after_many_jobs_of_others(): void
    {
        $this->letters(3);
        $this->actAs($this->admin);
        Livewire::test(ListLetters::class)->callAction('print_all', ['mark' => false]);
        $other = $this->role('letter_writer', ['mailings' => 'edit']);
        for ($i = 0; $i < 25; $i++) {
            PrintJob::query()->create(['kind' => 'letters', 'status' => 'failed', 'mail_ids' => [1], 'channel' => 'page', 'created_by_id' => $other->id, 'finished_at' => now()]);
        }
        $this->actAs($this->admin);
        Livewire::test(PrintJobsWidget::class)->assertSee('Letters PDF (3 letters)')->assertSeeHtml('wire:poll.5s="tick"');
    }

    public function test_a_file_with_letters_deleted_since_is_only_for_who_sees_all_letters(): void
    {
        $invoices = app(Invoices::class);
        for ($i = 0; $i < 3; $i++) {
            $invoices->send($invoices->issue($invoices->single($this->kim, [['description' => 'Fee '.$i, 'amount_cents' => 1000 + $i]])));
        }
        $mailing = $this->letters(2);
        $this->actAs($this->admin);
        Livewire::test(ListLetters::class)->callAction('print_all', ['mark' => false]);
        Auth::forgetUser();
        Artisan::call('kasmin:continue');
        Artisan::call('kasmin:continue');
        $job = PrintJob::query()->sole();
        $this->assertSame('done', $job->status);
        // The letters of the mailing are deleted afterwards; they are still in the file.
        OutgoingMail::query()->whereKey($mailing)->delete();
        $treasurer = Person::factory()->create(['locale' => 'en']);
        $treasurer->roleAssignments()->create(['role_id' => Role::query()->where('key', 'treasurer')->value('id')]);
        $treasurer = self::loginAddress($treasurer->id, 'treasurer@example.org');
        $this->actAs($treasurer);
        $this->get(route('admin.print-jobs.download', $job))->assertForbidden();
        $finance = ApiToken::issue($this->admin, 'finance', ['finance:read'])['plain'];
        $this->withToken($finance)->get('/api/v1/letters/jobs/'.$job->id.'/download')->assertNotFound();
        $this->actAs($this->admin);
        $this->get(route('admin.print-jobs.download', $job))->assertOk();
    }

    public function test_anonymising_a_person_deletes_the_files_with_its_letters_at_once(): void
    {
        $this->letters(3);
        $this->actAs($this->admin);
        Livewire::test(ListLetters::class)->callAction('print_all', ['mark' => false]);
        Auth::forgetUser();
        Artisan::call('kasmin:continue');
        $done = PrintJob::query()->sole();
        $this->assertSame('done', $done->status);
        $this->letters(2);
        $this->actAs($this->admin);
        Livewire::test(ListLetters::class)->callAction('print_all', ['mark' => false]); // 5 waiting: a second job, running
        $running = PrintJob::query()->latest('id')->firstOrFail();
        $this->assertSame('running', $running->status);
        Storage::disk('local')->assertExists((string) $done->file);

        app(Privacy::class)->anonymise($this->kim, 'asked for it');
        $this->assertSame(['expired', null], [$done->refresh()->status, $done->file]);
        Storage::disk('local')->assertMissing('print-jobs/'.$done->id);
        $this->assertSame('failed', $running->refresh()->status);
        Storage::disk('local')->assertMissing('print-jobs/'.$running->id);
    }

    // Review after 0.46.0 (hotfix 0.46.1): marking by a button (POST) instead of on the first download (question 8B).

    /** A finished letters PDF of the page with $n letters to Kim, started by the administrator. */
    private function finishedJob(int $n): PrintJob
    {
        $this->letters($n);
        $this->actAs($this->admin);
        Livewire::test(ListLetters::class)->callAction('print_all', ['mark' => true]);
        $job = PrintJob::query()->latest('id')->firstOrFail();
        while ($job->status === PrintJobs::RUNNING) {
            $job = app(PrintJobs::class)->continue($job);
        }
        $this->assertSame('done', $job->status);

        return $job;
    }

    public function test_the_download_link_marks_nothing_the_button_marks_exactly_the_letters_of_the_file_once(): void
    {
        $job = $this->finishedJob(5);
        $ids = $job->mail_ids;
        $this->assertSame([], (array) $job->options, 'no "mark" any more at the start');
        // A foreign page or mail that makes the browser of a logged-in person open the download link: nothing is marked.
        $this->get(route('admin.print-jobs.download', $job))->assertOk();
        $this->get(route('admin.print-jobs.download', $job))->assertOk();
        $this->assertSame(5, Letters::waiting()->count(), 'GET marks nothing');

        // Meanwhile: a new letter in the queue (not in the file), one of the file marked by somebody else, one deleted.
        $added = $this->letters(1)[0];
        $other = $this->role('letter_clerk', ['mailings' => 'edit']);
        app(Letters::class)->markPrinted([$ids[1]], $other);
        OutgoingMail::query()->whereKey($ids[4])->delete();

        // The button: a Livewire call (POST with the token of the page), after the confirmation.
        $this->actAs($this->admin);
        Livewire::test(PrintJobsWidget::class)->assertSee('Mark as printed')->assertSeeHtml('wire:confirm')
            ->call('markPrinted', $job->id)->assertNotified('3 letters marked as printed')
            ->assertDontSeeHtml('wire:click="markPrinted')->assertSee('Marked as printed on');
        $printed = OutgoingMail::query()->whereKey($ids)->orderBy('id')->pluck('printed_by_id', 'id')->map(fn ($id) => (int) $id)->all();
        $this->assertSame([$ids[0] => $this->admin->id, $ids[1] => $other->id, $ids[2] => $this->admin->id, $ids[3] => $this->admin->id], $printed, 'by who pressed it; the one marked before stays as it was');
        $this->assertSame([$added], Letters::waiting()->pluck('id')->map(fn ($id) => (int) $id)->all(), 'the letter added since stays in the queue');
        $this->assertNotNull($job->refresh()->stats['marked_at'] ?? null);

        // Idempotent: a second press (a double click, a second person) marks nothing, also after a letter was put back.
        app(Letters::class)->unmark([$ids[0]]);
        Livewire::test(PrintJobsWidget::class)->call('markPrinted', $job->id)->assertNotified(__('letters.jobs.mark_already', ['at' => now()->isoFormat('L LT')]));
        $this->assertSame('print', OutgoingMail::query()->findOrFail($ids[0])->status);
    }

    public function test_only_who_may_mark_and_see_every_letter_presses_the_button_and_only_for_a_finished_letters_pdf(): void
    {
        $job = $this->finishedJob(3);
        // May see the letters but not mark them: no button, and the call is refused.
        $reader = $this->role('letter_reader', ['mailings' => 'view']);
        $this->actAs($reader);
        $this->get(route('admin.print-jobs.download', $job))->assertOk();
        Livewire::test(PrintJobsWidget::class)->call('markPrinted', $job->id)->assertForbidden();
        // May mark letters about invoices only (finance): the file holds other letters.
        $treasurer = $this->role('cashier', ['finance' => 'edit']);
        $this->actAs($treasurer);
        Livewire::test(PrintJobsWidget::class)->call('markPrinted', $job->id)->assertForbidden();
        $this->assertSame(3, Letters::waiting()->count());

        // Address labels and a PDF still being made are not marked.
        $this->actAs($this->admin);
        $labels = PrintJob::query()->create(['kind' => 'labels', 'status' => 'done', 'mail_ids' => $job->mail_ids, 'stats' => ['printed' => $job->mail_ids], 'blocks' => 1, 'done' => 1, 'channel' => 'page', 'created_by_id' => $this->admin->id, 'finished_at' => now(), 'expires_at' => now()->addDay()]);
        $running = PrintJob::query()->create(['kind' => 'letters', 'status' => 'running', 'mail_ids' => $job->mail_ids, 'stats' => ['printed' => $job->mail_ids], 'blocks' => 2, 'done' => 1, 'channel' => 'page', 'created_by_id' => $this->admin->id]);
        Livewire::test(PrintJobsWidget::class)->call('markPrinted', $labels->id)->assertNotified(__('letters.jobs.mark_only_letters'))
            ->call('markPrinted', $running->id)->assertNotified(__('letters.jobs.mark_not_ready'));
        $this->assertSame(3, Letters::waiting()->count());
    }

    public function test_rest_and_mcp_mark_the_letters_of_a_finished_pdf_with_a_call_of_their_own(): void
    {
        $ids = $this->letters(3);
        $write = ApiToken::issue($this->admin, 'script', ['mail:read', 'mail:write'])['plain'];
        $read = ApiToken::issue($this->admin, 'reader', ['mail:read'])['plain'];
        $finance = ApiToken::issue($this->admin, 'finance', ['finance:read', 'finance:write'])['plain'];
        $id = (int) $this->withToken($write)->postJson('/api/v1/letters/jobs')->assertStatus(202)->json('data.id');
        $this->withToken($write)->postJson('/api/v1/letters/jobs/'.$id.'/printed')->assertStatus(409)->assertJsonPath('data.status', 'running');
        $this->withToken($write)->postJson('/api/v1/letters/jobs/'.$id.'/continue')->assertOk()->assertJsonPath('data.marked_at', null);
        $this->withToken($write)->get('/api/v1/letters/jobs/'.$id.'/download')->assertOk();
        $this->assertSame(3, Letters::waiting()->count(), 'the download marks nothing');

        $this->withToken($read)->postJson('/api/v1/letters/jobs/'.$id.'/printed')->assertForbidden();
        $this->withToken($finance)->postJson('/api/v1/letters/jobs/'.$id.'/printed')->assertNotFound(); // letters of a mailing
        $added = $this->letters(1)[0];
        $answer = $this->withToken($write)->postJson('/api/v1/letters/jobs/'.$id.'/printed')->assertOk();
        $this->assertSame([3, false, 1, $ids], [$answer->json('data.changed'), $answer->json('data.already_marked'), $answer->json('data.waiting'), $answer->json('data.job.printed_ids')]);
        $this->assertNotNull($answer->json('data.job.marked_at'));
        $this->assertSame([$added], Letters::waiting()->pluck('id')->map(fn ($v) => (int) $v)->all());
        $this->assertSame([$this->admin->id], OutgoingMail::query()->whereKey($ids)->pluck('printed_by_id')->unique()->map(fn ($v) => (int) $v)->values()->all());
        // Called again: nothing more.
        $again = $this->withToken($write)->postJson('/api/v1/letters/jobs/'.$id.'/printed')->assertOk();
        $this->assertSame([0, true], [$again->json('data.changed'), $again->json('data.already_marked')]);

        // MCP passes the call through: the same answer, the same refusals (the checks are in REST, on the token).
        app(Letters::class)->unmark($ids);
        $job = PrintJob::query()->findOrFail($id);
        $job->forceFill(['stats' => array_diff_key((array) $job->stats, ['marked_at' => 1, 'marked' => 1])])->save();
        $mcp = fn (string ...$scopes) => ApiToken::issue($this->admin, 'assistant', array_values($scopes), true)['plain'];
        $call = fn (string $token) => $this->withToken($token)->withHeaders(['Accept' => 'application/json, text/event-stream', 'MCP-Protocol-Version' => '2025-06-18'])
            ->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'mark_letters_pdf_printed', 'arguments' => ['id' => $id]]]);
        $refused = $call($mcp('mail:read'));
        $this->assertTrue((bool) ($refused->json('error') ?? $refused->json('result.isError')), 'refused without mail:write');
        $refused = $call($mcp('finance:read', 'finance:write'));
        $this->assertTrue((bool) $refused->json('result.isError'), 'the letters of a mailing: not found, as in REST');
        $this->assertStringContainsString('HTTP 404', (string) $refused->json('result.content.0.text'));
        $this->assertSame(4, Letters::waiting()->count());
        $marked = (array) json_decode((string) $call($mcp('mail:read', 'mail:write'))->assertOk()->json('result.content.0.text'), true);
        $this->assertSame([3, false], [$marked['data']['changed'] ?? null, $marked['data']['already_marked'] ?? null]);
        $this->assertSame([$added], Letters::waiting()->pluck('id')->map(fn ($v) => (int) $v)->all());
    }

    public function test_the_reasons_of_a_failed_pdf_are_in_the_language_of_the_installation(): void
    {
        app()->setLocale('de');
        $this->letters(5);
        $this->actAs($this->admin);
        Livewire::test(ListLetters::class)->callAction('print_all', []);
        $job = PrintJob::query()->sole();
        $this->admin->roleAssignments()->delete();
        Auth::forgetUser();
        Permissions::forget();
        Artisan::call('kasmin:continue');
        $this->assertSame(['failed', 'Die Person, die dieses PDF gestartet hat, darf die Briefe nicht mehr sehen.'], [$job->refresh()->status, $job->error]);
    }

    public function test_anonymising_deletes_the_file_of_a_job_finished_in_the_moment_it_was_read(): void
    {
        $this->letters(3);
        $this->actAs($this->admin);
        Livewire::test(ListLetters::class)->callAction('print_all', []);
        $job = PrintJob::query()->sole();
        $this->assertSame('running', $job->status);
        // Another process finishes the job right after anonymising read it as running.
        $file = 'print-jobs/'.$job->id.'/letters.pdf';
        $once = false;
        PrintJob::retrieved(function (PrintJob $read) use ($job, $file, &$once) {
            if (! $once && $read->id === $job->id && $read->status === 'running') {
                $once = true;
                Storage::disk('local')->put($file, '%PDF-1.7 Kim Krause');
                DB::table('print_jobs')->where('id', $job->id)->update(['status' => 'done', 'running_key' => null, 'file' => $file, 'finished_at' => now(), 'expires_at' => now()->addDay()]);
            }
        });
        Auth::forgetUser();
        app(Privacy::class)->anonymise($this->kim, 'asked for it');
        $this->assertTrue($once);
        $this->assertSame(['expired', null], [$job->refresh()->status, $job->file]);
        Storage::disk('local')->assertMissing($file);
    }

    // Review 0.46 / 13B (0.47.1): the line with "Mark as printed" stays until it is pressed – also after the file was deleted.

    public function test_an_unmarked_letters_pdf_keeps_its_button_after_the_file_was_deleted_until_it_is_marked(): void
    {
        $job = $this->finishedJob(3);
        $token = ApiToken::issue($this->admin, 'script', ['mail:read', 'mail:write'])['plain'];
        $this->withToken($token)->getJson('/api/v1/letters/jobs/'.$job->id)->assertOk()
            ->assertJsonPath('data.file_available', true)->assertJsonPath('data.awaits_marking', true);
        // Another PDF whose letters were all marked in the list meanwhile, and address labels: no button is needed for them.
        $extra = $this->letters(1);
        PrintJob::query()->create(['kind' => 'letters', 'status' => 'done', 'mail_ids' => $extra, 'stats' => ['printed' => $extra, 'letters' => 1], 'blocks' => 1, 'done' => 1,
            'channel' => 'page', 'created_by_id' => $this->admin->id, 'finished_at' => now(), 'expires_at' => now()->addDay(), 'file' => 'print-jobs/x/letters.pdf']);
        app(Letters::class)->markPrinted($extra, $this->admin);
        PrintJob::query()->create(['kind' => 'labels', 'status' => 'done', 'mail_ids' => $job->mail_ids, 'stats' => ['printed' => $job->mail_ids, 'letters' => 3], 'blocks' => 1, 'done' => 1,
            'channel' => 'page', 'created_by_id' => $this->admin->id, 'finished_at' => now(), 'expires_at' => now()->addDay(), 'file' => 'print-jobs/x/labels.pdf']);

        $this->travel(PrintJobs::KEEP_HOURS)->hours();
        $this->travel(1)->minutes();
        Artisan::call('kasmin:continue'); // deletes the files
        $this->assertSame(['expired', null], [$job->refresh()->status, $job->file]);
        $this->actAs($this->admin);
        Livewire::test(PrintJobsWidget::class)
            ->assertSee('Letters PDF (3 letters)')->assertSee('If you printed it, mark its 3 letters as printed')
            ->assertSeeHtml('wire:click="markPrinted('.$job->id.')"')->assertDontSeeHtml(route('admin.print-jobs.download', $job))
            ->assertDontSee('Letters PDF (1 letters)')->assertDontSee('Address labels');
        // REST and MCP say the same: no file any more, the letters still wait for the mark.
        $this->withToken($token)->getJson('/api/v1/letters/jobs/'.$job->id)->assertOk()->assertJsonPath('data.status', 'expired')
            ->assertJsonPath('data.file_available', false)->assertJsonPath('data.awaits_marking', true);
        $gone = $this->withToken($token)->get('/api/v1/letters/jobs/'.$job->id.'/download')->assertStatus(410);
        $this->assertStringContainsString('POST /letters/jobs/'.$job->id.'/printed', (string) $gone->json('message'));
        $mcp = ApiToken::issue($this->admin, 'assistant', ['mail:read'], true)['plain'];
        $status = $this->withToken($mcp)->withHeaders(['Accept' => 'application/json, text/event-stream', 'MCP-Protocol-Version' => '2025-06-18'])
            ->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'get_letters_pdf', 'arguments' => ['id' => $job->id]]]);
        $data = (array) json_decode((string) $status->assertOk()->json('result.content.0.text'), true);
        $this->assertSame([false, true], [$data['data']['file_available'] ?? null, $data['data']['awaits_marking'] ?? null]);

        // Pressed: the letters are marked, the line goes.
        $this->actAs($this->admin);
        Livewire::test(PrintJobsWidget::class)->call('markPrinted', $job->id)->assertNotified('3 letters marked as printed')
            ->assertDontSee('Letters PDF (3 letters)');
        $this->assertSame(0, Letters::waiting()->count());
        $this->withToken($token)->getJson('/api/v1/letters/jobs/'.$job->id)->assertJsonPath('data.awaits_marking', false);

        // A PDF nobody marks stays with its button for 30 days, then it goes like every other one.
        $late = $this->finishedJob(3);
        $this->travel(PrintJobs::KEEP_HOURS + 1)->hours();
        Artisan::call('kasmin:continue');
        $this->travel(PrintJobs::KEEP_DAYS - 1)->days();
        Artisan::call('kasmin:continue');
        $this->actAs($this->admin);
        Livewire::test(PrintJobsWidget::class)->assertSeeHtml('wire:click="markPrinted('.$late->id.')"');
        $this->travel(2)->days();
        Artisan::call('kasmin:continue');
        $this->assertNull(PrintJob::query()->find($late->id));
        $this->actAs($this->admin);
        Livewire::test(PrintJobsWidget::class)->assertDontSeeHtml('wire:click="markPrinted(');
    }

    public function test_old_letters_pdfs_cost_the_page_one_query_not_one_each(): void
    {
        // Review after 0.47.1: every finished letters PDF of 30 days – also those of others – was checked with a query of its
        // own, on every poll of the page (every 5 seconds while a PDF is made).
        $other = $this->role('letter_writer', ['mailings' => 'edit']);
        $mine = $this->letters(2);
        foreach ([$this->admin, $other] as $person) {
            for ($i = 0; $i < 15; $i++) {
                PrintJob::query()->create(['kind' => 'letters', 'status' => 'expired', 'mail_ids' => $mine, 'stats' => ['printed' => $mine, 'letters' => 2], 'blocks' => 1, 'done' => 1,
                    'channel' => 'page', 'created_by_id' => $person->id, 'watchers' => [$person->id], 'finished_at' => now()->subDays(2)]);
            }
        }
        $marked = PrintJob::query()->where('created_by_id', $this->admin->id)->orderBy('id')->firstOrFail();
        $marked->forceFill(['stats' => ['printed' => $mine, 'letters' => 2, 'marked_at' => now()->toIso8601String()]])->save();
        $gone = $this->letters(1);
        $done = PrintJob::query()->create(['kind' => 'letters', 'status' => 'expired', 'mail_ids' => $gone, 'stats' => ['printed' => $gone, 'letters' => 1], 'blocks' => 1, 'done' => 1,
            'channel' => 'page', 'created_by_id' => $this->admin->id, 'finished_at' => now()->subDays(2)]);
        app(Letters::class)->markPrinted($gone, $this->admin);

        DB::flushQueryLog();
        DB::enableQueryLog();
        $jobs = PrintJobs::forPerson($this->admin, true);
        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();
        $this->assertLessThanOrEqual(4, $queries, 'the jobs, the letters still waiting, the jobs shown (and the rights)');
        $this->assertCount(14, $jobs, 'the own unmarked ones; not the marked one, not the one whose letters are all printed, none of others');
        $this->assertNotContains($marked->id, $jobs->pluck('id')->all());
        $this->assertNotContains($done->id, $jobs->pluck('id')->all());
        $this->assertSame([], $jobs->filter(fn (PrintJob $job) => $job->created_by_id !== $this->admin->id)->all());
    }

    public function test_the_lines_of_the_page_to_print_cost_one_query_for_their_buttons_not_one_each(): void
    {
        // Review before 0.47.2: forPerson() asked once for all older files, but every line of the page then asked again
        // whether its letters still wait for "Mark as printed" (PrintJobs::data()) – up to 20 queries on every poll.
        $mine = $this->letters(2);
        $create = fn () => PrintJob::query()->create(['kind' => 'letters', 'status' => 'expired', 'mail_ids' => $mine, 'stats' => ['printed' => $mine, 'letters' => 2],
            'blocks' => 1, 'done' => 1, 'channel' => 'page', 'created_by_id' => $this->admin->id, 'finished_at' => now()->subDays(2)]);
        $queries = function (int $lines): int {
            $this->actAs($this->admin);
            DB::flushQueryLog();
            DB::enableQueryLog();
            $html = Livewire::test(PrintJobsWidget::class)->html();
            $count = count(DB::getQueryLog());
            DB::disableQueryLog();
            $this->assertSame($lines, substr_count($html, 'wire:click="markPrinted('), 'every line with its button');

            return $count;
        };
        $create();
        $one = $queries(1);
        foreach (range(1, 14) as $i) {
            $create();
        }
        $this->assertLessThanOrEqual($one + 1, $queries(15), 'not one more query per line');
    }
}
