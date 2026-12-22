<?php

namespace Tests\Feature\Api;

use App\Models\Account;
use App\Models\ApiToken;
use App\Models\JournalLine;
use App\Models\Organisation;
use App\Models\Person;
use App\Models\Role;
use App\Models\SupplierInvoice;
use App\Models\TransferBatch;
use App\Support\Accounting\Periods;
use App\Support\Install\Defaults;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\JsonResponse;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Suppliers and supplier invoices via REST and MCP (0.33), with the rules of the admin interface. */
class SupplierInvoicesApiTest extends TestCase
{
    use RefreshDatabase;

    private Person $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-06-30 10:00');
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        Settings::set('organisation_iban', 'AT611904300234573201');
        Settings::set('ai_processing', 'non_confidential');
        app(Periods::class)->create('2027', '2027-01-01', '2027-12-31');
        $person = Person::factory()->create(['birth_date' => '1980-01-01']);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $this->user = self::loginAddress($person->id, 'owner@example.org');
    }

    /** @param  list<string>  $scopes */
    private function token(array $scopes = ['finance:read', 'finance:write', 'finance:sepa', 'approvals:decide'], bool $mcp = false): string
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

    /** @return TestResponse<JsonResponse> */
    private function invoice(string $token, string $supplier, string $number, float $amount, string $date = '2027-06-01', string $due = '2027-07-15'): TestResponse
    {
        return $this->withToken($token)->postJson($this->url('/supplier-invoices'), [
            'supplier' => $supplier, 'number' => $number, 'issued_on' => $date, 'due_on' => $due, 'amount' => $amount, 'account' => 'Accommodation', 'text' => 'Summer camp',
        ]);
    }

    public function test_suppliers_with_a_masked_iban_unique_names_and_deleting_only_unused_ones(): void
    {
        $token = $this->token();
        $read = $this->token(['finance:read']);
        $this->withToken($read)->postJson('/api/v1/organisations', ['is_supplier' => true, 'name' => 'Hillside Lodge'])->assertForbidden();
        $lodge = $this->withToken($token)->postJson('/api/v1/organisations', ['is_supplier' => true, 'name' => 'Hillside Lodge', 'iban' => 'AT48 3200 0000 1234 5864', 'customer_number' => 'K-4711'])
            ->assertCreated()->json('data');
        $this->assertSame(['AT** **** **** **** 5864', 'K-4711', 0, true, true], [$lodge['iban'], $lodge['customer_number'], $lodge['open'], $lodge['active'], $lodge['deletable']]);
        $this->withToken($token)->postJson('/api/v1/organisations', ['is_supplier' => true, 'name' => 'hillside lodge'])->assertUnprocessable();
        $this->withToken($token)->postJson('/api/v1/organisations', ['is_supplier' => true, 'name' => 'Bad', 'iban' => 'AT00 1234'])->assertUnprocessable();
        $this->withToken($read)->getJson('/api/v1/organisations')->assertOk()->assertJsonPath('data.0.name', 'Hillside Lodge')->assertJsonMissing(['iban' => 'AT483200000012345864']);

        $this->withToken($token)->patchJson('/api/v1/organisations/Hillside Lodge', ['email' => 'office@example.org'])->assertOk()->assertJsonPath('data.iban', 'AT** **** **** **** 5864');
        $this->withToken($token)->patchJson('/api/v1/organisations/'.$lodge['id'], ['iban' => null])->assertOk()->assertJsonPath('data.iban', null);
        $this->withToken($token)->patchJson('/api/v1/organisations/Nobody', ['email' => 'x@example.org'])->assertNotFound();

        $mcp = $this->token(['finance:read', 'finance:write', 'approvals:decide'], true);
        $this->assertSame('DE** **** **** **** **30 00', $this->tool($mcp, 'update_organisation', ['organisation' => 'Hillside Lodge', 'iban' => 'DE89370400440532013000'])['data']['iban'] ?? null);
        $cleared = (array) ($this->tool($mcp, 'update_organisation', ['organisation' => 'Hillside Lodge', 'clear' => ['iban', 'email']])['data'] ?? []);
        $this->assertArrayHasKey('email', $cleared);
        $this->assertSame([null, null], [$cleared['email'], $cleared['iban']]);
        $this->assertSame('Rapid Coaches', $this->tool($mcp, 'create_organisation', ['is_supplier' => true, 'name' => 'Rapid Coaches'])['data']['name'] ?? null);
        $this->assertSame(['Hillside Lodge', 'Rapid Coaches'], array_column($this->tool($mcp, 'list_organisations', ['active' => true])['data'] ?? [], 'name'));

        $this->invoice($token, 'Hillside Lodge', '2027-118', 100)->assertCreated();
        $this->withToken($token)->deleteJson('/api/v1/organisations/Hillside Lodge')->assertUnprocessable();
        $this->tool($mcp, 'delete_organisation', ['organisation' => 'Rapid Coaches']);
        $this->assertSame(['Hillside Lodge'], Organisation::query()->pluck('name')->all());
    }

    public function test_invoices_are_entered_paid_cancelled_and_reversed_and_the_sepa_file_is_not_for_mcp(): void
    {
        $token = $this->token();
        $this->withToken($token)->postJson('/api/v1/organisations', ['is_supplier' => true, 'name' => 'Hillside Lodge', 'iban' => 'AT483200000012345864'])->assertCreated();
        $this->withToken($token)->postJson('/api/v1/organisations', ['is_supplier' => true, 'name' => 'Rapid Coaches', 'iban' => 'DE89370400440532013000'])->assertCreated();
        $house = $this->invoice($token, 'Hillside Lodge', '2027-118', 2400)->assertCreated()->json('data');
        $this->assertSame(['open', 2400, 2400, 'Accommodation', false], [$house['status'], $house['amount'], $house['open'], $house['account']['name'], $house['overdue']]);
        $this->invoice($token, 'Hillside Lodge', '2027-118', 2400)->assertUnprocessable()->assertJsonPath('message', 'The invoice 2027-118 of Hillside Lodge has already been entered.');
        $this->withToken($token)->postJson($this->url('/supplier-invoices'), ['supplier' => 'Nobody', 'number' => '1', 'issued_on' => '2027-06-01', 'amount' => 1, 'text' => 'x'])
            ->assertJsonValidationErrors('supplier');
        $this->withToken($token)->postJson($this->url('/supplier-invoices'), ['supplier' => 'Hillside Lodge', 'number' => '2', 'issued_on' => '2027-06-01', 'amount' => 1, 'text' => 'x', 'account' => 'Bank'])
            ->assertUnprocessable();

        // A part with a SEPA file: the file comes back via REST.
        $paid = $this->withToken($token)->postJson($this->url('/supplier-invoices/'.$house['id'].'/payments'), ['amount' => 1000, 'account' => 'bank', 'date' => '2027-06-10', 'sepa' => true])->assertOk();
        $this->assertSame(['partially_paid', 1400], [$paid->json('data.0.status'), $paid->json('data.0.open')]);
        $this->assertStringContainsString('<NbOfTxs>1</NbOfTxs>', (string) $paid->json('sepa_xml'));
        $this->assertSame(['sepa', 'AT** **** **** **** 5864'], [$paid->json('data.0.payments.0.method'), $paid->json('data.0.payments.0.iban')]);
        $this->withToken($token)->postJson($this->url('/supplier-invoices/'.$house['id'].'/payments'), ['amount' => 1500, 'account' => 'bank', 'date' => '2027-06-10'])->assertUnprocessable();
        $this->withToken($token)->postJson($this->url('/supplier-invoices/'.$house['id'].'/payments'), ['account' => 'Food', 'date' => '2027-06-10'])->assertJsonValidationErrors('account');

        // Via MCP: the payment is recorded, but the SEPA file is never in the answer.
        $mcp = $this->token(['finance:read', 'finance:write', 'approvals:decide'], true);
        $bus = $this->tool($mcp, 'create_supplier_invoice', ['supplier' => 'Rapid Coaches', 'number' => 'B-77', 'issued_on' => '2027-06-15', 'amount' => 980, 'account' => 'Travel', 'text' => 'Bus'])['data'] ?? [];
        $answer = $this->tool($mcp, 'pay_supplier_invoices', ['invoices' => [$house['id'], $bus['id']], 'account' => 'bank', 'date' => '2027-06-30']);
        $this->assertArrayNotHasKey('sepa_xml', $answer);
        $this->assertSame(['paid', 'paid'], array_column($answer['data'] ?? [], 'status'));
        $this->assertSame('transfer', $answer['data'][1]['payments'][0]['method'] ?? null);

        $listed = $this->tool($mcp, 'list_supplier_invoices', ['supplier' => 'Hillside Lodge']);
        $this->assertSame([1, 2], [$listed['meta']['total'] ?? null, count($listed['data'][0]['payments'] ?? [])]);
        $payment = (int) ($listed['data'][0]['payments'][1]['id'] ?? 0);
        $this->assertSame('partially_paid', $this->tool($mcp, 'reverse_supplier_payment', ['payment' => $payment, 'reason' => 'Bank refused the transfer'])['data']['status'] ?? null);
        $cancelled = $this->tool($mcp, 'cancel_supplier_invoice', ['invoice' => $house['id'], 'reason' => 'Credit note for one room less'])['data'] ?? [];
        $this->assertSame(['paid', 1400, 0], [$cancelled['status'] ?? null, $cancelled['cancelled'] ?? null, $cancelled['open'] ?? null]);
        $this->withToken($token)->postJson($this->url('/supplier-payments/'.$payment.'/reverse'), ['reason' => 'again'])->assertUnprocessable();

        // Overdue, and the report of what is still to pay.
        $late = $this->invoice($token, 'Rapid Coaches', 'B-80', 50, '2027-06-02', '2027-06-20')->json('data');
        $this->assertSame([$late['id']], array_column((array) $this->withToken($token)->getJson($this->url('/supplier-invoices?overdue=1'))->json('data'), 'id'));
        $this->assertSame(1, $this->withToken($token)->getJson($this->url('/supplier-invoices?status=open'))->json('meta.total'));
        $report = $this->withToken($token)->getJson($this->url('/reports/payables?date=2027-06-30'))->assertOk()->json('data');
        $this->assertSame(['Rapid Coaches', 'B-80'], array_slice($report['rows'][0], 0, 2));
        $this->assertSame('10', $report['rows'][0][7], 'days overdue');
        $this->assertSame(50, $this->tool($mcp, 'pay_supplier_invoice', ['invoice' => $late['id'], 'account' => 'cash', 'date' => '2027-06-30'])['data'][0]['paid'] ?? null);
        $this->assertSame(0, SupplierInvoice::query()->whereIn('status', SupplierInvoice::OPEN)->count());
    }

    public function test_paying_several_invoices_of_one_supplier_makes_one_transfer_each(): void
    {
        $token = $this->token();
        $this->withToken($token)->postJson('/api/v1/organisations', ['is_supplier' => true, 'name' => 'Hillside Lodge', 'iban' => 'AT483200000012345864'])->assertCreated();
        $a = $this->invoice($token, 'Hillside Lodge', 'L-1', 10)->json('data.id');
        $b = $this->invoice($token, 'Hillside Lodge', 'L-2', 20)->json('data.id');
        $paid = $this->withToken($token)->postJson($this->url('/supplier-invoices/pay'), ['invoices' => [$a, $b], 'account' => 'bank', 'date' => '2027-06-30', 'sepa' => true])->assertOk();
        $xml = $paid->json('sepa_xml');
        $this->assertIsString($xml);
        $this->assertStringContainsString('<NbOfTxs>2</NbOfTxs>', $xml);
        $this->assertSame(2, substr_count($xml, '<CdtTrfTxInf>'), 'never one transfer with the sum');
        $this->assertStringContainsString('<InstdAmt Ccy="EUR">10.00</InstdAmt>', $xml);
        $this->assertStringContainsString('<InstdAmt Ccy="EUR">20.00</InstdAmt>', $xml);
        $this->assertSame(['paid', 'paid'], array_column((array) $paid->json('data'), 'status'));
    }

    /** @param  array<string, mixed>  $arguments */
    private function refused(string $token, string $name, array $arguments): string
    {
        $response = $this->withToken($token)->withHeaders(['Accept' => 'application/json, text/event-stream', 'MCP-Protocol-Version' => '2025-06-18'])
            ->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $name, 'arguments' => $arguments]])->assertOk();
        $this->assertTrue((bool) $response->json('result.isError'), $name.' was not refused');

        return (string) $response->json('result.content.0.text');
    }

    public function test_an_ai_token_needs_approvals_decide_for_an_iban_and_sepa_files_need_their_scope(): void
    {
        $token = $this->token();
        $this->withToken($token)->postJson('/api/v1/organisations', ['is_supplier' => true, 'name' => 'Hillside Lodge', 'iban' => 'AT483200000012345864'])->assertCreated();
        $mcp = $this->token(['finance:read', 'finance:write'], true);

        // A prompt injection must not send the next payment elsewhere: a new or other IBAN is refused without approvals:decide.
        $this->assertStringContainsString('approvals:decide', $this->refused($mcp, 'update_organisation', ['organisation' => 'Hillside Lodge', 'iban' => 'DE89370400440532013000']));
        $this->assertStringContainsString('approvals:decide', $this->refused($mcp, 'create_organisation', ['is_supplier' => true, 'name' => 'Rapid Coaches', 'iban' => 'DE89370400440532013000']));
        $this->assertSame('AT483200000012345864', Organisation::query()->sole()->iban);
        // The same IBAN again (also written differently), other fields and removing the IBAN are fine.
        $this->tool($mcp, 'update_organisation', ['organisation' => 'Hillside Lodge', 'iban' => 'at48 3200 0000 1234 5864', 'email' => 'office@example.org']);
        $this->assertSame(['AT483200000012345864', 'office@example.org'], [Organisation::query()->sole()->iban, Organisation::query()->sole()->email]);
        $this->assertSame('Rapid Coaches', $this->tool($mcp, 'create_organisation', ['is_supplier' => true, 'name' => 'Rapid Coaches'])['data']['name'] ?? null);
        $this->tool($mcp, 'update_organisation', ['organisation' => 'Hillside Lodge', 'clear' => ['iban']]);
        $this->assertNull(Organisation::query()->where('name', 'Hillside Lodge')->value('iban'));
        // The REST API keeps finance:write for it (a human integration), and MCP with approvals:decide may.
        $this->withToken($token)->patchJson('/api/v1/organisations/Hillside Lodge', ['iban' => 'AT483200000012345864'])->assertOk();
        $decider = $this->token(['finance:read', 'finance:write', 'approvals:decide'], true);
        $this->tool($decider, 'update_organisation', ['organisation' => 'Rapid Coaches', 'iban' => 'DE89370400440532013000']);
        $this->assertSame('DE89370400440532013000', Organisation::query()->where('name', 'Rapid Coaches')->value('iban'));

        // A SEPA file only with the scope finance:sepa, the same on REST and MCP; paying at all needs approvals:decide.
        $house = $this->invoice($token, 'Hillside Lodge', '2027-118', 2400)->assertCreated()->json('data');
        $payOne = ['invoice' => $house['id'], 'account' => 'bank', 'date' => '2027-06-30', 'sepa' => true];
        foreach ([['pay_supplier_invoice', $payOne], ['pay_supplier_invoices', ['invoices' => [$house['id']], 'account' => 'bank', 'date' => '2027-06-30', 'sepa' => true]]] as [$tool, $arguments]) {
            $this->assertStringContainsString('finance:sepa', $this->refused($decider, $tool, $arguments));
        }
        $this->withToken($decider)->postJson($this->url('/supplier-invoices/'.$house['id'].'/payments'), $payOne)->assertForbidden()->assertJsonPath('message', 'The token lacks the scope finance:sepa.');
        $this->withToken($mcp)->postJson($this->url('/supplier-invoices/'.$house['id'].'/payments'), ['account' => 'bank', 'date' => '2027-06-30'])->assertForbidden()
            ->assertJsonPath('message', 'Releasing money needs the scope approvals:decide in addition to finance:write: paying supplier invoices.');
        $this->assertSame(['open', 0], [SupplierInvoice::query()->sole()->status, TransferBatch::query()->count()]);
        $this->assertSame('transfer', $this->tool($decider, 'pay_supplier_invoice', ['invoice' => $house['id'], 'account' => 'bank', 'date' => '2027-06-30', 'amount' => 100])['data'][0]['payments'][0]['method'] ?? null);
        $this->assertSame(0, TransferBatch::query()->count());
        // A token of AI assistants that a human gave finance:sepa gets the file, via MCP as via REST.
        $sepa = $this->token(['finance:read', 'finance:write', 'approvals:decide', 'finance:sepa'], true);
        $answer = $this->tool($sepa, 'pay_supplier_invoice', ['invoice' => $house['id'], 'account' => 'bank', 'date' => '2027-06-30', 'amount' => 100, 'sepa' => true]);
        $this->assertStringContainsString('<NbOfTxs>1</NbOfTxs>', (string) ($answer['sepa_xml'] ?? ''));
        $this->assertSame(1, TransferBatch::query()->count());
    }

    public function test_a_typed_booking_names_the_supplier_only_on_the_payables(): void
    {
        $token = $this->token();
        $this->withToken($token)->postJson('/api/v1/organisations', ['is_supplier' => true, 'name' => 'Hillside Lodge'])->assertCreated();
        $this->withToken($token)->postJson($this->url('/bookings'), ['date' => '2027-01-01', 'text' => 'Opening', 'lines' => [
            ['account' => 'Funds (equity)', 'debit' => 300], ['account' => 'Payables to suppliers', 'credit' => 300, 'supplier' => 'Hillside Lodge'],
        ]])->assertCreated()->assertJsonPath('data.lines.1.supplier.name', 'Hillside Lodge');
        $this->assertSame(1, JournalLine::query()->where('account_id', Account::system('supplier_payables')->id)->whereNotNull('supplier_id')->count());
        $this->withToken($token)->postJson($this->url('/bookings'), ['date' => '2027-01-01', 'text' => 'Wrong', 'lines' => [
            ['account' => 'Bank', 'debit' => 300, 'supplier' => 'Hillside Lodge'], ['account' => 'Donations', 'credit' => 300],
        ]])->assertJsonValidationErrors('lines.0.supplier');
    }
}
