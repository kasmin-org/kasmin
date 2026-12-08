<?php

namespace Tests\Feature\People;

use App\Filament\Resources\MembershipTypes\Pages\ManageMembershipTypes;
use App\Models\Account;
use App\Models\ApiToken;
use App\Models\MembershipType;
use App\Models\Person;
use App\Models\Role;
use App\Support\Install\Defaults;
use App\Support\Settings;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Select;
use Filament\Http\Middleware\AuthenticateSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Package 16 (5, 5b): a membership type has a "Duration" (open-ended / for the duration of an event – the value stays year or
 * event), the switch "Membership fee", and a required income account with Membership fees preselected – in the admin
 * interface, over REST and over MCP alike; the update fills the types without one.
 */
class MembershipTypeDurationTest extends TestCase
{
    use RefreshDatabase;

    private Person $admin;

    protected function setUp(): void
    {
        parent::setUp();
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        Settings::set('use_accounting', '1');
        $this->admin = Person::factory()->create();
        $this->admin->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $this->admin = self::loginAddress($this->admin->id, 'admin@example.org');
    }

    private function fees(): int
    {
        return Account::system('membership_fees')->id;
    }

    public function test_the_form_says_duration_and_membership_fee_and_requires_the_income_account(): void
    {
        $this->withoutMiddleware(AuthenticateSession::class);
        $this->actingAs($this->admin)->withSession(['two_factor_passed' => true]);
        $this->get('/admin/membership-types')->assertOk()->assertSee('Duration')->assertSee('open-ended')->assertSee('Membership fee')
            ->assertDontSee('Valid for')->assertDontSee('a calendar year')->assertDontSee('Pays a fee');

        Livewire::test(ManageMembershipTypes::class)->mountAction('create')
            ->assertFormFieldExists('validity')->assertSchemaStateSet(['validity' => 'year', 'revenue_account_id' => $this->fees()])
            ->assertFormFieldExists('validity', fn (Select $field) => $field->getLabel() === 'Duration' && $field->getOptions() === ['year' => 'open-ended', 'event' => 'for the duration of an event'])
            ->fillForm(['pays_fee' => true])->assertFormFieldExists('pays_fee', fn (Checkbox $field) => $field->getLabel() === 'Membership fee')
            ->assertFormFieldExists('revenue_account_id', fn (Select $field) => $field->isRequired())
            ->fillForm(['name' => 'Supporter', 'fee_cents' => '30', 'revenue_account_id' => null])->callMountedAction()->assertHasActionErrors(['revenue_account_id' => 'required']);
        Livewire::test(ManageMembershipTypes::class)->callAction('create', data: ['name' => 'Supporter', 'pays_fee' => true, 'fee_cents' => '30'])->assertHasNoActionErrors();
        $this->assertSame($this->fees(), MembershipType::query()->orderByDesc('id')->firstOrFail()->revenue_account_id, 'preselected');
        // Without a fee the field is not shown; the type still gets Membership fees.
        Livewire::test(ManageMembershipTypes::class)->callAction('create', data: ['name' => 'Honorary', 'pays_fee' => false])->assertHasNoActionErrors();
        $this->assertSame($this->fees(), MembershipType::query()->orderByDesc('id')->firstOrFail()->revenue_account_id);
    }

