<?php

namespace Tests\Feature\Import;

use App\Filament\Pages\ImportPeoplePage;
use App\Models\ApiToken;
use App\Models\ImportBatch;
use App\Models\Person;
use App\Models\PersonField;
use App\Models\PersonFieldValue;
use App\Models\Role;
use App\Support\Api\ApiContext;
use App\Support\Auth\Permissions;
use App\Support\Import\PeopleImporter;
use App\Support\Install\Defaults;
use App\Support\Privacy\Privacy;
use App\Support\Settings;
use App\Support\System\TimeBudget;
use Filament\Http\Middleware\AuthenticateSession;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Livewire\Livewire;
use PDOException;
use ReflectionMethod;
use RuntimeException;
use Tests\TestCase;

/**
 * 0.45, limits of a web hosting: a long import of people works in blocks within the time of a request and goes on with the
 * next request (page, REST, MCP) or the cron job; the rows wait encrypted in the batch until the last block.
 */
class ImportInBlocksTest extends TestCase
{
    use RefreshDatabase;

    private Person $admin;

    protected function setUp(): void
    {
        parent::setUp();
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        $this->withoutMiddleware(AuthenticateSession::class);
        $person = Person::factory()->create(['first_name' => 'Ada', 'last_name' => 'Admin', 'birth_date' => '1980-01-01']);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $this->admin = self::loginAddress($person->id, 'admin@example.org');
        TimeBudget::$seconds = 0.0; // the time is used up after the first block of every request
    }

    protected function tearDown(): void
    {
        TimeBudget::$seconds = null;
        parent::tearDown();
    }

    /**
     * Pairs of a child and its legal guardian without e-mail address (only the column family ties them): the pair of rows
     * 24 and 25 lies across the first two blocks.
     *
     * @return list<array<string, mixed>>
     */
    private function rows(int $count): array
    {
        $rows = [];
        for ($i = 0; $i < $count; $i++) {
            $rows[] = ['source_id' => 'r'.$i, 'first_name' => 'Child'.$i, 'last_name' => 'Family'.intdiv($i, 2), 'birth_date' => '2016-03-01', 'family' => 'f'.intdiv($i, 2),
                'guardian1_first_name' => 'Pat', 'guardian1_last_name' => 'Family'.intdiv($i, 2), 'groups' => 'Children'];
        }

        return $rows;
    }

    public function test_the_import_goes_on_block_by_block_and_keeps_the_rows_only_encrypted_until_it_is_done(): void
    {
        $this->actingAs($this->admin);
        $batch = app(PeopleImporter::class)->start($this->rows(60), 'club');
        $this->assertSame(['running', 60, PeopleImporter::BLOCK], [$batch->status, $batch->stats['rows'] ?? null, $batch->stats['done'] ?? null]);
        $raw = (string) DB::table('import_batches')->where('id', $batch->id)->value('pending');
        $this->assertStringNotContainsString('Child59', $raw, 'the rows are encrypted');
        $this->assertSame(PeopleImporter::BLOCK, Person::query()->where('first_name', 'like', 'Child%')->count());

        $batch = app(PeopleImporter::class)->continue($batch);
        $this->assertSame(2 * PeopleImporter::BLOCK, $batch->stats['done'] ?? null);
        // The legal guardian of rows 24 and 25 (one family, no e-mail address) is one person across the blocks.
        $this->assertSame(1, Person::query()->where('first_name', 'Pat')->where('last_name', 'Family12')->count());

        Artisan::call('kasmin:continue'); // the cron job goes on: at least one block per run, here the last one
        $batch->refresh();
        $this->assertSame(['imported', 60, 60, 0], [$batch->status, $batch->stats['done'] ?? null, $batch->stats['created'] ?? null, $batch->stats['skipped'] ?? null]);
        $this->assertNull(DB::table('import_batches')->where('id', $batch->id)->value('pending'), 'no rows are kept');
        $this->assertSame(30, Person::query()->where('first_name', 'Pat')->count(), 'one legal guardian per family');
        $this->assertSame(1, DB::table('audit_events')->where('action', 'import.batch_imported')->count());

        // A finished batch rolls back as before.
        app(PeopleImporter::class)->rollback($batch);
        $this->assertSame(0, Person::query()->where('first_name', 'like', 'Child%')->count());
    }

