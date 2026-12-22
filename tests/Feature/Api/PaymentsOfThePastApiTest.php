<?php

namespace Tests\Feature\Api;

use App\Models\ApiToken;
use App\Models\Invoice;
use App\Models\OutgoingMail;
use App\Models\Payment;
use App\Models\Person;
use App\Models\Role;
use App\Support\Finance\Invoices;
use App\Support\Install\Defaults;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Taking over from another system: payments of the past are recorded without a payment confirmation (quiet), and an invoice is
 * found again by its payer, its number or the name of the payer – over REST and MCP.
 */
class PaymentsOfThePastApiTest extends TestCase
{
    use RefreshDatabase;

    private Person $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2027-03-01 10:00'));
        Storage::fake('local');
        app(Defaults::class)->install('en');
        Settings::set('ai_processing', 'all');
        $person = Person::factory()->create(['first_name' => 'Alex', 'last_name' => 'Admin']);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $this->admin = self::loginAddress($person->id, 'admin@example.org');
    }

    private function token(bool $mcp = false): string
    {
        return ApiToken::issue($this->admin, 'Import', ['finance:read', 'finance:write'], $mcp)['plain'];
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    private function tool(string $token, string $name, array $arguments): array
    {
        $answer = $this->withToken($token)->withHeaders(['Accept' => 'application/json, text/event-stream', 'MCP-Protocol-Version' => '2025-06-18'])
            ->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $name, 'arguments' => $arguments]])->assertOk();
        $text = $answer->json('result.content.0.text');
        $this->assertIsString($text);
        $this->assertFalse($answer->json('result.isError'), $text);
        $out = [];
        foreach ((array) json_decode($text, true) as $key => $value) {
            $out[(string) $key] = $value;
        }

        return $out;
    }

    private function payer(string $first, string $email): Person
    {
        $person = Person::factory()->create(['first_name' => $first, 'last_name' => 'Krause', 'birth_date' => '1990-01-01']);
        $person->contactPoints()->create(['type' => 'email', 'value' => $email]);

        return $person;
    }

    private function invoice(Person $payer, int $cents = 5000): Invoice
    {
        return app(Invoices::class)->issue(app(Invoices::class)->single($payer, [['description' => 'Course', 'amount_cents' => $cents]]));
    }

    private function confirmations(Person $payer): int
    {
        return OutgoingMail::query()->where('person_id', $payer->id)->count();
    }

    public function test_a_payment_of_the_past_is_recorded_without_a_confirmation(): void
    {
        $kim = $this->payer('Kim', 'kim@example.org');
        $token = $this->token();
        $quiet = $this->invoice($kim);
        $this->withToken($token)->postJson('/api/v1/invoices/'.$quiet->id.'/payments', ['amount' => 50, 'paid_on' => '2026-11-03', 'quiet' => true])
            ->assertCreated()->assertJsonPath('data.status', 'paid')->assertJsonPath('data.paid', 50);
        $this->assertSame(0, $this->confirmations($kim), 'no payment confirmation');
        $payment = Payment::query()->where('invoice_id', $quiet->id)->sole();
        $this->assertSame([5000, '2026-11-03'], [$payment->amount_cents, $payment->paid_on->toDateString()]);

        // Without quiet, as in the interface: the confirmation goes out when the invoice is paid in full.
        $loud = $this->invoice($kim);
        $this->withToken($token)->postJson('/api/v1/invoices/'.$loud->id.'/payments', ['amount' => 20, 'paid_on' => '2027-02-03'])->assertCreated()->assertJsonPath('data.status', 'partially_paid');
        $this->assertSame(0, $this->confirmations($kim));
        $this->withToken($token)->postJson('/api/v1/invoices/'.$loud->id.'/payments', ['amount' => 30, 'paid_on' => '2027-02-04'])->assertCreated()->assertJsonPath('data.status', 'paid');
        $this->assertSame(1, $this->confirmations($kim));
        // More than is open: the rest is a credit, quiet or not.
        $over = $this->invoice($kim);
        $this->withToken($token)->postJson('/api/v1/invoices/'.$over->id.'/payments', ['amount' => 60, 'paid_on' => '2026-12-01', 'quiet' => true])->assertCreated()->assertJsonPath('data.status', 'paid');
        $this->assertSame([1, 1000], [$this->confirmations($kim), (int) Payment::query()->where('match', 'credit')->sum('amount_cents')]);
        $this->withToken($token)->postJson('/api/v1/invoices/'.$this->invoice($kim)->id.'/payments', ['amount' => 1, 'paid_on' => '2026-12-01', 'quiet' => 'maybe'])->assertJsonValidationErrors('quiet');

        // Over MCP.
        $ann = $this->payer('Ann', 'ann@example.org');
        $mcpPaid = $this->invoice($ann);
        $answer = $this->tool($this->token(true), 'record_payment', ['id' => $mcpPaid->id, 'amount' => 50, 'paid_on' => '2026-10-01', 'quiet' => true]);
        $this->assertSame('paid', is_array($answer['data'] ?? null) ? ($answer['data']['status'] ?? null) : null);
        $this->assertSame(0, $this->confirmations($ann));
    }

    public function test_a_bank_statement_of_the_past_pays_without_confirmations(): void
    {
        $kim = $this->payer('Kim', 'kim@example.org');
        $ann = $this->payer('Ann', 'ann@example.org');
        $one = $this->invoice($kim);
        $two = $this->invoice($ann, 3000);
        $three = $this->invoice($ann, 2000);
        // One line pays one invoice, another pays two at once (both references, their sum).
        $csv = "Amount,Day,Text\n50.00,2026-12-01,{$one->reference}\n50.00,2026-12-02,{$two->reference} {$three->reference}\n";
        $layout = ['content' => $csv, 'columns' => ['amount' => 1, 'date' => 2, 'reference' => 3], 'delimiter' => ',', 'date_format' => 'Y-m-d', 'skip_rows' => 1];
        $done = $this->withToken($this->token())->postJson('/api/v1/bank-statements', $layout + ['quiet' => true])->assertOk();
        $this->assertSame([2, 2], [$done->json('data.imported'), $done->json('data.matched')]);
        $this->assertSame(['paid', 'paid', 'paid'], [$one->refresh()->status, $two->refresh()->status, $three->refresh()->status]);
        $this->assertSame([0, 0], [$this->confirmations($kim), $this->confirmations($ann)], 'no payment confirmations');

        // The next statement without quiet confirms as in the interface; over MCP quiet works the same.
        $four = $this->invoice($kim, 1000);
        $this->withToken($this->token())->postJson('/api/v1/bank-statements', ['content' => "Amount,Day,Text\n10.00,2027-02-01,{$four->reference}\n"] + $layout)->assertOk();
        $this->assertSame(['paid', 1], [$four->refresh()->status, $this->confirmations($kim)]);
        $five = $this->invoice($ann, 1500);
        $answer = $this->tool($this->token(true), 'import_bank_statement', ['content' => "Amount,Day,Text\n15.00,2026-12-24,{$five->reference}\n", 'quiet' => true] + $layout);
        $this->assertSame(1, is_array($answer['data'] ?? null) ? ($answer['data']['matched'] ?? null) : null);
        $this->assertSame(['paid', 0], [$five->refresh()->status, $this->confirmations($ann)]);
    }

    public function test_an_invoice_is_found_by_its_payer_its_number_or_the_name_of_the_payer(): void
    {
        $kim = $this->payer('Kim', 'kim@example.org');
        $ann = $this->payer('Ann', 'ann@example.org');
        $issued = $this->invoice($kim);
        $draft = app(Invoices::class)->single($kim, [['description' => 'Retry', 'amount_cents' => 1000]]);
        $other = $this->invoice($ann);
        $token = $this->token();
        $ids = fn (string $query): array => array_column((array) $this->withToken($token)->getJson('/api/v1/invoices?'.$query)->assertOk()->json('data'), 'id');

        $this->assertSame([$draft->id, $issued->id], $ids('payer='.$kim->public_id));
        $this->assertSame([$other->id], $ids('payer='.$ann->public_id));
        $this->assertSame([], $ids('payer=nobody'));
        $this->assertSame([$issued->id], $ids('search='.urlencode((string) $issued->number)));
        $this->assertSame([$other->id, $draft->id, $issued->id], $ids('search=Krause'), 'the name of the payer, newest first');
        $this->assertSame([$draft->id], $ids('payer='.$kim->public_id.'&status=draft'));
        $this->withToken($token)->getJson('/api/v1/invoices?search='.str_repeat('x', 101))->assertJsonValidationErrors('search');

        $found = $this->tool($this->token(true), 'list_invoices', ['payer' => $kim->public_id, 'search' => 'Kim']);
        $this->assertSame([$draft->id, $issued->id], array_column(is_array($found['data'] ?? null) ? $found['data'] : [], 'id'));
    }
}
