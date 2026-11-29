<?php

namespace Tests\Feature\Api;

use App\Models\Account;
use App\Models\ApiToken;
use App\Models\FixedAsset;
use App\Models\Person;
use App\Models\Role;
use App\Models\User;
use App\Support\Accounting\Balances;
use App\Support\Accounting\Periods;
use App\Support\Install\Defaults;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Fixed assets via REST and MCP (0.33), with the rules of the admin interface. */
class FixedAssetsApiTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-06-30 10:00');
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        Settings::set('ai_processing', 'non_confidential');
        app(Periods::class)->create('2027', '2027-01-01', '2027-12-31');
        $person = Person::factory()->create(['locale' => 'en', 'birth_date' => '1980-01-01']);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $this->user = User::query()->create(['name' => 'Owner', 'email' => 'owner@example.org', 'password' => 'x', 'person_id' => $person->id]);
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

    public function test_register_change_dispose_undo_and_delete_via_rest(): void
    {
        $token = $this->token();
        $this->withToken($this->token(['finance:read']))->postJson($this->url('/assets'), ['name' => 'Tent'])->assertForbidden();
        $tent = $this->withToken($token)->postJson($this->url('/assets'), [
            'name' => 'Tent', 'acquired_on' => '2027-03-15', 'cost' => 1200, 'useful_life_years' => 5, 'acquisition' => 'booking', 'paid_from' => 'bank',
        ])->assertCreated()->json('data');
        $this->assertSame(['booking', 240, 'Equipment (fixed assets)', 'Depreciation', 1120, null, false], [$tent['acquisition'], $tent['depreciation_per_year'],
            $tent['account']['name'], $tent['depreciation_account']['name'], $tent['book_value'], $tent['start_value'], $tent['has_bookings']]);
        $this->assertSame(-120000, app(Balances::class)->account(Account::system('bank'), '2027-12-31'));
        $this->withToken($token)->postJson($this->url('/assets'), ['name' => 'X', 'acquired_on' => '2027-03-15', 'cost' => 10, 'useful_life_years' => 2, 'acquisition' => 'booking'])
            ->assertJsonValidationErrors('paid_from');
        $this->withToken($token)->postJson($this->url('/assets'), ['name' => 'X', 'acquired_on' => '2027-03-15', 'cost' => 10, 'useful_life_years' => 2, 'account' => 'Bank'])->assertUnprocessable();

        $this->withToken($token)->patchJson($this->url('/assets/'.$tent['id']), ['cost' => 1000])->assertUnprocessable();
        $this->withToken($token)->patchJson($this->url('/assets/'.$tent['id']), ['name' => 'Big tent', 'useful_life_years' => 4])->assertOk()->assertJsonPath('data.useful_life_years', 4);

        $closing = $this->withToken($token)->getJson($this->url('/periods/2027/closing'))->assertOk()->json('data.depreciation');
        $this->assertSame([['asset' => ['id' => $tent['id'], 'name' => 'Big tent'], 'amount' => 250, 'account' => ['id' => Account::system('depreciation')->id, 'name' => 'Depreciation'],
            'cost_center' => ['id' => $closing[0]['cost_center']['id'], 'name' => 'General']]], $closing, '10 months of 25.00');

        $sold = $this->withToken($token)->postJson($this->url('/assets/'.$tent['id'].'/dispose'), ['date' => '2027-06-10', 'proceeds' => 900])->assertJsonValidationErrors('account');
        $sold = $this->withToken($token)->postJson($this->url('/assets/'.$tent['id'].'/dispose'), ['date' => '2027-06-10', 'proceeds' => 900, 'account' => 'cash', 'note' => 'Sold'])
            ->assertOk()->json('data');
        $this->assertSame(['2027-06-10', 900, 'Cash', 0, true], [$sold['disposed_on'], $sold['disposal_proceeds'], $sold['disposal_account']['name'], $sold['book_value'], $sold['has_bookings']]);
        $this->withToken($token)->postJson($this->url('/assets/'.$tent['id'].'/undo-disposal'))->assertOk()->assertJsonPath('data.disposed_on', null);
        $this->withToken($token)->deleteJson($this->url('/assets/'.$tent['id']))->assertUnprocessable();

        $report = $this->withToken($token)->getJson($this->url('/reports/fixed_assets?period=2027'))->assertOk()->json('data');
        $this->assertSame('Fixed assets 2027 (provisional, not closed)', $report['title']);
        $this->assertSame(['Big tent', '1.200,00 €', '250,00 €', '950,00 €'], [$report['rows'][0][0], $report['rows'][0][6], $report['rows'][0][7], $report['rows'][0][9]]);

        // An invoice on the asset account registers the asset.
        $this->withToken($token)->postJson($this->url('/suppliers'), ['name' => 'Tent Rental Ltd'])->assertCreated();
        $this->withToken($token)->postJson($this->url('/supplier-invoices'), ['supplier' => 'Tent Rental Ltd', 'number' => 'T-15', 'issued_on' => '2027-04-01', 'amount' => 600,
            'account' => 'Equipment (fixed assets)', 'text' => 'Kitchen tent', 'asset' => ['useful_life_years' => 3]])->assertCreated();
        $kitchen = FixedAsset::query()->where('name', 'Kitchen tent')->firstOrFail();
        $this->assertSame([3, 'invoice'], [$kitchen->useful_life_years, $kitchen->acquisition]);
        $this->assertCount(2, (array) $this->withToken($token)->getJson($this->url('/assets?disposed=0'))->json('data'));
        $this->assertCount(0, (array) $this->withToken($token)->getJson($this->url('/assets?disposed=1'))->json('data'));
    }

    public function test_the_tools_for_an_assistant(): void
    {
        $mcp = $this->token(['finance:read', 'finance:write'], true);
        $projector = $this->tool($mcp, 'create_fixed_asset', ['name' => 'Projector', 'acquired_on' => '2027-01-01', 'cost' => 1000, 'useful_life_years' => 3, 'note' => 'Office'])['data'] ?? [];
        $this->assertSame(['existing', 'Office'], [$projector['acquisition'] ?? null, $projector['note'] ?? null]);
        $cleared = (array) ($this->tool($mcp, 'update_fixed_asset', ['asset' => $projector['id'], 'clear' => ['note'], 'cost' => 900])['data'] ?? []);
        $this->assertSame([null, 900], [$cleared['note'], $cleared['cost']]);
        $this->assertSame(['Projector'], array_column($this->tool($mcp, 'list_fixed_assets', ['disposed' => false])['data'] ?? [], 'name'));
        $this->assertSame('2027-05-31', $this->tool($mcp, 'dispose_fixed_asset', ['asset' => $projector['id'], 'date' => '2027-05-31', 'note' => 'Broken'])['data']['disposed_on'] ?? null);
        $undone = (array) ($this->tool($mcp, 'undo_asset_disposal', ['asset' => $projector['id']])['data'] ?? []);
        $this->assertArrayHasKey('disposed_on', $undone);
        $this->assertNull($undone['disposed_on']);
        $other = $this->tool($mcp, 'create_fixed_asset', ['name' => 'Typo', 'acquired_on' => '2027-01-01', 'cost' => 10, 'useful_life_years' => 1])['data'] ?? [];
        $this->tool($mcp, 'delete_fixed_asset', ['asset' => $other['id']]);
        $this->assertSame(['Projector'], FixedAsset::query()->pluck('name')->all());
    }
}