    public function test_one_request_at_a_time_and_a_running_batch_can_be_rolled_back(): void
    {
        $batch = app(PeopleImporter::class)->start($this->rows(60), 'club');
        $lock = Cache::lock('import-batch-'.$batch->id, 60);
        $lock->get();
        $this->assertSame(PeopleImporter::BLOCK, app(PeopleImporter::class)->continue($batch)->stats['done'] ?? null, 'another request is on it: nothing happens');
        try {
            app(PeopleImporter::class)->rollback($batch);
            $this->fail('not while a request imports');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('right now', $e->getMessage());
        }
        $lock->release();

        app(PeopleImporter::class)->rollback($batch->refresh());
        $this->assertSame('rolled_back', $batch->refresh()->status);
        $this->assertNull($batch->pending);
        $this->assertSame(0, Person::query()->where('first_name', 'like', 'Child%')->count());
        Artisan::call('kasmin:continue');
        $this->assertSame(0, Person::query()->where('first_name', 'like', 'Child%')->count(), 'a rolled back batch does not go on');
    }

    public function test_a_block_that_fails_ends_the_batch_and_what_was_imported_stays_for_the_rollback(): void
    {
        $batch = app(PeopleImporter::class)->start($this->rows(60), 'club');
        // The database refuses a row of the second block (e.g. the disk is full).
        Person::creating(fn (Person $person) => $person->first_name === 'Child30' ? throw new RuntimeException('disk full') : null);

        $batch = app(PeopleImporter::class)->continue($batch);
        $this->assertSame('failed', $batch->status);
        $this->assertSame('disk full', $batch->stats['error'] ?? null);
        $this->assertNull($batch->pending);
        $this->assertSame(PeopleImporter::BLOCK, Person::query()->where('first_name', 'like', 'Child%')->count(), 'the failed block is not imported at all');
        app(PeopleImporter::class)->rollback($batch);
        $this->assertSame(0, Person::query()->where('first_name', 'like', 'Child%')->count());
    }

    public function test_rest_and_mcp_answer_202_while_running_and_continue(): void
    {
        $token = ApiToken::issue($this->admin, 'import', ['import:write'])['plain'];
        $first = $this->withToken($token)->postJson('/api/v1/imports/people', ['source' => 'club', 'rows' => $this->rows(30)])->assertStatus(202);
        $this->assertSame(['running', 30, PeopleImporter::BLOCK], [$first->json('data.status'), $first->json('data.stats.rows'), $first->json('data.stats.done')]);
        $batch = (int) $first->json('data.batch');
        $this->assertArrayNotHasKey('pending', (array) $this->withToken($token)->getJson('/api/v1/imports')->assertOk()->json('data.0'));

        $this->withToken($token)->postJson('/api/v1/imports/'.$batch.'/continue')->assertOk()->assertJsonPath('data.status', 'imported')->assertJsonPath('data.stats.created', 30);
        $this->withToken($token)->postJson('/api/v1/imports/'.$batch.'/continue')->assertOk()->assertJsonPath('data.status', 'imported');
        // Short imports are done in the first request, as before.
        $this->withToken($token)->postJson('/api/v1/imports/people', ['source' => 'club', 'rows' => [['first_name' => 'Solo', 'last_name' => 'Row']]])->assertCreated()->assertJsonPath('data.status', 'imported');
    }

    public function test_the_import_page_goes_on_by_itself_and_shows_the_progress(): void
    {
        $this->actingAs($this->admin)->withSession(['two_factor_passed' => true]);
        $page = Livewire::test(ImportPeoplePage::class);
        $key = (string) $page->get('cacheKey');
        Cache::put($key, array_map(fn (array $row) => $row + ['__id' => $row['source_id']], $this->rows(30)), now()->addHour());
        $mapping = array_combine(PeopleImporter::FIELDS, array_map(fn (string $f) => in_array($f, ['source_id', 'first_name', 'last_name', 'birth_date', 'family', 'guardian1_first_name', 'guardian1_last_name', 'groups'], true) ? $f : null, PeopleImporter::FIELDS));
        $page->set('data.source', 'club')->set('data.mapping', $mapping)->call('import')
            ->assertSee('25 of 30 rows imported.')->assertSee('Keep this page open');
        $this->assertSame('running', ImportBatch::query()->sole()->status);
        $page->call('continueImport')->assertRedirect();
        $this->assertSame('imported', ImportBatch::query()->sole()->status);
        $this->assertSame(30, Person::query()->where('first_name', 'like', 'Child%')->count());
    }

    // --- Review 0.45 ---------------------------------------------------------------------------------------------------

