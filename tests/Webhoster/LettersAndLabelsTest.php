<?php

namespace Tests\Webhoster;

use App\Models\ApiToken;
use App\Models\Person;
use App\Models\PrintJob;
use App\Support\Finance\Invoices;
use App\Support\Mail\Labels;
use App\Support\Mail\Letters;
use App\Support\Settings;
use App\Support\System\TimeBudget;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;

/**
 * The letters PDF of the print queue at its synchronous maximum (40 letters, each with its invoice) and labels; 120 letters in
 * the background (0.46).
 */
class LettersAndLabelsTest extends WebhosterTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Settings::set('use_letters', '1'); // N11 (34): off by default
    }

    public function test_forty_letters_with_invoices_and_two_hundred_labels(): void
    {
        Settings::set('organisation_iban', 'AT61 1904 3002 3457 3201');
        Settings::set('organisation_address', "Club house\nRiver road 2\n1234 Hilltown");
        $admin = $this->admin();
        $ids = $this->people(200, fn (int $n) => ['first_name' => 'Post'.$n, 'last_name' => 'Family'.intdiv($n, 2), 'birth_date' => '1980-01-01',
            'street' => 'Garden lane '.$n, 'postal_code' => '1234', 'city' => 'Hilltown', 'country' => 'AT', 'postal_mail' => true]);
        $invoices = app(Invoices::class);
        foreach (array_slice($ids, 0, Letters::$perPdf) as $n => $id) {
            $person = Person::query()->findOrFail($id);
            $invoice = $invoices->issue($invoices->single($person, [['description' => 'Membership fee 2027', 'amount_cents' => 4500], ['description' => 'Summer camp, deposit', 'amount_cents' => 10000 + $n]]));
            $this->assertTrue($invoices->send($invoice));
        }
        $this->assertSame(40, Letters::waiting()->count());
        $token = ApiToken::issue($admin, 'print', ['people:read', 'mail:read'])['plain'];

        $pdf = $this->measure('Letters PDF: 40 letters with their invoices (REST)', fn () => $this->withToken($token)->get('/api/v1/letters/pdf')->assertOk());
        $this->assertSame('40', $pdf->headers->get('X-Letters-Total'));
        $this->measure('Labels: 200 people, 3x8 (REST)', fn () => $this->withToken($token)->get('/api/v1/labels?people='.Person::query()->whereIn('id', $ids)->pluck('public_id')->implode(','))->assertOk());
        $this->measure('Labels of the 40 letters (REST)', fn () => $this->withToken($token)->get('/api/v1/labels?letters=1')->assertOk());
        $this->assertSame(200, Labels::$perPdf);
    }

    /**
     * 0.46: 120 letters, each with its invoice, in the background – 3 blocks of 40 joined into one file. Every block in a
     * request of its own (the time budget is used up after one block), then all of them with the time budget of a request
     * (20 s at 30 s): no request over the limits.
     */
    public function test_one_hundred_twenty_letters_in_the_background(): void
    {
        Storage::fake('local');
        Settings::set('organisation_iban', 'AT61 1904 3002 3457 3201');
        Settings::set('organisation_address', "Club house\nRiver road 2\n1234 Hilltown");
        $admin = $this->admin();
        $ids = $this->people(120, fn (int $n) => ['first_name' => 'Post'.$n, 'last_name' => 'Family'.intdiv($n, 2), 'birth_date' => '1980-01-01',
            'street' => 'Garden lane '.$n, 'postal_code' => '1234', 'city' => 'Hilltown', 'country' => 'AT', 'postal_mail' => true]);
        $invoices = app(Invoices::class);
        foreach ($ids as $n => $id) {
            $person = Person::query()->findOrFail($id);
            $invoice = $invoices->issue($invoices->single($person, [['description' => 'Membership fee 2027', 'amount_cents' => 4500], ['description' => 'Summer camp, deposit', 'amount_cents' => 10000 + $n]]));
            $this->assertTrue($invoices->send($invoice));
        }
        $this->assertSame(120, Letters::waiting()->count());
        $token = ApiToken::issue($admin, 'print', ['people:read', 'mail:read'])['plain'];

        TimeBudget::$seconds = 0.0; // one block per request
        $start = $this->measure('Letters in the background, 120 letters: block 1 of 3 (REST, start)', fn () => $this->withToken($token)->postJson('/api/v1/letters/jobs')->assertStatus(202));
        $job = (int) $start->json('data.id');
        $this->assertSame([3, 2], [$start->json('data.blocks'), $start->json('data.block')]);
        $this->measure('Letters in the background: block 2 of 3 (cron job)', fn () => Artisan::call('kasmin:continue'));
        $this->measure('Letters in the background: block 3 of 3 and joining the file (cron job)', fn () => Artisan::call('kasmin:continue'));
        $done = PrintJob::query()->findOrFail($job);
        $this->assertSame(['done', 120], [$done->status, (int) ($done->stats['letters'] ?? 0)]);
        $this->assertGreaterThanOrEqual(240, (int) ($done->stats['pages'] ?? 0), 'letter and invoice: two pages or more each');
        $this->measure('Letters in the background: download of the file (REST)', fn () => $this->withToken($token)->get('/api/v1/letters/jobs/'.$job.'/download')->assertOk());
        // The same file over MCP as an embedded resource in base64 (review 0.46, package 05): file, base64 and JSON in memory at once.
        Settings::set('ai_processing', 'non_confidential');
        $mcp = ApiToken::issue($admin, 'assistant', ['mail:read'], true)['plain'];
        $answer = $this->measure('Letters in the background: download of the file over MCP (base64)', fn () => $this->withToken($mcp)
            ->withHeaders(['Accept' => 'application/json, text/event-stream', 'MCP-Protocol-Version' => '2025-06-18'])
            ->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'download_letters_pdf', 'arguments' => ['id' => $job]]])->assertOk());
        $this->assertStringContainsString('"base64', (string) $answer->getContent());

        // With the time budget of a request: as many blocks as fit into 20 s.
        TimeBudget::$seconds = null;
        $again = $this->measure('Letters in the background, 120 letters: one request with the time budget (REST, start)', fn () => $this->withToken($token)->postJson('/api/v1/letters/jobs')->assertSuccessful());
        $requests = 1;
        while ($again->json('data.status') === 'running') {
            $this->assertLessThan(6, ++$requests);
            $again = $this->measure('Letters in the background: request '.$requests.' with the time budget (REST, continue)', fn () => $this->withToken($token)->postJson('/api/v1/letters/jobs/'.$again->json('data.id').'/continue')->assertSuccessful());
        }
        $this->assertSame('done', $again->json('data.status'));
        $this->measure('Address labels of the 120 letters in the background (REST, start)', fn () => $this->withToken($token)->postJson('/api/v1/letters/jobs', ['kind' => 'labels'])->assertCreated());
    }
}
