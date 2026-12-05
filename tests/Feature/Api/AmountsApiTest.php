<?php

namespace Tests\Feature\Api;

use App\Models\ApiToken;
use App\Models\Invoice;
use App\Models\Person;
use App\Models\Role;
use App\Support\Accounting\Periods;
use App\Support\Api\Amount;
use App\Support\Install\Defaults;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Q40 (0.40): amounts with more than two decimal places are refused (422) in the REST API and via MCP instead of being
 * rounded to whole cents silently. One rule (App\Support\Api\Amount) for every field that takes money.
 */
class AmountsApiTest extends TestCase
{
    use RefreshDatabase;

    /** Names of fields that take money; percentages and quantities are no money. */
    private const string MONEY = '/(amount|price|fee|discount|cost|proceeds|debit|credit|returned|opening_value)$/';

    public function test_the_rule_takes_whole_cents_only(): void
    {
        // Zeros at the end of the decimal places change nothing: the string "120.500" counts as the JSON number 120.500 does.
        foreach ([12, 0, -5, 12.3, 12.34, '12.34', '12', '-0.5', 1000000, 0.1 + 0.6, 120.500, '120.500', '12.3000', '7.00'] as $valid) {
            $this->assertTrue(Amount::valid($valid), var_export($valid, true));
        }
        foreach ([12.345, '12.345', '0.001', '12.3450', '12.0001', 0.1 + 0.2, '1e3', '12,34', '', 'abc', INF] as $invalid) {
            $this->assertFalse(Amount::valid($invalid), var_export($invalid, true));
        }
        $this->assertSame([1230, 1234, -50, 0, 12050], [Amount::cents(12.3), Amount::cents('12.34'), Amount::cents('-0.5'), Amount::cents(0), Amount::cents('120.500')]);
    }

    public function test_every_field_of_money_has_the_rule_and_is_converted_in_one_place(): void
    {
        $files = [...glob(app_path('Http/Controllers/Api/*.php')) ?: [], app_path('Support/Api/AutomationInput.php')];
        $fields = 0;
        foreach ($files as $file) {
            $source = (string) file_get_contents($file);
            preg_match_all("/'([a-z_.*]+)' => \[([^\]]*'numeric'[^\]]*)\]/", $source, $matches, PREG_SET_ORDER);
            foreach ($matches as [, $field, $rules]) {
                if (preg_match(self::MONEY, $field) === 1) {
                    $fields++;
                    $this->assertStringContainsString('Amount::rule()', $rules, basename($file).": the money field {$field} needs the rule Amount (Q40)");
                }
            }
            if (! str_ends_with($file, 'Amount.php')) {
                $this->assertDoesNotMatchRegularExpression('/\(float\) \$[a-z]+\[[^\]]+\]\) \* 100/', $source, basename($file).' converts money itself: use Amount::cents()');
            }
        }
        $this->assertGreaterThanOrEqual(25, $fields);
    }

    public function test_rest_and_mcp_refuse_more_than_two_decimal_places(): void
    {
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        $person = Person::factory()->create(['first_name' => 'Alex', 'last_name' => 'Admin', 'locale' => 'en', 'birth_date' => '1980-01-01']);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $admin = self::loginAddress($person->id, 'alex@example.org');
        $kim = Person::factory()->create(['first_name' => 'Kim', 'last_name' => 'Lee', 'locale' => 'en', 'birth_date' => '1990-01-01']);
        app(Periods::class)->create('2027', '2027-01-01', '2027-12-31');
        $this->travelTo('2027-06-15 10:00');
        Settings::set('ai_processing', 'non_confidential');
        $rest = ApiToken::issue($admin, 'rest', ['finance:read', 'finance:write', 'people:read', 'approvals:decide'])['plain']; // an advance needs approvals:decide (PA2)
        $mcp = ApiToken::issue($admin, 'assistant', ['finance:read', 'finance:write', 'people:read'], true)['plain'];

        $invoice = ['payer' => $kim->public_id, 'lines' => [['description' => 'Camp', 'amount' => 120.005]]];
        $this->withToken($rest)->postJson('/api/v1/invoices', $invoice)->assertStatus(422)
            ->assertJsonPath('errors', ['lines.0.amount' => ['The field lines.0.amount is an amount with at most two decimal places (whole cents); 120.005 is not rounded.']]);
        $this->assertSame(0, Invoice::query()->count());
        $answer = $this->withToken($mcp)->withHeaders(['Accept' => 'application/json, text/event-stream', 'MCP-Protocol-Version' => '2025-06-18'])
            ->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'create_invoice', 'arguments' => $invoice]])->assertOk();
        $this->assertTrue((bool) $answer->json('result.isError'));
        $this->assertStringContainsString('HTTP 422', (string) $answer->json('result.content.0.text'));
        $this->assertStringContainsString('at most two decimal places', (string) $answer->json('result.content.0.text'));
        $this->assertSame(0, Invoice::query()->count());
        // Two places (also as a string) are fine.
        $this->withToken($rest)->postJson('/api/v1/invoices', ['payer' => $kim->public_id, 'lines' => [['description' => 'Camp', 'amount' => '120.50']]])->assertCreated();
        $this->assertSame(12050, Invoice::query()->sole()->total_cents);

        // More places elsewhere: an expense claim, an advance, a booking, a budget.
        $this->withToken($rest)->postJson('/api/v1/expense-claims', ['person' => $kim->public_id, 'date' => '2027-06-01', 'amount' => 9.999, 'purpose' => 'Paper'])
            ->assertStatus(422)->assertJsonValidationErrors('amount');
        $this->withToken($rest)->postJson('/api/v1/advances', ['person' => $kim->public_id, 'amount' => 50.001, 'account' => 'cash', 'date' => '2027-06-01'])
            ->assertStatus(422)->assertJsonValidationErrors('amount');
        $this->withToken($rest)->postJson('/api/v1/accounting/bookings', ['date' => '2027-06-01', 'text' => 'Opening', 'lines' => [
            ['account' => 'Bank', 'debit' => 10.555], ['account' => 'Donations', 'credit' => 10.555],
        ]])->assertStatus(422)->assertJsonValidationErrors(['lines.0.debit', 'lines.1.credit']);
    }
}