    public function test_the_cron_job_goes_on_with_the_rights_of_the_token_that_started_the_import(): void
    {
        // The token may import, but not change custom fields (no people:write): every row with the field is refused – also
        // the rows that the cron job imports later, without a token of its own.
        $field = PersonField::query()->create(['name' => 'Shirt size', 'type' => 'text']);
        $token = ApiToken::issue($this->admin, 'import', ['import:write'])['plain'];
        $rows = array_map(fn (array $row) => $row + ['field:'.$field->id => 'XL'], $this->rows(30));
        $this->withToken($token)->postJson('/api/v1/imports/people', ['source' => 'club', 'rows' => $rows])->assertStatus(202)
            ->assertJsonPath('data.stats.skipped', PeopleImporter::BLOCK);
        $this->assertNull(ApiContext::token());
        Auth::forgetUser(); // the cron job: no person, no token

        Artisan::call('kasmin:continue');
        $batch = ImportBatch::query()->sole();
        $this->assertSame(['imported', 30, 0], [$batch->status, $batch->stats['skipped'] ?? null, $batch->stats['created'] ?? null]);
        $this->assertSame(0, PersonFieldValue::query()->where('person_field_id', $field->id)->count(), 'no value without the right to change it');
        $this->assertNull(ApiContext::token(), 'the context of the cron job is restored');
        $this->assertNull(Auth::user());
    }

    public function test_the_cron_job_acts_as_the_person_who_started_the_import_and_stops_without_its_right(): void
    {
        $this->actingAs($this->admin);
        $batch = app(PeopleImporter::class)->start($this->rows(60), 'club');
        Auth::forgetUser();
        $actors = [];
        Person::creating(function () use (&$actors): void {
            $actors[] = Auth::id();
        });
        Artisan::call('kasmin:continue');
        $this->assertSame([(int) $this->admin->id], array_values(array_unique($actors)), 'the rows of the cron job are imported as the person who started');
        $this->assertNull(Auth::user());

        // The person lost the right to change people meanwhile: the import stops, the rows still to do are deleted.
        DB::table('role_assignments')->where('person_id', $this->admin->id)->delete();
        Permissions::forget(); // a new run of the cron job
        Artisan::call('kasmin:continue');
        $batch->refresh();
        $this->assertSame('failed', $batch->status);
        $this->assertStringContainsString('may not import people any more', (string) ($batch->stats['error'] ?? ''));
        $this->assertNull(DB::table('import_batches')->where('id', $batch->id)->value('pending'));
    }

    public function test_a_revoked_token_stops_its_import(): void
    {
        ['plain' => $plain, 'token' => $model] = ApiToken::issue($this->admin, 'import', ['import:write']);
        $id = (int) $this->withToken($plain)->postJson('/api/v1/imports/people', ['source' => 'club', 'rows' => $this->rows(30)])->assertStatus(202)->json('data.batch');
        $model->forceFill(['revoked_at' => now()])->save();
        Artisan::call('kasmin:continue');
        $batch = ImportBatch::query()->findOrFail($id);
        $this->assertSame(['failed', PeopleImporter::BLOCK], [$batch->status, $batch->stats['done'] ?? null]);
        $this->assertNull(DB::table('import_batches')->where('id', $id)->value('pending'));
    }

    public function test_a_block_the_server_stops_again_and_again_ends_the_batch_and_deletes_the_rows(): void
    {
        $batch = app(PeopleImporter::class)->start($this->rows(60), 'club');
        // The block from row 26 was started three times and never answered (the hoster stopped the process each time).
        $stats = (array) $batch->stats;
        $stats['attempt'] = ['done' => PeopleImporter::BLOCK, 'count' => PeopleImporter::ATTEMPTS];
        $batch->forceFill(['stats' => $stats])->save();

        $batch = app(PeopleImporter::class)->continue($batch);
        $this->assertSame('failed', $batch->status);
        $this->assertStringContainsString('row 26 was stopped 3 times', (string) ($batch->stats['error'] ?? ''));
        $this->assertNull(DB::table('import_batches')->where('id', $batch->id)->value('pending'));
        $this->assertSame(PeopleImporter::BLOCK, Person::query()->where('first_name', 'like', 'Child%')->count());

        // A block that ends normally starts counting again; a finished batch keeps no counter.
        $other = app(PeopleImporter::class)->start($this->rows(30), 'other');
        $this->assertSame(['done' => 0, 'count' => 1], $other->stats['attempt'] ?? null);
        $other = app(PeopleImporter::class)->continue($other);
        $this->assertSame('imported', $other->status);
        $this->assertArrayNotHasKey('attempt', (array) $other->stats);
    }

