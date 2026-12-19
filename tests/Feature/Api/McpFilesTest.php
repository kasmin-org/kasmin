<?php

namespace Tests\Feature\Api;

use App\Filament\Resources\Letters\LetterResource;
use App\Mcp\ApiTool;
use App\Mcp\Tools\ExportEventList;
use App\Mcp\Tools\GetEventList;
use App\Models\Account;
use App\Models\ApiToken;
use App\Models\AuditEvent;
use App\Models\Event;
use App\Models\EventDocument;
use App\Models\Invoice;
use App\Models\JournalEntry;
use App\Models\Participation;
use App\Models\Person;
use App\Models\PrintJob;
use App\Models\Role;
use App\Support\Accounting\Journal;
use App\Support\Accounting\Periods;
use App\Support\Finance\Invoices;
use App\Support\Install\Defaults;
use App\Support\Lists\EventFolderJobs;
use App\Support\Mail\Composer;
use App\Support\Mail\Letters;
use App\Support\People\Guardianships;
use App\Support\Settings;
use App\Support\System\TimeBudget;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\JsonResponse;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Tests\TestCase;

/**
 * Package 05 (review 0.46, 2B → A): every file of the REST API is also an MCP tool, with exactly the rights of REST – the
 * tool passes the call on and the API decides (scopes, the switch "Health data", the AI setting of the
 * organisation), the audit log records the export as "mcp". The file comes as an embedded resource of MCP (a CSV as text,
 * everything else as base64) after a text with its data, up to ApiTool::$maxFileBytes; a larger one is refused with a hint
 * to REST, before it is read into memory.
 */
class McpFilesTest extends TestCase
{
    use RefreshDatabase;

    /** The tools of the files and their arguments in this test, by the scopes they need. */
    private const array TOOLS = [
        'download_event_document' => 'events:read',
        'download_invoice_pdf' => 'finance:read',
        'export_event_list' => 'events:read',
        'download_event_folder' => 'events:read,health:read',
        'download_event_folder_job' => 'events:read,health:read',
        'download_receipt' => 'finance:read',
        'download_letters_part' => 'mail:read',
        'download_letters_pdf' => 'mail:read',
        'download_labels' => 'people:read',
    ];

    private Person $admin;

    private Event $event;

    private Person $kim;

    /** @var array<string, array<string, mixed>> the arguments of each tool */
    private array $arguments = [];

    /** @var array<string, string> the REST address each tool calls */
    private array $rest = [];

