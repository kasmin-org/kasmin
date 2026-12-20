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
use Filament\Actions\Testing\TestAction;
use Filament\Forms\Components\Checkbox;
use Filament\Http\Middleware\AuthenticateSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * A membership type needs a name and whether its members pay a fee. Everything else – when the fee invoices are made, the first year, the
 * joining fee, the income account, the consent text – comes with a button and is shown by itself once it is used. Whether a membership
 * lasts or is for one event is no property of the type.
 */
class MembershipTypeFormTest extends TestCase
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

    private static function add(string $function): TestAction
    {
        return TestAction::make('add_'.$function)->schemaComponent();
    }

    private function latest(): MembershipType
    {
        return MembershipType::query()->orderByDesc('id')->firstOrFail();
    }

    public function test_a_new_type_asks_for_the_name_and_the_fee_only(): void
    {
        $this->withoutMiddleware(AuthenticateSession::class);
        $this->actingAs($this->admin)->withSession(['two_factor_passed' => true]);
        $this->get('/admin/membership-types')->assertOk()->assertSee('Membership fee')->assertDontSee('Duration')->assertDontSee('open-ended');

        $form = Livewire::test(ManageMembershipTypes::class)->mountAction('create')
            ->assertFormFieldExists('pays_fee', fn (Checkbox $field) => $field->getLabel() === 'Membership fee')
            ->assertFormFieldDoesNotExist('validity')->assertFormFieldHidden('fee_cents');
        foreach (['fee_run', 'first_year', 'nonpayment', 'joining_fee', 'booking', 'consent'] as $function) {
            $form->assertMountedActionModalDontSeeHtml('data-function="'.$function.'"');
        }
        // Without a fee nothing about fees is offered.
        $form->assertMountedActionModalSeeHtml('data-add-function="joining_fee"')->assertMountedActionModalSeeHtml('data-add-function="booking"')->assertMountedActionModalSeeHtml('data-add-function="consent"')
            ->assertMountedActionModalDontSeeHtml('data-add-function="fee_run"')->assertMountedActionModalDontSeeHtml('data-add-function="first_year"')->assertMountedActionModalDontSeeHtml('data-add-function="nonpayment"');
        $form->fillForm(['name' => 'Supporter', 'pays_fee' => true])->assertFormFieldVisible('fee_cents')
            ->assertMountedActionModalSeeHtml('data-add-function="fee_run"')->assertMountedActionModalSeeHtml('data-add-function="first_year"')->assertMountedActionModalSeeHtml('data-add-function="nonpayment"')
            ->callMountedAction()->assertHasActionErrors(['fee_cents' => 'required']);
        $form->fillForm(['fee_cents' => '30'])->callMountedAction()->assertHasNoActionErrors();

        $type = $this->latest();
        $this->assertSame(['Supporter', true, 3000, 'year', 'manual', 'full', null, 0, 1, null, $this->fees(), null],
            [$type->name, $type->pays_fee, $type->fee_cents, $type->fee_interval, $type->fee_run, $type->first_year, $type->nonpayment_end_days, $type->joining_fee_cents,
                $type->joining_fee_installments, $type->consent_text, $type->revenue_account_id, $type->cost_center_id]);
        // Without a fee: only the name; the type still books on Membership fees.
        Livewire::test(ManageMembershipTypes::class)->callAction('create', data: ['name' => 'Honorary', 'pays_fee' => false])->assertHasNoActionErrors();
        $this->assertSame([false, 0, $this->fees()], [$this->latest()->pays_fee, $this->latest()->fee_cents, $this->latest()->revenue_account_id]);
    }

    public function test_more_functions_are_added_and_stay_open_while_they_are_used(): void
    {
        $this->actingAs($this->admin);
        $other = Account::query()->create(['name' => 'Supporting members', 'type' => 'income']);
        Livewire::test(ManageMembershipTypes::class)->mountAction('create')->fillForm(['name' => 'Supporter', 'pays_fee' => true, 'fee_cents' => '30'])
            ->callAction(self::add('joining_fee'))->assertMountedActionModalSeeHtml('data-function="joining_fee"')->fillForm(['joining_fee_cents' => '99', 'joining_fee_installments' => 3])
            ->callAction(self::add('nonpayment'))->assertSchemaStateSet(['nonpayment_end_days' => 14])
            ->callAction(self::add('fee_run'))->fillForm(['fee_interval' => 'quarter', 'fee_run' => 'start'])
            ->callAction(self::add('booking'))->assertSchemaStateSet(['revenue_account_id' => $this->fees()])->fillForm(['revenue_account_id' => $other->id])
            ->callAction(self::add('consent'))->fillForm(['consent_text' => 'I join for the event.'])
            ->callMountedAction()->assertHasNoActionErrors();
        $type = $this->latest();
        $this->assertSame([9900, 3, 14, 'quarter', 'start', $other->id, 'I join for the event.'],
            [$type->joining_fee_cents, $type->joining_fee_installments, $type->nonpayment_end_days, $type->fee_interval, $type->fee_run, $type->revenue_account_id, $type->consent_text]);

        // Editing shows what is used, and offers the rest.
        $edit = Livewire::test(ManageMembershipTypes::class)->mountTableAction('edit', $type);
        foreach (['fee_run', 'nonpayment', 'joining_fee', 'booking', 'consent'] as $function) {
            $edit->assertMountedActionModalSeeHtml('data-function="'.$function.'"')->assertMountedActionModalDontSeeHtml('data-add-function="'.$function.'"');
        }
        $edit->assertMountedActionModalDontSeeHtml('data-function="first_year"')->assertMountedActionModalDontSeeHtml('data-add-function="first_year"'); // only for a yearly fee

        // Removed: stored as without the function. Without the fee, what belongs to the fee goes as well.
        $edit->callAction(TestAction::make('remove_joining_fee')->schemaComponent())->callAction(TestAction::make('remove_booking')->schemaComponent())
            ->fillForm(['pays_fee' => false])->assertMountedActionModalDontSeeHtml('data-function="fee_run"')->assertMountedActionModalDontSeeHtml('data-function="nonpayment"')
            ->callMountedAction()->assertHasNoActionErrors();
        $type->refresh();
        $this->assertSame([0, 1, null, 'year', 'manual', $this->fees(), 'I join for the event.'],
            [$type->joining_fee_cents, $type->joining_fee_installments, $type->nonpayment_end_days, $type->fee_interval, $type->fee_run, $type->revenue_account_id, $type->consent_text]);
    }

    /** Without the accounting nobody chooses an account: nothing about booking is shown, and the account of the type stays. */
    public function test_the_income_account_is_only_asked_for_with_the_accounting(): void
    {
        $this->actingAs($this->admin);
        $other = Account::query()->create(['name' => 'Supporting members', 'type' => 'income']);
        $type = MembershipType::query()->create(['name' => 'Supporter', 'pays_fee' => true, 'fee_cents' => 3000, 'revenue_account_id' => $other->id]);
        Settings::set('use_accounting', '0');
        Livewire::test(ManageMembershipTypes::class)->mountTableAction('edit', $type)->assertMountedActionModalDontSeeHtml('data-add-function="booking"')
            ->fillForm(['name' => 'Supporters'])->callMountedAction()->assertHasNoActionErrors();
        $this->assertSame(['Supporters', $other->id], [$type->refresh()->name, $type->revenue_account_id]);
    }

    public function test_rest_and_mcp_require_the_income_account_and_know_no_duration(): void
    {
        $token = ApiToken::issue($this->admin, 'rest', ['people:read', 'people:write'])['plain'];
        $other = Account::query()->create(['name' => 'Supporting members', 'type' => 'income']);

        $count = MembershipType::query()->count();
        $created = $this->withToken($token)->postJson('/api/v1/membership-types', ['name' => 'Supporter', 'pays_fee' => true, 'fee' => 30])->assertCreated()
            ->assertJsonPath('data.revenue_account_id', $this->fees())->assertJsonMissingPath('data.validity')->json('data.id');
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

        // A type has no duration any more: no tool asks for one.
        $list = '';
        $cursor = null;
        do { // tools/list comes in pages
            $page = $this->withToken($mcp)->withHeaders(['Accept' => 'application/json, text/event-stream', 'MCP-Protocol-Version' => '2025-06-18'])
                ->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 2, 'method' => 'tools/list', 'params' => $cursor !== null ? ['cursor' => $cursor] : (object) []])->assertOk();
            $list .= (string) $page->getContent();
            $cursor = $page->json('result.nextCursor');
        } while (is_string($cursor));
        $this->assertStringNotContainsString('validity', $list);
        $this->assertStringNotContainsString('open-ended, runs until it is ended', $list);
    }

    /** MCP leaves empty arguments out – its description says so instead of "empty is refused". */
    public function test_mcp_says_that_an_empty_income_account_is_left_out(): void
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
     * A deleted income account (one without bookings) hands its membership types back to Membership fees, so the required account is
     * never missing afterwards; other types keep theirs.
     */
    public function test_a_deleted_income_account_hands_its_types_back_to_membership_fees(): void
    {
        $gone = Account::query()->create(['name' => 'Supporting members', 'type' => 'income']);
        $kept = Account::query()->create(['name' => 'Honorary members', 'type' => 'income']);
        $first = MembershipType::query()->create(['name' => 'Supporter', 'pays_fee' => true, 'revenue_account_id' => $gone->id]);
        $other = MembershipType::query()->create(['name' => 'Honorary', 'revenue_account_id' => $kept->id]);

        $token = ApiToken::issue($this->admin, 'rest', ['finance:read', 'finance:write'])['plain'];
        $this->withToken($token)->deleteJson('/api/v1/accounting/accounts/'.$gone->id)->assertOk();
        $this->assertSame([$this->fees(), $kept->id], [$first->refresh()->revenue_account_id, $other->refresh()->revenue_account_id]);
    }

    public function test_no_text_describes_a_type_by_a_duration(): void
    {
        foreach (['de', 'en'] as $locale) {
            foreach (['event_memberships', 'person_fields'] as $file) {
                $texts = (string) json_encode(trans($file, [], $locale), JSON_UNESCAPED_UNICODE);
                foreach (['ein Kalenderjahr', 'Jahresart', 'Jahres-Mitgliedschaft', 'a calendar year', 'yearly type', 'Yearly membership', 'yearly membership', 'unbefristete Art', 'open-ended type'] as $text) {
                    $this->assertStringNotContainsString($text, $texts, $file.' '.$locale);
                }
            }
        }
        $this->assertSame('Mitgliedsbeitrag', __('admin.finance.membership_fee', [], 'de'));
        $this->assertStringNotContainsString('Leer', __('accounting.fields.type_revenue_help', [], 'de'));
    }
}