    public function test_the_error_of_the_database_is_kept_without_the_values_of_the_row(): void
    {
        $batch = app(PeopleImporter::class)->start($this->rows(60), 'club');
        Person::creating(fn (Person $person) => $person->first_name === 'Child30'
            ? throw new QueryException('sqlite', 'insert into "people" ("first_name", "last_name") values (?, ?)', ['Child30', 'Family15'], new PDOException('SQLSTATE[HY000]: General error: 13 database or disk is full'))
            : null);

        $batch = app(PeopleImporter::class)->continue($batch);
        $this->assertSame('failed', $batch->status);
        $error = (string) ($batch->stats['error'] ?? '');
        $this->assertStringStartsWith('Database error', $error);
        $this->assertStringNotContainsString('Child30', $error);
        $this->assertStringNotContainsString('Family15', $error);
    }

    public function test_the_import_page_waits_while_another_request_imports_and_says_when_the_batch_was_rolled_back(): void
    {
        $this->actingAs($this->admin)->withSession(['two_factor_passed' => true]);
        $page = Livewire::test(ImportPeoplePage::class);
        $key = (string) $page->get('cacheKey');
        Cache::put($key, array_map(fn (array $row) => $row + ['__id' => $row['source_id']], $this->rows(60)), now()->addHour());
        $mapping = array_combine(PeopleImporter::FIELDS, array_map(fn (string $f) => in_array($f, ['source_id', 'first_name', 'last_name', 'birth_date', 'family', 'guardian1_first_name', 'guardian1_last_name', 'groups'], true) ? $f : null, PeopleImporter::FIELDS));
        $page->set('data.source', 'club')->set('data.mapping', $mapping)->call('import')->assertJs('$wire.continueImport()');
        $batch = ImportBatch::query()->sole();

        // The cron job is on the batch: the page asks again in a few seconds, not at once (no flood of requests).
        $lock = Cache::lock('import-batch-'.$batch->id, 60);
        $lock->get();
        $page->call('continueImport')->assertJs('setTimeout(() => $wire.continueImport(), '.ImportPeoplePage::WAIT_MS.')');
        $lock->release();

        // Rolled back in the list of imports meanwhile: the page says so instead of "imported".
        app(PeopleImporter::class)->rollback($batch);
        $page->call('continueImport')->assertNotified((string) __('import.rolled_back'))->assertRedirect();
    }

    // --- Review after the release 0.45.0 -----------------------------------------------------------------------------

