<?php

namespace Tests\Feature\System;

use App\Models\Person;
use App\Models\Role;
use App\Support\Demo\DemoData;
use App\Support\Install\Defaults;
use Filament\Http\Middleware\AuthenticateSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The pages opened most ask the database every question once: the settings, whether the person is an administrator and
 * what it may do, who gets the system notifications, the counters of the menu. A page that asks the same again and again
 * is slow at a hoster whose database is on another server.
 */
class PageQueriesTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, array{0: string, 1: int}> the page and how often it may ask exactly the same */
    public static function pages(): array
    {
        return ['dashboard' => ['/admin', 2], 'people' => ['/admin/people', 5], 'invoices' => ['/admin/invoices', 2], 'global settings' => ['/admin/settings/global', 2]];
    }

    #[DataProvider('pages')]
    public function test_a_page_asks_every_question_once(string $uri, int $same): void
    {
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        app(DemoData::class)->generate('en', 6, 2);
        $this->withoutMiddleware(AuthenticateSession::class);
        auth()->forgetUser(); // the role is given by the system here
        $admin = Person::factory()->create();
        $admin->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        self::loginAddress($admin->id, 'admin@example.org');
        $open = fn () => $this->actingAs($admin->fresh() ?? $admin)->withSession(['two_factor_passed' => true])->get($uri)->assertOk();
        $open(); // the first call of a new installation raises its system notifications

        DB::flushQueryLog();
        DB::enableQueryLog();
        $open();
        DB::disableQueryLog();
        // Without the quotes of the database (" or `), so the patterns fit SQLite, MariaDB and MySQL, with or without a prefix of the tables.
        $queries = array_map(fn (array $query): string => strtolower(str_replace(['"', '`'], '', $query['query'])).' '.json_encode($query['bindings']), DB::getQueryLog());
        $this->assertNotEmpty($queries);
        $asking = fn (string $pattern): array => array_values(array_filter($queries, fn (string $query): bool => preg_match($pattern, $query) === 1));

        $this->assertLessThanOrEqual(1, count($asking('/^select .* from \S*system_meta\b/')), 'settings: '.implode("\n", $asking('/^select .* from \S*system_meta\b/')));
        $this->assertLessThanOrEqual(3, count($asking('/\brole_assignments\b/')), 'roles of the person: '.implode("\n", $asking('/\brole_assignments\b/')));
        $this->assertLessThanOrEqual(1, count($asking('/^select \* from \S*people where .*login_locked_at is null/')), 'who gets the system notifications');
        $this->assertLessThanOrEqual(1, count($asking('/^select count\(\*\) as aggregate from \S*refunds\b/')), 'a counter of the menu');
        $counted = array_count_values($queries);
        arsort($counted);
        $this->assertLessThanOrEqual($same, (int) reset($counted), 'asked '.reset($counted).' times: '.key($counted));
    }
}
