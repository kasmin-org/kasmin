<?php

namespace Tests\Feature\Events;

use App\Models\Event;
use App\Models\Participation;
use App\Models\Person;
use App\Models\Role;
use App\Support\Install\Defaults;
use Filament\Http\Middleware\AuthenticateSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * N11 (S3): the form decides for every field again and again what is shown and locked. What it has to ask the database for that is asked
 * once per request, however many roles and instalments the event has.
 */
class EventFormQueriesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        $this->withoutMiddleware(AuthenticateSession::class);
        $person = Person::factory()->create();
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $this->actingAs(self::loginAddress($person->id, 'admin@example.org'))->withSession(['two_factor_passed' => true]);
    }

    /**
     * Opens the form of an event whose roles all have a registration, with the bus and two instalments. Without a member discount the form
     * offers it, and has to know whether there are members at all.
     *
     * @return array<string, int> every query with its values => how often it was asked
     */
    private function queries(int $roles, int $discount): array
    {
        $event = Event::query()->create(['title' => 'Camp with '.$roles, 'starts_at' => '2027-07-01 09:00', 'ends_at' => '2027-07-08 16:00', 'status' => 'open', 'bus_seats' => 50, 'cancellation_fee_cents' => 1500]);
        foreach (range(1, $roles) as $n) {
            $event->roles()->create(['name' => 'Role '.$n, 'role_key' => 'role_'.$n, 'capacity' => 20, 'price_cents' => 10000, 'member_discount_cents' => $discount, 'sort' => $n]);
            Participation::query()->create(['event_id' => $event->id, 'person_id' => Person::factory()->create()->id, 'role_key' => 'role_'.$n, 'status' => 'registered', 'registered_at' => now()]);
        }
        $event->installments()->create(['key' => 'deposit', 'label' => 'Deposit', 'kind' => 'fixed', 'amount_cents' => 2000, 'due_days' => 14, 'sort' => 1]);
        $event->installments()->create(['key' => 'balance', 'label' => 'Balance', 'kind' => 'rest', 'due_date' => '2027-06-01', 'sort' => 2]);
        $this->get('/admin/events/'.$event->id.'/edit')->assertOk(); // what is worked out once and kept (settings, rights) is there afterwards
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get('/admin/events/'.$event->id.'/edit')->assertOk()->assertSee('Role '.$roles);
        DB::disableQueryLog();

        return array_count_values(array_map(fn (array $q): string => $q['query'].' '.json_encode($q['bindings']), DB::getQueryLog()));
    }

    /** @return array<string, array{0: int}> */
    public static function discounts(): array
    {
        return ['the member discount is offered' => [0], 'the member discount is entered' => [500]];
    }

    #[DataProvider('discounts')]
    public function test_more_roles_need_hardly_more_queries_and_none_is_asked_again_and_again(int $discount): void
    {
        $one = $this->queries(1, $discount);
        $three = $this->queries(3, $discount);
        $this->assertSame([], array_filter($three, fn (int $times): bool => $times > 4), 'no query is asked again and again');
        $this->assertLessThanOrEqual(array_sum($one) + 4, array_sum($three), 'two roles more: hardly more queries');
        $this->assertLessThanOrEqual(60, array_sum($three), 'a fixed limit for the whole page');
    }
}