    protected function setUp(): void
    {
        parent::setUp();
        Settings::set('use_letters', '1'); // N11 (34): off by default
        $this->travelTo(Carbon::parse('2027-06-01 12:00'));
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        $this->withoutMiddleware(AuthenticateSession::class);
        Storage::fake('local');
        Settings::set('ai_processing', 'all');
        Settings::set('organisation_iban', 'AT61 1904 3002 3457 3201');
        $person = Person::factory()->create(['first_name' => 'Ada', 'last_name' => 'Admin']);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $this->admin = self::loginAddress($person->id, 'admin@example.org');
        $this->kim = Person::factory()->create(['first_name' => 'Kim', 'last_name' => 'Krause', 'birth_date' => '1980-04-01',
            'street' => 'Garden lane 4', 'postal_code' => '1234', 'city' => 'Hilltown', 'country' => 'AT', 'postal_mail' => true]);
        $this->event = Event::query()->create(['title' => 'Camp 2027', 'starts_at' => '2027-08-01 09:00', 'ends_at' => '2027-08-08 16:00', 'status' => 'open']);
        $this->event->roles()->create(['role_key' => 'child', 'name' => 'Child', 'capacity' => 40]);
        foreach (['Ann', 'Ben'] as $n => $name) {
            $child = Person::factory()->create(['first_name' => $name, 'last_name' => 'Krause', 'birth_date' => '2015-0'.($n + 1).'-03']);
            app(Guardianships::class)->add($child, $this->kim, 'test');
            Participation::query()->create(['event_id' => $this->event->id, 'person_id' => $child->id, 'role_key' => 'child', 'status' => 'registered', 'registered_at' => now()]);
        }
        $event = $this->event->public_id;

        Storage::disk('local')->put(EventDocument::DIRECTORY.'/packing.pdf', "%PDF-1.4\n% packing list\n%%EOF");
        $document = EventDocument::query()->create(['event_id' => $this->event->id, 'title' => 'Packing list', 'path' => EventDocument::DIRECTORY.'/packing.pdf']);
        $invoices = app(Invoices::class);
        $invoice = $invoices->issue($invoices->single($this->kim, [['description' => 'Summer camp', 'amount_cents' => 40000]]));
        app(Periods::class)->create('2027', '2027-01-01', '2027-12-31');
        Storage::disk('local')->put('receipts/shop.pdf', "%PDF-1.4\n% receipt of the shop\n%%EOF");
        $booking = app(Journal::class)->post(['date' => '2027-05-15', 'text' => 'Shop', 'receipt_path' => 'receipts/shop.pdf'], [
            ['account' => Account::query()->where('name', 'Food')->value('id'), 'debit' => 4250], ['account' => 'cash', 'credit' => 4250],
        ]);
        app(Composer::class)->queue('application_welcome', $this->kim);
        $job = $this->eventFolderJob();
        $letters = $this->lettersJob();

        $this->arguments = [
            'download_event_document' => ['id' => $document->id],
            'download_invoice_pdf' => ['id' => $invoice->id],
            'export_event_list' => ['id' => $event, 'key' => 'participants', 'format' => 'pdf'],
            'download_event_folder' => ['id' => $event],
            'download_event_folder_job' => ['id' => $job],
            'download_receipt' => ['id' => $booking->id],
            'download_letters_part' => [],
            'download_letters_pdf' => ['id' => $letters],
            'download_labels' => ['people' => [$this->kim->public_id]],
        ];
        $this->rest = [
            'download_event_document' => '/event-documents/'.$document->id.'/download',
            'download_invoice_pdf' => '/invoices/'.$invoice->id.'/pdf',
            'export_event_list' => '/events/'.$event.'/lists/participants/export?format=pdf',
            'download_event_folder' => '/events/'.$event.'/folder',
            'download_event_folder_job' => '/event-folder/jobs/'.$job.'/download',
            'download_receipt' => '/accounting/bookings/'.$booking->id.'/receipt',
            'download_letters_part' => '/letters/pdf',
            'download_letters_pdf' => '/letters/jobs/'.$letters.'/download',
            'download_labels' => '/labels?people='.$this->kim->public_id,
        ];
    }

    protected function tearDown(): void
    {
        ApiTool::$maxFileBytes = 8 * 1048576;
        EventFolderJobs::$perBlock = 30;
        TimeBudget::$seconds = null;
        parent::tearDown();
    }

    /** An event folder made in the background, done. */
    private function eventFolderJob(): int
    {
        EventFolderJobs::$perBlock = 1;
        $token = ApiToken::issue($this->admin, 'folder', ['events:read', 'health:read'])['plain'];
        $job = $this->withToken($token)->postJson('/api/v1/events/'.$this->event->public_id.'/folder/jobs')->assertSuccessful();
        $id = PrintJob::query()->latest('id')->firstOrFail()->id;
        for ($i = 0; $job->json('data.status') === 'running' && $i < 5; $i++) {
            $job = $this->withToken($token)->postJson('/api/v1/event-folder/jobs/'.$id.'/continue')->assertSuccessful();
        }
        $this->assertSame('done', $job->json('data.status'));
        EventFolderJobs::$perBlock = 30;

        return $id;
    }

    /** A letters PDF made in the background, done. */
    private function lettersJob(): int
    {
        $token = ApiToken::issue($this->admin, 'letters', ['mail:read'])['plain'];
        $job = $this->withToken($token)->postJson('/api/v1/letters/jobs')->assertSuccessful();
        $this->assertSame('done', $job->json('data.status'));

        return (int) $job->json('data.id');
    }