    public function test_continue_needs_the_scope_import_write_on_rest_and_mcp(): void
    {
        Settings::set('ai_processing', 'non_confidential');
        $starter = ApiToken::issue($this->admin, 'import', ['import:write'])['plain'];
        $batch = (int) $this->withToken($starter)->postJson('/api/v1/imports/people', ['source' => 'club', 'rows' => $this->rows(60)])->assertStatus(202)->json('data.batch');

        // people:write is not enough to go on with an import (it only starts the import of POST /people), people:read neither.
        foreach ([['people:write'], ['people:read', 'people:write']] as $scopes) {
            $other = ApiToken::issue($this->admin, 'other', $scopes, true)['plain'];
            $this->withToken($other)->postJson('/api/v1/imports/'.$batch.'/continue')->assertForbidden();
            $mcp = $this->withToken($other)->withHeaders(['Accept' => 'application/json, text/event-stream', 'MCP-Protocol-Version' => '2025-06-18'])
                ->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'continue_import', 'arguments' => ['id' => $batch]]]);
            $this->assertTrue((bool) ($mcp->json('error') ?? $mcp->json('result.isError')), 'continue_import without import:write is refused');
        }
        $this->assertSame(PeopleImporter::BLOCK, ImportBatch::query()->findOrFail($batch)->stats['done'] ?? null, 'nothing was imported by them');

        // With import:write via MCP it goes on (with the rights of the token that started the import).
        $assistant = ApiToken::issue($this->admin, 'assistant', ['import:write'], true)['plain'];
        $mcp = $this->withToken($assistant)->withHeaders(['Accept' => 'application/json, text/event-stream', 'MCP-Protocol-Version' => '2025-06-18'])
            ->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'continue_import', 'arguments' => ['id' => $batch]]])->assertOk();
        $this->assertFalse((bool) ($mcp->json('error') ?? $mcp->json('result.isError')), (string) $mcp->json('result.content.0.text'));
        $this->assertSame(2 * PeopleImporter::BLOCK, ImportBatch::query()->findOrFail($batch)->stats['done'] ?? null);
    }

    public function test_a_second_rollback_that_read_the_batch_before_the_first_one_ended_is_refused(): void
    {
        $this->actingAs($this->admin);
        TimeBudget::$seconds = null;
        $batch = app(PeopleImporter::class)->start([['source_id' => 'x1', 'first_name' => 'Kim', 'last_name' => 'Kern', 'birth_date' => '1990-01-01']], 'club');
        $this->assertSame('imported', $batch->status);
        $stale = ImportBatch::query()->findOrFail($batch->id); // the second click, read before the first rollback ended
        app(PeopleImporter::class)->rollback($batch);

        try {
            app(PeopleImporter::class)->rollback($stale);
            $this->fail('a batch is rolled back once');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('already rolled back', $e->getMessage());
        }
        $this->assertSame(1, DB::table('audit_events')->where('action', 'import.batch_rolled_back')->count());
    }

    public function test_the_start_of_a_block_is_noted_on_the_batch_as_it_is_in_the_database_not_as_it_was_read(): void
    {
        $batch = app(PeopleImporter::class)->start($this->rows(60), 'club');
        $stale = ImportBatch::query()->findOrFail($batch->id);
        app(PeopleImporter::class)->continue($batch); // another process imports the next block meanwhile
        $this->assertSame(2 * PeopleImporter::BLOCK, $batch->refresh()->stats['done'] ?? null);

        // The first process notes the start of its next block with the batch it read before.
        (new ReflectionMethod(PeopleImporter::class, 'attempt'))->invoke(app(PeopleImporter::class), $stale);
        $stats = (array) ImportBatch::query()->findOrFail($batch->id)->stats;
        $this->assertSame(2 * PeopleImporter::BLOCK, $stats['done'] ?? null, 'the progress of the other process stays');
        $this->assertSame(2 * PeopleImporter::BLOCK, $stats['created'] ?? null);

        app(PeopleImporter::class)->continue($stale);
        $this->assertSame(['imported', 60], [$stale->refresh()->status, $stale->stats['created'] ?? null]);
        $this->assertSame(60, Person::query()->where('first_name', 'like', 'Child%')->count(), 'no row was imported twice');
    }

    public function test_a_legal_guardian_anonymised_between_two_blocks_gets_no_further_child(): void
    {
        $this->actingAs($this->admin);
        $rows = [];
        for ($i = 0; $i < 30; $i++) {
            $rows[] = ['source_id' => 's'.$i, 'first_name' => 'Kid'.$i, 'last_name' => 'Same', 'birth_date' => '2016-03-01', 'family' => 'one',
                'guardian1_first_name' => 'Robin', 'guardian1_last_name' => 'Same'];
        }
        $batch = app(PeopleImporter::class)->start($rows, 'club');
        $guardian = Person::query()->where('first_name', 'Robin')->sole();
        app(Privacy::class)->anonymise($guardian, 'test');

        app(PeopleImporter::class)->continue($batch);
        $kid = Person::query()->where('first_name', 'Kid29')->sole();
        $this->assertNotContains((int) $guardian->id, $kid->guardians()->pluck('people.id')->map(fn ($id) => (int) $id)->all(), 'not the anonymised person');
        $this->assertSame(1, DB::table('guardianships')->where('child_id', $kid->id)->count(), 'a new legal guardian of the name instead');
    }

    public function test_an_error_of_the_database_is_logged_without_the_values_of_the_row(): void
    {
        Exceptions::fake();
        $batch = app(PeopleImporter::class)->start($this->rows(60), 'club');
        Person::creating(fn (Person $person) => $person->first_name === 'Child30'
            ? throw new QueryException('mysql', 'insert into `people` (`first_name`, `last_name`) values (?, ?)', ['Child30', 'Family15'], new PDOException("SQLSTATE[23000]: Integrity constraint violation: 1062 Duplicate entry 'Child30' for key 'x'"))
            : null);

        $this->assertSame('failed', app(PeopleImporter::class)->continue($batch)->status);
        Exceptions::assertNotReported(QueryException::class); // its message holds the values of the row
        Exceptions::assertReported(function (RuntimeException $e): bool {
            for ($text = '', $next = $e; $next !== null; $next = $next->getPrevious()) {
                $text .= $next->getMessage();
            }

            return str_contains($text, 'database error (SQLSTATE') && ! str_contains($text, 'Child30') && ! str_contains($text, 'Family15');
        });
    }
}
