<?php

namespace Tests\Feature\Import;

use App\Filament\Pages\ImportPeoplePage;
use App\Models\ApiToken;
use App\Models\ImportBatch;
use App\Models\Person;
use App\Models\Role;
use App\Support\Import\PeopleImporter;
use App\Support\Install\Defaults;
use App\Support\System\TimeBudget;
use Filament\Http\Middleware\AuthenticateSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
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
}