    /**
     * @param  list<string>  $scopes
     */
    private function token(array $scopes, bool $ai = true, ?bool $health = null): string
    {
        return ApiToken::issue($this->admin, 'assistant', $scopes, $ai, null, $health)['plain'];
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return TestResponse<JsonResponse>
     */
    private function callTool(string $token, string $name, array $arguments): TestResponse
    {
        return $this->withToken($token)->withHeaders(['Accept' => 'application/json, text/event-stream', 'MCP-Protocol-Version' => '2025-06-18'])
            ->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $name, 'arguments' => $arguments]]);
    }

    /**
     * Calls a file tool that has to work: the data of the text before the file, and the embedded resource.
     *
     * @return array{0: array<string, mixed>, 1: array<string, mixed>}
     */
    private function file(string $token, string $name): array
    {
        $response = $this->callTool($token, $name, $this->arguments[$name])->assertOk();
        $this->assertFalse((bool) ($response->json('error') ?? $response->json('result.isError')), $name.': '.$response->json('result.content.0.text').json_encode($response->json('error')));
        $this->assertCount(2, (array) $response->json('result.content'), $name);
        $this->assertSame(['text', 'resource'], [$response->json('result.content.0.type'), $response->json('result.content.1.type')], $name);

        return [(array) json_decode((string) $response->json('result.content.0.text'), true)['data'], (array) $response->json('result.content.1.resource')];
    }

    /** The error of a tool that has to be refused. */
    private function refused(string $token, string $name, string $why): string
    {
        $response = $this->callTool($token, $name, $this->arguments[$name]);
        $this->assertTrue((bool) ($response->json('error') ?? $response->json('result.isError')), "{$name} must be refused: {$why}");

        return (string) ($response->json('result.content.0.text') ?? $response->json('error.message'));
    }

    /** The bytes REST gives for the same file. */
    private function restBytes(string $token, string $name): string
    {
        $response = $this->withToken($token)->get('/api/v1'.$this->rest[$name])->assertOk()->baseResponse;
        if ($response instanceof BinaryFileResponse) {
            return (string) file_get_contents($response->getFile()->getPathname());
        }
        if ($response instanceof StreamedResponse) {
            ob_start();
            $response->sendContent();

            return (string) ob_get_clean();
        }

        return (string) $response->getContent();
    }

    public function test_every_file_comes_over_mcp_as_it_comes_over_rest(): void
    {
        $scopes = ['events:read', 'health:read', 'finance:read', 'mail:read', 'people:read'];
        $mcp = $this->token($scopes);
        $rest = $this->token($scopes, false);
        $files = [];
        foreach (array_keys(self::TOOLS) as $name) {
            [$data, $resource] = $this->file($mcp, $name);
            $bytes = (string) base64_decode((string) ($resource['blob'] ?? ''), true);
            $this->assertSame('application/pdf', $resource['mimeType'] ?? null, $name);
            $this->assertSame(['application/pdf', 'base64', strlen($bytes)], [$data['content_type'] ?? null, $data['encoding'] ?? null, $data['size'] ?? null], $name);
            $this->assertStringStartsWith('%PDF', $bytes, $name);
            $this->assertStringEndsWith('/api/v1'.$this->rest[$name], (string) $resource['uri'], "{$name}: the uri is the same file via REST");
            $this->assertSame($resource['uri'], $data['uri'] ?? null);
            $this->assertStringEndsWith('.pdf', (string) ($data['file_name'] ?? ''), $name);
            $restBytes = $this->restBytes($rest, $name);
            // Files from the disk are the same bytes; a PDF made for the request differs at most in its time stamps.
            in_array($name, ['download_event_document', 'download_receipt', 'download_event_folder_job', 'download_letters_pdf'], true)
                ? $this->assertSame($restBytes, $bytes, $name)
                : $this->assertEqualsWithDelta(strlen($restBytes), strlen($bytes), 64, $name);
            $files[$name] = $data;
        }
        $this->assertSame(['Packing-list.pdf', 'receipt-'.JournalEntry::query()->whereNotNull('receipt_path')->value('number').'.pdf'],
            [$files['download_event_document']['file_name'], $files['download_receipt']['file_name']]);
        $this->assertSame([1, 1], [$files['download_letters_part']['letters_total'] ?? null, $files['download_letters_part']['letters_parts'] ?? null]);
        $this->assertSame([1, 0], [$files['download_labels']['labels_total'] ?? null, $files['download_labels']['labels_missing'] ?? null]);
        $this->assertSame(1, Invoice::query()->count());
    }

    public function test_a_csv_comes_as_text_and_a_spreadsheet_as_base64(): void
    {
        $mcp = $this->token(['events:read']);
        $this->arguments['export_event_list']['format'] = 'csv';
        [$data, $resource] = $this->file($mcp, 'export_event_list');
        $this->assertSame(['text/csv', 'text'], [$data['content_type'], $data['encoding']]);
        $this->assertArrayNotHasKey('blob', $resource);
        $text = (string) $resource['text'];
        $this->assertStringStartsNotWith("\xEF\xBB\xBF", $text, 'the mark for spreadsheet programs is left out');
        $this->assertStringContainsString('Ann', $text);
        $rest = (string) $this->withToken($this->token(['events:read'], false))->get('/api/v1/events/'.$this->event->public_id.'/lists/participants/export?format=csv')->getContent();
        $this->assertSame($rest, "\xEF\xBB\xBF".$text);

        $this->arguments['export_event_list']['format'] = 'xlsx';
        [$data, $resource] = $this->file($mcp, 'export_event_list');
        $this->assertSame(['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'base64'], [$data['content_type'], $data['encoding']]);
        $this->assertStringStartsWith('PK', (string) base64_decode((string) $resource['blob'], true));
        $this->assertStringContainsString('format=xlsx', (string) $resource['uri']);
    }

    public function test_the_file_of_a_list_has_every_choice_of_its_rows(): void
    {
        $mcp = $this->token(['events:read', 'people:read']);
        $properties = fn (string $tool) => array_keys((array) (app($tool)->toArray()['inputSchema']['properties'] ?? []));
        $this->assertSame([], array_values(array_diff($properties(GetEventList::class), $properties(ExportEventList::class))), 'export_event_list offers the choices of get_event_list');
        // The attendance list with its choices: the same file as via REST.
        $this->arguments['export_event_list'] = ['id' => $this->event->public_id, 'key' => 'attendance', 'format' => 'csv', 'columns' => ['age'], 'blank' => 3];
        [, $resource] = $this->file($mcp, 'export_event_list');
        $rest = (string) $this->withToken($this->token(['events:read', 'people:read'], false))
            ->get('/api/v1/events/'.$this->event->public_id.'/lists/attendance/export?format=csv&columns=age&blank=3')->getContent();
        $this->assertSame($rest, "\xEF\xBB\xBF".$resource['text']);
        $this->assertStringContainsString('blank=3', (string) $resource['uri']);
    }

    public function test_the_rights_are_those_of_rest(): void
    {
        $other = $this->token(['automations:read']);
        $otherRest = $this->token(['automations:read'], false);
        foreach (array_keys(self::TOOLS) as $name) {
            $this->refused($other, $name, 'without its scope');
            $this->withToken($otherRest)->getJson('/api/v1'.$this->rest[$name])->assertForbidden();
        }
        // One of two scopes is not enough; the scopes of reading are listed with the tool.
        foreach (self::TOOLS as $name => $needed) {
            foreach (explode(',', $needed) as $one) {
                if ($needed !== $one) {
                    $this->refused($this->token([$one]), $name, "{$one} alone");
                }
            }
        }
        // finance:read alone sees only the letters about invoices and to organisations: not the welcome letter, as in REST.
        $this->assertStringContainsString('HTTP 422', $this->refused($this->token(['finance:read']), 'download_letters_part', 'no letter it may see'));
        $this->withToken($this->token(['finance:read'], false))->getJson('/api/v1/letters/pdf')->assertUnprocessable();
        // Labels of the letters need mail:read or finance:read besides people:read, as in REST.
        $this->arguments['download_labels'] = ['letters' => true];
        $this->assertStringContainsString('HTTP 403', $this->refused($this->token(['people:read']), 'download_labels', 'labels of the letters without mail:read'));
        $this->file($this->token(['people:read', 'mail:read']), 'download_labels');
    }

    public function test_health_data_need_the_switch_of_the_token_and_the_ai_setting(): void
    {
        $confidential = ['download_event_folder', 'download_event_folder_job'];
        $this->arguments['export_event_list']['key'] = 'emergency';
        $this->rest['export_event_list'] = '/events/'.$this->event->public_id.'/lists/emergency/export?format=pdf';
        $confidential[] = 'export_event_list';
        $scopes = ['events:read', 'health:read'];

        // Without the switch "Health data" of the token: refused on both ways.
        $noSwitch = $this->token($scopes, true, false);
        foreach ($confidential as $name) {
            $this->refused($noSwitch, $name, 'without the switch of the token');
            $this->withToken($noSwitch)->getJson('/api/v1'.$this->rest[$name])->assertForbidden();
        }
        // The organisation allows the AI only non-confidential data: the same token for AI assistants is refused, on REST too.
        Settings::set('ai_processing', 'non_confidential');
        $ai = $this->token($scopes);
        foreach ($confidential as $name) {
            $this->refused($ai, $name, 'AI processing of non-confidential data only');
            $this->withToken($ai)->getJson('/api/v1'.$this->rest[$name])->assertForbidden();
        }
        $this->assertSame(0, AuditEvent::query()->whereIn('action', ['event_folder.exported', 'list.exported'])->count(), 'a refused export is not logged');
        // All data: the files come, and every export is in the audit log as "mcp", without values.
        Settings::set('ai_processing', 'all');
        foreach ($confidential as $name) {
            $this->file($ai, $name);
        }
        $logged = AuditEvent::query()->whereIn('action', ['event_folder.exported', 'list.exported'])->orderBy('id')->get();
        $this->assertSame(['event_folder.exported', 'event_folder.exported', 'list.exported'], $logged->pluck('action')->all());
        $this->assertSame(['mcp'], $logged->pluck('actor_type')->unique()->values()->all());
        $this->assertSame(['mcp'], $logged->map(fn (AuditEvent $e) => $e->meta['channel'] ?? null)->unique()->values()->all());
        $this->assertTrue((bool) ($logged->last()->meta['confidential'] ?? false));
        $this->assertStringNotContainsString('Ann', (string) json_encode($logged->pluck('meta')->all()));
    }

    public function test_the_receipt_view_is_logged_as_mcp(): void
    {
        $this->file($this->token(['finance:read']), 'download_receipt');
        $this->assertSame('mcp', AuditEvent::query()->where('action', 'journal.receipt_viewed')->sole()->actor_type);
    }

    public function test_the_invoice_pdf_the_documents_and_the_letters_are_logged_on_both_ways(): void
    {
        // 15B (package 12c): like receipts and the event folder – over MCP the file goes to the AI provider.
        $actions = ['download_event_document' => 'event.document_downloaded', 'download_invoice_pdf' => 'invoice.pdf_downloaded',
            'download_letters_part' => 'letters.pdf_downloaded', 'download_letters_pdf' => 'letters.pdf_downloaded'];
        $scopes = ['events:read', 'finance:read', 'mail:read', 'people:read'];
        $mcp = $this->token($scopes);
        $rest = $this->token($scopes, false);
        foreach ($actions as $tool => $action) {
            $this->file($mcp, $tool);
            $this->restBytes($rest, $tool);
            $logged = AuditEvent::query()->where('action', $action)->orderByDesc('id')->limit(2)->get()->reverse()->values();
            $this->assertSame([['mcp', 'mcp'], ['api', 'api']], $logged->map(fn (AuditEvent $e) => [$e->actor_type, $e->meta['channel'] ?? null])->all(), $tool);
        }
        $this->assertSame(4, AuditEvent::query()->where('action', 'letters.pdf_downloaded')->count(), 'at once and from the background');
        $categories = AuditEvent::query()->whereIn('action', array_values($actions))->pluck('category', 'action')->all();
        $this->assertEquals(['event.document_downloaded' => 'events', 'invoice.pdf_downloaded' => 'finance', 'letters.pdf_downloaded' => 'mail'], $categories);
        $document = AuditEvent::query()->where('action', 'event.document_downloaded')->firstOrFail();
        $this->assertSame([$this->event->id, 'Packing list'], [$document->meta['event_id'] ?? null, $document->meta['title'] ?? null]);
        $parts = AuditEvent::query()->where('action', 'letters.pdf_downloaded')->get()->filter(fn (AuditEvent $e) => isset($e->meta['part']));
        $this->assertSame([[1, 1]], $parts->map(fn (AuditEvent $e) => [$e->meta['letters'] ?? null, $e->meta['part'] ?? null])->unique()->values()->all());
        // No name or address of the letters or the invoice in the log.
        $meta = (string) json_encode(AuditEvent::query()->whereIn('action', array_values($actions))->pluck('meta')->all());
        $this->assertStringNotContainsString('Krause', $meta);
        $this->assertStringNotContainsString('Garden', $meta);

        // Address labels from the background are logged as labels; a refused download is not logged.
        $labels = $this->withToken($rest)->postJson('/api/v1/letters/jobs', ['kind' => 'labels'])->assertSuccessful();
        $this->assertSame('done', $labels->json('data.status'));
        $this->withToken($rest)->get('/api/v1/letters/jobs/'.PrintJob::query()->where('kind', 'labels')->sole()->id.'/download')->assertOk();
        $this->assertSame('people', AuditEvent::query()->where('action', 'labels.pdf_downloaded')->sole()->category);
        $before = AuditEvent::query()->count();
        $this->withToken($this->token(['events:read'], false))->get('/api/v1'.$this->rest['download_invoice_pdf'])->assertForbidden();
        $this->assertSame($before, AuditEvent::query()->count());
    }

    /**
     * 91B: the same downloads in the admin interface are logged with the same actions and the channel "admin" – the number of
     * the invoice, the title of the document, the number of letters or pages; no name, address or amount.
     */
    public function test_the_downloads_of_the_admin_interface_are_logged_as_admin(): void
    {
        $invoice = Invoice::query()->firstOrFail();
        $document = EventDocument::query()->firstOrFail();
        $job = PrintJob::query()->where('kind', 'letters')->firstOrFail();
        // Anonymous visitors of a public document are not logged (nor participants in the portal).
        $document->forceFill(['visibility' => 'public'])->save();
        $this->event->forceFill(['public_page' => true])->save();
        $before = AuditEvent::query()->count();
        auth()->forgetGuards(); // nobody logged in (the tokens of the set-up leave the person in the guard)
        $this->get('/event-documents/'.$document->id)->assertOk();
        $this->assertSame($before, AuditEvent::query()->count(), 'a public download is not logged');

        $this->actingAs($this->admin)->withSession(['two_factor_passed' => true]);
        $this->get(route('admin.invoices.pdf', $invoice))->assertOk();
        $this->get('/event-documents/'.$document->id)->assertOk();
        $this->get(route('admin.print-jobs.download', $job))->assertOk();
        $direct = LetterResource::download(Letters::waiting()->get(), false);
        $this->assertInstanceOf(StreamedResponse::class, $direct);

        $logged = AuditEvent::query()->where('id', '>', 0)->whereIn('action', ['invoice.pdf_downloaded', 'event.document_downloaded', 'letters.pdf_downloaded'])
            ->where('meta->channel', 'admin')->orderBy('id')->get();
        $this->assertSame(['invoice.pdf_downloaded', 'event.document_downloaded', 'letters.pdf_downloaded', 'letters.pdf_downloaded'], $logged->pluck('action')->all());
        $this->assertSame(['person'], $logged->pluck('actor_type')->unique()->values()->all());
        $this->assertSame([$this->admin->id], $logged->pluck('actor_id')->unique()->values()->all());
        $this->assertSame($invoice->number, $logged[0]->meta['number'] ?? null);
        $this->assertSame([$this->event->id, 'Packing list'], [$logged[1]->meta['event_id'] ?? null, $logged[1]->meta['title'] ?? null]);
        $this->assertSame($job->id, $logged[2]->meta['job'] ?? null);
        $this->assertSame(1, $logged[3]->meta['letters'] ?? null);
        // Ids (event_id, job) are numbers of the database and may be anything, e.g. 400 on MySQL: only the other values count.
        $meta = (string) json_encode($logged->pluck('meta')->map(fn ($m) => array_diff_key((array) $m, ['event_id' => 1, 'job' => 1]))->all());
        foreach (['Krause', 'Garden', 'Hilltown', '400'] as $secret) {
            $this->assertStringNotContainsString($secret, $meta, $secret);
        }
    }

    public function test_a_file_over_the_limit_is_refused_with_a_hint_to_rest(): void
    {
        $scopes = ['events:read', 'health:read', 'finance:read', 'mail:read', 'people:read'];
        $mcp = $this->token($scopes);
        ApiTool::$maxFileBytes = 20; // every file of this test is larger: from the disk, streamed and made in memory
        foreach (array_keys(self::TOOLS) as $name) {
            $error = $this->refused($mcp, $name, 'over the limit');
            $this->assertStringContainsString('more than MCP hands over', $error, $name);
            $this->assertStringContainsString('/api/v1'.$this->rest[$name], $error, "{$name}: the hint names the REST address");
        }
        // REST gives them still, streamed from the disk.
        $this->withToken($this->token($scopes, false))->get('/api/v1'.$this->rest['download_event_document'])->assertOk();
        // At the limit it comes.
        ApiTool::$maxFileBytes = strlen("%PDF-1.4\n% packing list\n%%EOF");
        $this->file($mcp, 'download_event_document');
    }

    public function test_an_error_of_the_api_is_the_error_of_the_tool(): void
    {
        $mcp = $this->token(['events:read', 'health:read', 'finance:read']);
        $this->arguments['download_event_document']['id'] = 999;
        $this->assertStringContainsString('HTTP 404', $this->refused($mcp, 'download_event_document', 'no such document'));
        $this->arguments['download_receipt']['id'] = JournalEntry::query()->whereNull('receipt_path')->value('id');
        $this->assertStringContainsString('HTTP 404', $this->refused($mcp, 'download_receipt', 'a booking without a receipt'));
        // The event folder after a day: 410, as in REST.
        $this->travel(25)->hours();
        $this->assertStringContainsString('HTTP 410', $this->refused($mcp, 'download_event_folder_job', 'deleted after a day'));
    }
}
