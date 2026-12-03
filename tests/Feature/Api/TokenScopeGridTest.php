<?php

namespace Tests\Feature\Api;

use App\Filament\Resources\ApiTokens\Pages\ListApiTokens;
use App\Models\ApiToken;
use App\Models\Person;
use App\Models\Role;
use App\Support\Api\TokenScopes;
use App\Support\Install\Defaults;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Feedback round 02e, item 7: the dialog "Create token" shows the scopes as a grid of areas × read / write / admin with
 * presets and a summary; the token still stores single scopes.
 */
class TokenScopeGridTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        $person = Person::factory()->create(['locale' => 'en']);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $this->actingAs(self::loginAddress($person->id, 'admin@example.org'))->withSession(['two_factor_passed' => true]);
    }

    public function test_every_scope_has_exactly_one_cell_of_the_grid(): void
    {
        $cells = [];
        foreach (TokenScopes::AREAS as $area => $columns) {
            $this->assertSame(TokenScopes::COLUMNS, array_keys($columns), $area);
            foreach ($columns as $scopes) {
                $cells = [...$cells, ...$scopes];
            }
            $this->assertNotSame([], $columns['read'], $area.' has something to read');
        }
        $this->assertEqualsCanonicalizing(ApiToken::SCOPES, $cells, 'every scope of ApiToken::SCOPES is in the grid');
        $this->assertSame(count($cells), count(array_unique($cells)), 'and only once');
        foreach (ApiToken::SCOPES as $scope) {
            $this->assertNotSame('api.grid.verbs.'.$scope, __('api.grid.verbs.'.$scope, [], 'de'), $scope);
            $this->assertNotSame('api.grid.verbs.'.$scope, __('api.grid.verbs.'.$scope, [], 'en'), $scope);
        }
        // Health data and SEPA files are protected: in no preset.
        foreach (TokenScopes::PRESETS as $key => $scopes) {
            $this->assertSame([], array_intersect($scopes, TokenScopes::PROTECTED), $key);
            $this->assertSame($scopes, TokenScopes::complete($scopes), $key.' needs nothing more');
        }
    }

    public function test_writing_and_admin_need_reading(): void
    {
        $this->assertSame(['people:read', 'people:write'], TokenScopes::complete(['people:write']));
        $this->assertSame(['finance:read', 'finance:sepa'], TokenScopes::complete(['finance:sepa', 'unknown']));
        $this->assertSame(['audit:read', 'settings:write'], TokenScopes::complete(['settings:write']));
        $this->assertSame(['automations:read', 'automations:run'], TokenScopes::complete(['automations:run']));
    }

    public function test_the_summary_says_what_the_token_may_and_may_not_do(): void
    {
        $text = TokenScopes::summary(['people:read', 'people:write', 'finance:read', 'finance:write']);
        $this->assertStringContainsString('This token may:', $text);
        $this->assertStringContainsString('People: read, create and change', $text);
        $this->assertStringContainsString('It may not see any health data.', $text);
        $this->assertStringContainsString('It may not make SEPA files.', $text);
        $this->assertStringContainsString('It may not be used by AI assistants', $text);
        $german = TokenScopes::summary(['health:read'], true, 'de');
        $this->assertStringContainsString('Dieser Token darf:', $german);
        $this->assertStringContainsString('Sicherheitsblatt / Gesundheitsdaten: Gesundheits- und Sicherheitsdaten sehen', $german);
        $this->assertStringNotContainsString('keine Gesundheitsdaten', $german);
        $this->assertStringContainsString('Er darf von KI-Assistenten (MCP) verwendet werden.', $german);
        $this->assertSame(__('api.grid.summary.nothing'), TokenScopes::summary([]));
    }

    public function test_the_dialog_shows_the_grid_and_stores_single_scopes(): void
    {
        $page = Livewire::test(ListApiTokens::class)->mountAction('create')->assertFormFieldExists('scopes')
            ->assertMountedActionModalSeeHtml('data-token-scopes')->assertMountedActionModalSee([__('api.grid.global'), __('api.grid.preset.website'), __('api.grid.summary.nothing')])
            ->assertMountedActionModalSeeHtml('data-token-preset="assistant"');
        $page->setActionData(['scopes' => ['people:write', 'health:read']])->assertMountedActionModalSee('People: create and change');
        $page->setActionData(['name' => 'Sync', 'scopes' => ['people:write', 'health:read'], 'mcp' => false])->callMountedAction()->assertHasNoActionErrors();

        $token = ApiToken::query()->sole();
        $this->assertSame(['people:read', 'people:write', 'health:read'], $token->scopes, 'reading added, single scopes stored');
        $this->assertTrue($token->safety_data, 'health data ticked in the grid');
    }

    public function test_a_token_without_a_scope_or_with_an_unknown_one_is_refused(): void
    {
        Livewire::test(ListApiTokens::class)->callAction('create', ['name' => 'Empty', 'scopes' => []])->assertHasActionErrors(['scopes']);
        Livewire::test(ListApiTokens::class)->callAction('create', ['name' => 'Odd', 'scopes' => ['people:read', 'root']])->assertHasActionErrors(['scopes']);
        Livewire::test(ListApiTokens::class)->callAction('create', ['name' => 'Reader', 'scopes' => TokenScopes::PRESETS['read_only']])->assertHasNoActionErrors();
        $token = ApiToken::query()->sole();
        $this->assertFalse($token->safety_data);
        $this->assertFalse($token->mcp);
    }
}
