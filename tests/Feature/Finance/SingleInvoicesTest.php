<?php

namespace Tests\Feature\Finance;

use App\Filament\Resources\Invoices\Pages\ListInvoices;
use App\Filament\Resources\Invoices\Pages\ViewInvoice;
use App\Models\Account;
use App\Models\ApiToken;
use App\Models\CostCenter;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\Person;
use App\Models\Role;
use App\Models\User;
use App\Support\Accounting\CostCenters;
use App\Support\Accounting\Periods;
use App\Support\Finance\Invoices;
use App\Support\Install\Defaults;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

/**
 * R20: every line of a single invoice is booked on its own income account and cost centre – by default "Other income"
 * and the standard cost centre of that account, else the standard cost centre; in the form, REST and MCP.
 */
class SingleInvoicesTest extends TestCase
{
    use RefreshDatabase;

    private Person $payer;

    private User $admin;

    private CostCenter $camp;

    private Account $sales;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2027-03-10 12:00'));
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        Settings::set('ai_processing', 'non_confidential');
        $this->withoutMiddleware(AuthenticateSession::class);
        $this->payer = Person::factory()->create(['first_name' => 'Alex', 'last_name' => 'Ash', 'birth_date' => '1985-01-01', 'locale' => 'en',
            'street' => 'Main street 1', 'postal_code' => '1010', 'city' => 'Vienna', 'country' => 'AT']);
        $person = Person::factory()->create(['locale' => 'en']);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $this->admin = User::query()->create(['name' => 'Admin', 'email' => 'admin@example.org', 'password' => 'x', 'person_id' => $person->id]);
        // The example of docs/admin/invoices.md: an own income account "Sales" that belongs to the summer camp.
        $this->camp = CostCenter::query()->create(['name' => 'Summer camp', 'carries' => true]);
        $this->sales = Account::query()->create(['name' => 'Sales', 'type' => 'income', 'default_cost_center_id' => $this->camp->id, 'sort' => 125]);
    }

    private function actAsAdmin(): void
    {
        $this->actingAs($this->admin)->withSession(['two_factor_passed' => true]);
    }

    /** @return list<string> the lines of an entry as "account: +debit/−credit [cost centre]" */
    private function lines(JournalEntry $entry): array
    {
        return array_values($entry->lines->map(function (JournalLine $l) {
            $account = Account::query()->findOrFail($l->account_id);
            $center = $l->cost_center_id !== null ? ' ['.CostCenter::query()->whereKey($l->cost_center_id)->value('name').']' : '';

            return ($account->system_key ?? $account->name).': '.($l->debit_cents > 0 ? '+'.$l->debit_cents : '-'.$l->credit_cents).$center;
        })->all());
    }

    private function entry(Invoice $invoice, string $kind): JournalEntry
    {
        return JournalEntry::query()->where('source_type', $invoice->getMorphClass())->where('source_id', $invoice->id)->where('kind', $kind)->with('lines')->sole();
    }

    /** @return list<array{0: string, 1: int, 2: int|null, 3: int|null}> */
    private function stored(Invoice $invoice): array
    {
        return array_values($invoice->lines()->get()->map(fn (InvoiceLine $l) => [$l->description, $l->amount_cents, $l->revenue_account_id, $l->cost_center_id])->all());
    }

    public function test_the_form_suggests_other_income_and_the_cost_centre_follows_the_account(): void
    {
        Settings::set('use_cost_centers', '1');
        $this->actAsAdmin();
        $other = Account::system('other_income');
        $general = CostCenter::default();
        $page = Livewire::test(ListInvoices::class)->mountAction('single');
        $first = (string) array_key_first((array) $page->get('mountedActions.0.data.lines'));
        $page->assertSchemaStateSet(["lines.{$first}.revenue_account_id" => $other->id, "lines.{$first}.cost_center_id" => $general->id]);

        // Choosing "Sales" brings its cost centre; a cost centre chosen by hand stays when the account changes.
        $page->fillForm(['payer_id' => $this->payer->id, 'lines' => [
            $first => ['description' => 'Camp T-shirt', 'amount' => '15.00', 'revenue_account_id' => $this->sales->id],
            'key' => ['description' => 'Replacement for a lost key', 'amount' => '20', 'revenue_account_id' => $other->id, 'cost_center_id' => $general->id],
        ]])->assertSchemaStateSet(["lines.{$first}.cost_center_id" => $this->camp->id]);
        $page->fillForm(["lines.{$first}.cost_center_id" => $general->id])->fillForm(["lines.{$first}.revenue_account_id" => $other->id])
            ->assertSchemaStateSet(["lines.{$first}.cost_center_id" => $general->id])
            ->fillForm(["lines.{$first}.revenue_account_id" => $this->sales->id, "lines.{$first}.cost_center_id" => $this->camp->id])
            ->callMountedAction()->assertHasNoActionErrors();

        $invoice = Invoice::query()->sole();
        $this->assertSame(['draft', 3500, null], [$invoice->status, $invoice->total_cents, $invoice->event_id]);
        $this->assertSame([['Camp T-shirt', 1500, $this->sales->id, $this->camp->id], ['Replacement for a lost key', 2000, $other->id, $general->id]], $this->stored($invoice));
        // The draft shows what each line is booked on (only in the admin interface, not on the PDF).
        Livewire::test(ViewInvoice::class, ['record' => $invoice->getRouteKey()])->assertSee('Booked on Sales · Summer camp')->assertSee('Booked on Other income · General');
    }

    public function test_without_cost_centres_the_field_is_hidden_and_the_line_gets_the_standard_one(): void
    {
        $this->actAsAdmin();
        $page = Livewire::test(ListInvoices::class)->mountAction('single');
        $first = (string) array_key_first((array) $page->get('mountedActions.0.data.lines'));
        $page->assertFormFieldHidden("lines.{$first}.cost_center_id")->assertFormFieldVisible("lines.{$first}.revenue_account_id")
            ->fillForm(['payer_id' => $this->payer->id, 'lines' => [$first => ['description' => 'Replacement for a lost key', 'amount' => '20', 'revenue_account_id' => Account::system('donations')->id]]])
            ->callMountedAction()->assertHasNoActionErrors();

        $this->assertSame([['Replacement for a lost key', 2000, Account::system('donations')->id, CostCenter::default()->id]], $this->stored(Invoice::query()->sole()));
    }

    public function test_a_field_left_empty_means_the_suggestion(): void
    {
        Settings::set('use_cost_centers', '1');
        $this->actAsAdmin();
        $page = Livewire::test(ListInvoices::class)->mountAction('single');
        $first = (string) array_key_first((array) $page->get('mountedActions.0.data.lines'));
        $page->fillForm(['payer_id' => $this->payer->id, "lines.{$first}.description" => 'Camp T-shirt', "lines.{$first}.amount" => '15'])
            ->fillForm(["lines.{$first}.revenue_account_id" => null, "lines.{$first}.cost_center_id" => null])
            ->callMountedAction()->assertHasNoActionErrors();

        $this->assertSame([['Camp T-shirt', 1500, Account::system('other_income')->id, CostCenter::default()->id]], $this->stored(Invoice::query()->sole()));
    }

    /** The example of docs/admin/invoices.md, "Single invoices": every line is booked on its account and cost centre. */
    public function test_the_lines_are_booked_on_their_account_and_cost_centre_and_the_credit_note_mirrors_them(): void
    {
        app(Periods::class)->create('2027', '2027-01-01', '2027-12-31');
        $invoices = app(Invoices::class);
        $invoice = $invoices->issue($invoices->single($this->payer, [
            ['description' => 'Camp T-shirt', 'amount_cents' => 1500, 'revenue_account_id' => $this->sales->id],
            ['description' => 'Replacement for a lost key', 'amount_cents' => 2000],
        ]));
        $this->assertSame([['Camp T-shirt', 1500, $this->sales->id, $this->camp->id], ['Replacement for a lost key', 2000, Account::system('other_income')->id, CostCenter::default()->id]], $this->stored($invoice));
        $this->assertSame(['Alex Ash', "Main street 1\n1010 Vienna"], [$invoice->payer_name, $invoice->payer_address], 'the own address of the payer (R2)');
        $this->assertNull($invoices->single(Person::factory()->create(), [['description' => 'Camp T-shirt', 'amount_cents' => 1500]])->payer_address, 'nobody without an address gets an empty one');
        $this->assertSame(['receivables: +3500', 'Sales: -1500 [Summer camp]', 'other_income: -2000 [General]'], $this->lines($this->entry($invoice, 'invoice')));

        $credit = $invoices->cancel($invoice, 'Ordered twice');
        $this->assertSame([['Camp T-shirt (Ordered twice)', -1500, $this->sales->id, $this->camp->id], ['Replacement for a lost key (Ordered twice)', -2000, Account::system('other_income')->id, CostCenter::default()->id]], $this->stored($credit));
        $this->assertSame(['receivables: -3500', 'Sales: +1500 [Summer camp]', 'other_income: +2000 [General]'], $this->lines($this->entry($credit, 'credit_note')));
    }

    public function test_an_invoice_from_before_the_accounting_is_cancelled_with_the_accounts_of_its_lines(): void
    {
        $invoices = app(Invoices::class);
        $invoice = $invoices->issue($invoices->single($this->payer, [['description' => 'Camp T-shirt', 'amount_cents' => 1500, 'revenue_account_id' => $this->sales->id]]));
        app(Periods::class)->create('2027', '2027-03-11', '2027-12-31'); // the accounting starts after the invoice
        $this->travelTo(Carbon::parse('2027-03-12 12:00'));
        $credit = $invoices->cancel($invoice, 'Returned');

        $this->assertSame(0, JournalEntry::query()->where('kind', 'invoice')->count());
        $this->assertSame(['receivables: -1500', 'Sales: +1500 [Summer camp]'], $this->lines($this->entry($credit, 'credit_note')));
    }

    public function test_lines_written_before_and_the_rules_of_the_service(): void
    {
        app(Periods::class)->create('2027', '2027-01-01', '2027-12-31');
        // A line of a single invoice from before 0.33 has no account: booked on Other income as before.
        $old = Invoice::query()->create(['payer_id' => $this->payer->id, 'payer_name' => 'Alex Ash', 'total_cents' => 900]);
        $old->lines()->create(['description' => 'Old line', 'amount_cents' => 900, 'discount_cents' => 0]);
        $this->assertSame(['receivables: +900', 'other_income: -900 [General]'], $this->lines($this->entry(app(Invoices::class)->issue($old), 'invoice')));

        $this->expectException(RuntimeException::class);
        app(Invoices::class)->single($this->payer, [['description' => 'Not an income account', 'amount_cents' => 100, 'revenue_account_id' => Account::system('bank')->id]]);
    }

    public function test_a_reminder_fee_and_a_long_line_follow_the_single_invoice(): void
    {
        app(Periods::class)->create('2027', '2027-01-01', '2027-12-31');
        $invoices = app(Invoices::class);
        $long = str_repeat('Camp T-shirt in size M, ', 10);
        $invoice = $invoices->issue($invoices->single($this->payer, [['description' => mb_substr($long, 0, 250), 'amount_cents' => 1500, 'revenue_account_id' => $this->sales->id]]));

        // The reminder fee of a single invoice is booked on the cost centre of its line, not the standard one.
        $fee = Invoice::query()->create(['payer_id' => $this->payer->id, 'payer_name' => 'Alex Ash', 'total_cents' => 500, 'fee_for_id' => $invoice->id]);
        $fee->lines()->create(['description' => 'Reminder fee', 'amount_cents' => 500, 'discount_cents' => 0]);
        $this->assertSame(['receivables: +500', 'reminder_fees: -500 [Summer camp]'], $this->lines($this->entry($invoices->issue($fee), 'invoice')));

        // The reason fits next to a long text: the column holds 255 characters (MariaDB refuses more).
        $reason = str_repeat('x', 120);
        $credit = $invoices->cancel($invoice, $reason);
        $text = (string) $credit->lines()->value('description');
        $this->assertLessThanOrEqual(255, mb_strlen($text));
        $this->assertStringEndsWith(' ('.$reason.')', $text);
        $this->assertStringStartsWith('Camp T-shirt in size M', $text);
    }

    public function test_deleting_a_cost_centre_moves_the_lines_of_single_invoices(): void
    {
        $invoice = app(Invoices::class)->single($this->payer, [['description' => 'Camp T-shirt', 'amount_cents' => 1500, 'revenue_account_id' => $this->sales->id]]);
        $other = CostCenter::query()->create(['name' => 'Weekend', 'carries' => true]);
        $this->sales->update(['default_cost_center_id' => null]);
        app(CostCenters::class)->delete($this->camp, $other);
        $this->assertSame($other->id, $invoice->lines()->value('cost_center_id'));
        app(CostCenters::class)->delete($other, null);
        $this->assertNull($invoice->lines()->value('cost_center_id'), 'without a target: the standard rule');
    }

    public function test_single_invoices_via_rest_and_mcp(): void
    {
        $token = ApiToken::issue($this->admin, 'test', ['finance:read', 'finance:write'])['plain'];
        $read = ApiToken::issue($this->admin, 'read', ['finance:read'])['plain'];
        $body = ['payer' => $this->payer->public_id, 'lines' => [
            ['description' => 'Camp T-shirt', 'amount' => 15, 'revenue_account' => 'Sales'],
            ['description' => 'Replacement for a lost key', 'amount' => 20.5],
        ]];

        $this->withToken($read)->postJson('/api/v1/invoices', $body)->assertForbidden();
        $this->withToken($token)->postJson('/api/v1/invoices', ['payer' => $this->payer->public_id, 'lines' => [['description' => 'X', 'amount' => 1, 'revenue_account' => 'Bank']]])
            ->assertUnprocessable()->assertJsonValidationErrors('lines.0.revenue_account');
        $this->withToken($token)->postJson('/api/v1/invoices', ['payer' => $this->payer->public_id, 'lines' => [['description' => 'X', 'amount' => 1, 'cost_center' => 'Nowhere']]])
            ->assertUnprocessable()->assertJsonValidationErrors('lines.0.cost_center');
        $this->withToken($token)->postJson('/api/v1/invoices', ['payer' => $this->payer->public_id, 'lines' => []])->assertUnprocessable()->assertJsonValidationErrors('lines');
        // As in the form: an account that is switched off, an anonymised payer.
        Account::query()->create(['name' => 'Old shop', 'type' => 'income', 'active' => false]);
        $this->withToken($token)->postJson('/api/v1/invoices', ['payer' => $this->payer->public_id, 'lines' => [['description' => 'X', 'amount' => 1, 'revenue_account' => 'Old shop']]])
            ->assertUnprocessable()->assertJsonValidationErrors('lines.0.revenue_account');
        $gone = Person::factory()->create(['anonymised_at' => now()]);
        $this->withToken($token)->postJson('/api/v1/invoices', ['payer' => $gone->public_id, 'lines' => [['description' => 'X', 'amount' => 1]]])->assertNotFound();
        $this->assertSame(0, Invoice::query()->count());

        $created = $this->withToken($token)->postJson('/api/v1/invoices', $body)->assertCreated()
            ->assertJsonPath('data.status', 'draft')->assertJsonPath('data.total', 35.5)
            ->assertJsonPath('data.lines.0.revenue_account', 'Sales')->assertJsonPath('data.lines.0.cost_center', 'Summer camp')
            ->assertJsonPath('data.lines.1.revenue_account', 'Other income')->assertJsonPath('data.lines.1.cost_center', 'General')
            ->assertJsonPath('data.lines.1.revenue_account_id', Account::system('other_income')->id);
        $this->withToken($token)->postJson('/api/v1/invoices/'.$created->json('data.id').'/issue', ['send' => false])->assertOk()->assertJsonPath('data.status', 'issued');

        // The same through MCP, with a cost centre of its own.
        $mcp = ApiToken::issue($this->admin, 'assistant', ['finance:read', 'finance:write'], true)['plain'];
        $answer = (array) json_decode((string) $this->withToken($mcp)->withHeaders(['Accept' => 'application/json, text/event-stream', 'MCP-Protocol-Version' => '2025-06-18'])
            ->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'create_invoice', 'arguments' => [
                'payer' => $this->payer->public_id, 'lines' => [['description' => 'Rent of the tents', 'amount' => 80, 'revenue_account' => 'Other income', 'cost_center' => 'Summer camp']],
            ]]])->assertOk()->json('result.content.0.text'), true);
        $this->assertSame(['draft', 'Other income', 'Summer camp'], [$answer['data']['status'] ?? null, $answer['data']['lines'][0]['revenue_account'] ?? null, $answer['data']['lines'][0]['cost_center'] ?? null]);
        $this->assertSame(2, Invoice::query()->count());
    }
}
