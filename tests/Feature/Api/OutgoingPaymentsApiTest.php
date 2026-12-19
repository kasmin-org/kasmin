<?php

namespace Tests\Feature\Api;

use App\Models\Account;
use App\Models\ApiToken;
use App\Models\AuditEvent;
use App\Models\JournalEntry;
use App\Models\OutgoingPayment;
use App\Models\Person;
use App\Models\Role;
use App\Models\SupplierInvoice;
use App\Support\Accounting\ExpenseClaims;
use App\Support\Accounting\Journal;
use App\Support\Accounting\Periods;
use App\Support\Accounting\SupplierInvoices;
use App\Support\Finance\Organisations;
use App\Support\Finance\Payments;
use App\Support\Install\Defaults;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\WholeAccounting;
use Tests\TestCase;

/** The outgoing payments of the bank statement via REST and MCP (0.33), with the rules of the admin interface. */
class OutgoingPaymentsApiTest extends TestCase
{
    use RefreshDatabase;
    use WholeAccounting;

    private const array MAPPING = ['date' => 0, 'amount' => 1, 'reference' => 2, 'name' => 3, 'iban' => 4, 'skip_rows' => 1, 'delimiter' => ';', 'date_format' => 'd.m.Y'];

    private Person $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-07-15 10:00');
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        Settings::set('ai_processing', 'non_confidential');
        Settings::set('organisation_iban', 'AT611904300234573201');
        app(Periods::class)->create('2027', '2027-01-01', '2027-12-31');
        $person = Person::factory()->create(['birth_date' => '1980-01-01']);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $this->user = self::loginAddress($person->id, 'owner@example.org');
    }

    /** @param  list<string>  $scopes */
    private function token(array $scopes = ['finance:read', 'finance:write'], bool $mcp = false): string
    {
        return ApiToken::issue($this->user, 'test', $scopes, $mcp)['plain'];
    }

    private function url(string $path): string
    {
        return '/api/v1/accounting'.$path;
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    private function tool(string $token, string $name, array $arguments): array
    {
        $response = $this->withToken($token)->withHeaders(['Accept' => 'application/json, text/event-stream', 'MCP-Protocol-Version' => '2025-06-18'])
            ->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $name, 'arguments' => $arguments]])->assertOk();
        $this->assertFalse((bool) $response->json('result.isError'), (string) $response->json('result.content.0.text'));

        return (array) json_decode((string) $response->json('result.content.0.text'), true);
    }

    /** @param  list<string>  $lines  date;amount;reference;name;IBAN */
    private function import(array $lines): void
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'statement');
        file_put_contents($path, "Date;Amount;Reference;Name;IBAN\n".implode("\n", $lines)."\n");
        app(Payments::class)->import($path, 'statement.csv', self::MAPPING);
        @unlink($path);
    }

    private function line(int $cents): OutgoingPayment
    {
        return OutgoingPayment::query()->where('amount_cents', $cents)->firstOrFail();
    }

    public function test_list_match_book_ignore_and_reset_via_rest(): void
    {
        $kim = Person::factory()->create(['first_name' => 'Kim', 'last_name' => 'Example', 'birth_date' => '1990-01-01']);
        app(ExpenseClaims::class)->setIban($kim, 'AT483200000012345864');
        $claim = app(ExpenseClaims::class)->approve(app(ExpenseClaims::class)->submit($kim, ['date' => '2027-06-20', 'amount_cents' => 6170, 'purpose' => 'Craft material']), $this->user);
        app(ExpenseClaims::class)->pay([$claim], Account::system('bank'), '2027-07-01', false, $this->user);
        $stamps = app(Journal::class)->post(['date' => '2027-07-02', 'text' => 'Stamps'], [
            ['account' => Account::query()->where('name', 'Postage')->value('id'), 'debit' => 9900], ['account' => 'bank', 'credit' => 9900],
        ]);
        $this->import([
            '02.07.2027;-61,70;Refund of expenses: Craft material;Kim Example;AT48 3200 0000 1234 5864',
            '03.07.2027;-99,00;Post office;;',
            '05.07.2027;-12,40;Account fees June;;',
            '30.12.2026;-5,00;Old fee;;',
        ]);
        $token = $this->token();
        $read = $this->token(['finance:read']);

        $open = $this->withToken($read)->getJson($this->url('/outgoing-payments?status=open'))->assertOk();
        $this->assertSame([3, ['Account fees June', 'Post office', 'Old fee']], [$open->json('meta.total'), array_column((array) $open->json('data'), 'reference')]);
        $matched = $this->withToken($read)->getJson($this->url('/outgoing-payments?status=matched'))->assertOk()->json('data.0');
        $this->assertSame(['auto', 'AT** **** **** **** 5864', 61.7, 'expense_payout'], [$matched['match'], $matched['iban'], $matched['bookings'][0]['amount'], $matched['bookings'][0]['kind']]);
        $this->assertStringNotContainsString('3200 0000', (string) $this->withToken($read)->getJson($this->url('/outgoing-payments'))->getContent(), 'IBANs only masked');

        // The suggestion of the post office, the candidates, a wrong match and the right one.
        $post = $this->line(9900);
        $this->assertSame([$stamps->id], $this->withToken($read)->getJson($this->url('/outgoing-payments/'.$post->id.'/candidates'))->assertOk()->json('suggestion'));
        $this->withToken($read)->postJson($this->url('/outgoing-payments/'.$post->id.'/match'))->assertForbidden();
        $fees = $this->line(1240);
        $wrong = $this->withToken($token)->postJson($this->url('/outgoing-payments/'.$fees->id.'/match'), ['bookings' => [$stamps->id]])->assertUnprocessable();
        $this->assertStringContainsString('the amounts must be the same', (string) $wrong->json('message'));
        $this->withToken($token)->postJson($this->url('/outgoing-payments/'.$post->id.'/match'))->assertOk()->assertJsonPath('data.status', 'matched')->assertJsonPath('data.match', 'confirmed');

        // The fees are booked on an account (by name), the old line is ignored, a match is reset.
        $this->withToken($token)->postJson($this->url('/outgoing-payments/'.$fees->id.'/book'), ['kind' => 'account'])->assertJsonValidationErrors('account');
        $booked = $this->withToken($token)->postJson($this->url('/outgoing-payments/'.$fees->id.'/book'), ['kind' => 'account', 'account' => 'Bank fees', 'text' => 'Fees June'])
            ->assertOk()->json('data');
        $this->assertSame(['matched', 'booked', 'Fees June', 12.4], [$booked['status'], $booked['match'], $booked['bookings'][0]['text'], $booked['bookings'][0]['amount']]);
        $this->withToken($token)->postJson($this->url('/outgoing-payments/'.$fees->id.'/book'), ['kind' => 'account', 'account' => 'Bank fees'])->assertUnprocessable();
        $old = $this->line(500);
        $this->withToken($token)->postJson($this->url('/outgoing-payments/'.$old->id.'/book'), ['kind' => 'account', 'account' => 'Bank fees'])->assertUnprocessable()
            ->assertJsonPath('message', 'This line is from before the start of the accounting: ignore it, or create the period first.');
        $this->withToken($token)->postJson($this->url('/outgoing-payments/'.$old->id.'/ignore'), ['reason' => 'Old year'])->assertOk()->assertJsonPath('data.status', 'ignored');
        $this->withToken($token)->postJson($this->url('/outgoing-payments/'.$post->id.'/reset'))->assertOk()->assertJsonPath('data.status', 'suggested')->assertJsonPath('data.auto_match', false);
        $this->assertSame(0, $this->withToken($token)->postJson($this->url('/outgoing-payments/match'))->assertOk()->json('matched'), 'a reset line is not matched by itself');
        $this->assertSame(1, AuditEvent::query()->where('action', 'bank_line.reset')->count());
    }

    public function test_not_on_the_statement_and_a_direct_debit_via_mcp(): void
    {
        $telco = app(Organisations::class)->create(['is_supplier' => true, 'name' => 'Telco', 'iban' => 'AT071100000012345678']);
        $phone = app(SupplierInvoices::class)->enter($telco, ['number' => 'T-0707', 'issued_on' => '2027-07-01', 'amount_cents' => 4500, 'text' => 'Phone',
            'account_id' => Account::query()->where('name', 'Other expenses')->value('id')]);
        $lodge = app(Organisations::class)->create(['is_supplier' => true, 'name' => 'Hillside Lodge', 'iban' => 'AT026000000001349870']);
        $house = app(SupplierInvoices::class)->enter($lodge, ['number' => 'L-1', 'issued_on' => '2027-07-01', 'amount_cents' => 100000, 'text' => 'House']);
        app(SupplierInvoices::class)->pay([$house], Account::system('bank'), '2027-07-03'); // a SEPA file that was never uploaded
        $this->import(['10.07.2027;-45,00;Direct debit T-0707;Telco;AT071100000012345678']);
        $mcp = $this->token(['finance:read', 'finance:write', 'approvals:decide'], true); // paying the invoice releases money (Q43)

        $missing = $this->tool($mcp, 'list_payouts_not_on_statement', []);
        $this->assertSame([[1000, 7, 'supplier_payment']], array_map(fn (array $r) => [$r['amount'], $r['days_before_last_line'], $r['booking']['kind']], (array) $missing['data']));
        $line = $this->tool($mcp, 'list_outgoing_payments', ['status' => 'open'])['data'][0] ?? [];
        $this->assertSame(['unmatched', 'Telco', 'AT** **** **** **** 5678'], [$line['status'] ?? null, $line['name'] ?? null, $line['iban'] ?? null]);
        $this->assertSame([], $this->tool($mcp, 'list_outgoing_payment_candidates', ['line' => $line['id']])['data'] ?? null, 'the house (1,000.00) cannot be part of 45.00');

        $booked = $this->tool($mcp, 'book_outgoing_payment', ['line' => $line['id'], 'kind' => 'supplier_invoice', 'supplier_invoice' => $phone->id]);
        $this->assertSame(['matched', 'booked', 'supplier_payment'], [$booked['data']['status'] ?? null, $booked['data']['match'] ?? null, $booked['data']['bookings'][0]['kind'] ?? null]);
        $this->assertSame('paid', SupplierInvoice::query()->findOrFail($phone->id)->status);
        $this->assertSame('mcp', AuditEvent::query()->where('action', 'bank_line.matched')->latest('id')->firstOrFail()->actor_type);
        $this->assertSame(0, $this->tool($mcp, 'rematch_outgoing_payments', [])['matched'] ?? null);
        $this->assertSame(1, JournalEntry::query()->where('kind', 'supplier_payment')->whereDate('date', '2027-07-10')->count());
    }

    public function test_booking_a_line_as_a_payout_or_a_supplier_payment_needs_approvals_decide(): void
    {
        // Q43: marking claims as paid out or a supplier invoice as paid releases money – also on the way of the bank statement.
        $kim = Person::factory()->create(['first_name' => 'Kim', 'last_name' => 'Example', 'birth_date' => '1990-01-01']);
        app(ExpenseClaims::class)->setIban($kim, 'AT483200000012345864');
        $claims = app(ExpenseClaims::class);
        $glue = $claims->approve($claims->submit($kim, ['date' => '2027-07-01', 'amount_cents' => 1250, 'purpose' => 'Glue']), $this->user);
        $telco = app(Organisations::class)->create(['is_supplier' => true, 'name' => 'Telco', 'iban' => 'AT071100000012345678']);
        $phone = app(SupplierInvoices::class)->enter($telco, ['number' => 'T-0707', 'issued_on' => '2027-07-01', 'amount_cents' => 4500, 'text' => 'Phone',
            'account_id' => Account::query()->where('name', 'Other expenses')->value('id')]);
        $this->import(['08.07.2027;-12,50;Glue;Kim Example;AT48 3200 0000 1234 5864', '10.07.2027;-45,00;Direct debit T-0707;Telco;AT071100000012345678']);
        $payout = ['kind' => 'expense_claims', 'expense_claims' => [$glue->id]];
        $debit = ['kind' => 'supplier_invoice', 'supplier_invoice' => $phone->id];

        foreach ([false, true] as $ai) {
            $token = $this->token(['finance:read', 'finance:write'], $ai);
            $this->withToken($token)->postJson($this->url('/outgoing-payments/'.$this->line(1250)->id.'/book'), $payout)->assertForbidden()
                ->assertJsonPath('message', 'Releasing money needs the scope approvals:decide in addition to finance:write: booking an outgoing line as the payout of expense claims.');
            $this->withToken($token)->postJson($this->url('/outgoing-payments/'.$this->line(4500)->id.'/book'), $debit)->assertForbidden()
                ->assertJsonPath('message', 'Releasing money needs the scope approvals:decide in addition to finance:write: booking an outgoing line as the payment of a supplier invoice.');
        }
        $refused = $this->withToken($this->token(['finance:read', 'finance:write'], true))->withHeaders(['Accept' => 'application/json, text/event-stream', 'MCP-Protocol-Version' => '2025-06-18'])
            ->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'book_outgoing_payment', 'arguments' => ['line' => $this->line(1250)->id] + $payout]])->assertOk();
        $this->assertTrue((bool) $refused->json('result.isError'));
        $this->assertStringContainsString('HTTP 403', (string) $refused->json('result.content.0.text'));
        $this->assertSame(['approved', 'open'], [$glue->refresh()->status, $phone->refresh()->status]);

        $decider = $this->token(['finance:read', 'finance:write', 'approvals:decide']);
        $this->withToken($decider)->postJson($this->url('/outgoing-payments/'.$this->line(1250)->id.'/book'), $payout)->assertOk()->assertJsonPath('data.status', 'matched');
        $this->tool($this->token(['finance:read', 'finance:write', 'approvals:decide'], true), 'book_outgoing_payment', ['line' => $this->line(4500)->id] + $debit);
        $this->assertSame(['paid', 'paid'], [$glue->refresh()->status, $phone->refresh()->status]);
    }
}