    public function test_rest_and_mcp_require_the_income_account_and_describe_the_duration(): void
    {
        $token = ApiToken::issue($this->admin, 'rest', ['people:read', 'people:write'])['plain'];
        $other = Account::query()->create(['name' => 'Supporting members', 'type' => 'income']);

        $count = MembershipType::query()->count();
        $created = $this->withToken($token)->postJson('/api/v1/membership-types', ['name' => 'Supporter', 'pays_fee' => true, 'fee' => 30])->assertCreated()
            ->assertJsonPath('data.revenue_account_id', $this->fees())->assertJsonPath('data.validity', 'year')->json('data.id');
        $this->assertIsInt($created);
        foreach ([null, ''] as $empty) {
            $this->withToken($token)->postJson('/api/v1/membership-types', ['name' => 'Empty', 'revenue_account' => $empty])->assertUnprocessable()
                ->assertJsonValidationErrors(['revenue_account' => 'The income account is required']);
            $this->withToken($token)->patchJson('/api/v1/membership-types/'.$created, ['revenue_account' => $empty])->assertUnprocessable()->assertJsonValidationErrors('revenue_account');
        }
        $this->withToken($token)->patchJson('/api/v1/membership-types/'.$created, ['revenue_account' => 'Supporting members'])->assertOk()->assertJsonPath('data.revenue_account_id', $other->id);
        $this->assertSame($count + 1, MembershipType::query()->count(), 'none without an income account');

        // MCP passes the same through: the same answers.
        Settings::set('ai_processing', 'non_confidential');
        $mcp = ApiToken::issue($this->admin, 'assistant', ['people:read', 'people:write'], true)['plain'];
        $call = fn (string $name, array $arguments) => $this->withToken($mcp)->withHeaders(['Accept' => 'application/json, text/event-stream', 'MCP-Protocol-Version' => '2025-06-18'])
            ->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $name, 'arguments' => $arguments]])->assertOk();
        $text = fn (TestResponse $response): string => is_string($t = $response->json('result.content.0.text')) ? $t : '';
        $answer = $call('create_membership_type', ['name' => 'Through MCP', 'pays_fee' => true, 'fee' => 20]);
        $this->assertFalse((bool) $answer->json('result.isError'), $text($answer));
        $id = data_get(json_decode($text($answer), true), 'data.id');
        $this->assertIsInt($id);
        $this->assertSame($this->fees(), MembershipType::query()->findOrFail($id)->revenue_account_id);
        // MCP leaves empty arguments out, so it cannot empty the account; an unknown one is refused by REST.
        $call('update_membership_type', ['type' => (string) $created, 'revenue_account' => '']);
        $this->assertSame($other->id, MembershipType::query()->findOrFail($created)->revenue_account_id);
        $refused = $call('update_membership_type', ['type' => (string) $created, 'revenue_account' => 'Nowhere']);
        $this->assertTrue((bool) $refused->json('result.isError'));
        $this->assertStringContainsString('Unknown income account', $text($refused));

        // The descriptions name the duration, no calendar year as the kind of the type.
        $list = '';
        $cursor = null;
        do { // tools/list comes in pages
            $page = $this->withToken($mcp)->withHeaders(['Accept' => 'application/json, text/event-stream', 'MCP-Protocol-Version' => '2025-06-18'])
                ->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 2, 'method' => 'tools/list', 'params' => $cursor !== null ? ['cursor' => $cursor] : (object) []])->assertOk();
            $list .= (string) $page->getContent();
            $cursor = $page->json('result.nextCursor');
        } while (is_string($cursor));
        $this->assertStringContainsString('year: open-ended, runs until it is ended', $list);
        $this->assertStringNotContainsString('year: a calendar year', $list);
    }

    public function test_the_update_gives_every_type_an_income_account(): void
    {
        $kept = Account::query()->create(['name' => 'Supporting members', 'type' => 'income']);
        $empty = MembershipType::query()->create(['name' => 'Without', 'pays_fee' => true]);
        $gone = MembershipType::query()->create(['name' => 'Deleted account']);
        $own = MembershipType::query()->create(['name' => 'Own account', 'revenue_account_id' => $kept->id]);
        DB::table('membership_types')->where('id', $empty->id)->update(['revenue_account_id' => null]);
        DB::table('membership_types')->where('id', $gone->id)->update(['revenue_account_id' => 999999]);

        $migration = require database_path('migrations/2028_02_20_000200_membership_types_always_have_an_income_account.php');
        $migration->up(); // @phpstan-ignore method.nonObject
        $migration->up(); // @phpstan-ignore method.nonObject
        $this->assertSame([$this->fees(), $this->fees(), $kept->id], [$empty->refresh()->revenue_account_id, $gone->refresh()->revenue_account_id, $own->refresh()->revenue_account_id]);
        $this->assertSame(0, MembershipType::query()->whereNull('revenue_account_id')->count(), 'also the types of the installation');
    }

    /** Review of package 16: MCP leaves empty arguments out – its description says so instead of "empty is refused". */
    public function test_review_p16_mcp_says_that_an_empty_income_account_is_left_out(): void
    {
        Settings::set('ai_processing', 'non_confidential');
        $mcp = ApiToken::issue($this->admin, 'assistant', ['people:read', 'people:write'], true)['plain'];
        $list = '';
        $cursor = null;
        do { // tools/list comes in pages
            $page = $this->withToken($mcp)->withHeaders(['Accept' => 'application/json, text/event-stream', 'MCP-Protocol-Version' => '2025-06-18'])
                ->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 2, 'method' => 'tools/list', 'params' => $cursor !== null ? ['cursor' => $cursor] : (object) []])->assertOk();
            $list .= (string) $page->getContent();
            $cursor = $page->json('result.nextCursor');
        } while (is_string($cursor));
        $this->assertSame(2, substr_count($list, 'it cannot be emptied (an empty value is left out, the account stays)'), 'create and update');
        $this->assertStringNotContainsString('empty is refused', $list);
    }

    /**
     * Review of package 16: a deleted income account (one without bookings) hands its membership types back to Membership fees,
     * so the required account is never missing afterwards; other types keep theirs.
     */
    public function test_review_p16_a_deleted_income_account_hands_its_types_back_to_membership_fees(): void
    {
        $gone = Account::query()->create(['name' => 'Supporting members', 'type' => 'income']);
        $kept = Account::query()->create(['name' => 'Honorary members', 'type' => 'income']);
        $first = MembershipType::query()->create(['name' => 'Supporter', 'pays_fee' => true, 'revenue_account_id' => $gone->id]);
        $other = MembershipType::query()->create(['name' => 'Honorary', 'revenue_account_id' => $kept->id]);

        $token = ApiToken::issue($this->admin, 'rest', ['finance:read', 'finance:write'])['plain'];
        $this->withToken($token)->deleteJson('/api/v1/accounting/accounts/'.$gone->id)->assertOk();
        $this->assertSame([$this->fees(), $kept->id], [$first->refresh()->revenue_account_id, $other->refresh()->revenue_account_id]);
    }

    public function test_no_text_describes_the_kind_of_a_type_as_a_calendar_year_any_more(): void
    {
        foreach (['de', 'en'] as $locale) {
            foreach (['event_memberships', 'person_fields'] as $file) {
                $texts = json_encode(trans($file, [], $locale), JSON_UNESCAPED_UNICODE);
                $old = ['ein Kalenderjahr', 'Jahresart', 'Jahres-Mitgliedschaft', 'a calendar year', 'yearly type', 'Yearly membership', 'yearly membership'];
                foreach ($file === 'event_memberships' ? [...$old, 'Gilt für', 'Valid for'] : $old as $text) { // person fields: "applies to" is another setting
                    $this->assertStringNotContainsString($text, (string) $texts, $file.' '.$locale);
                }
            }
        }
        $this->assertSame(['Dauer', 'unbefristet', 'für die Dauer einer Veranstaltung', 'Mitgliedsbeitrag'], [__('event_memberships.duration', [], 'de'),
            __('event_memberships.durations.year', [], 'de'), __('event_memberships.durations.event', [], 'de'), __('admin.finance.membership_fee', [], 'de')]);
        $this->assertStringNotContainsString('Leer', __('accounting.fields.type_revenue_help', [], 'de'));
    }
}
