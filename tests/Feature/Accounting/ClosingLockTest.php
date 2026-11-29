<?php

namespace Tests\Feature\Accounting;

use App\Models\Account;
use App\Models\AllocationRule;
use App\Models\CostCenter;
use App\Models\Fund;
use App\Models\JournalEntry;
use App\Support\Accounting\Balances;
use App\Support\Accounting\Closing;
use App\Support\Accounting\Journal;
use App\Support\Accounting\Periods;
use App\Support\Install\Defaults;
use App\Support\Settings;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/**
 * The closing works out what it books under the lock of the period: a booking that arrives between the preview and the
 * lock (another person, the nightly run) is allocated and carried into the funds like every other one.
 */
class ClosingLockTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_booking_made_while_the_closing_starts_is_in_the_allocation(): void
    {
        $this->travelTo('2028-01-10 10:00');
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        Settings::set('use_cost_centers', '1');
        $year = app(Periods::class)->create('2027', '2027-01-01', '2027-12-31');
        $admin = CostCenter::query()->create(['name' => 'Administration', 'carries' => false]);
        $camp = CostCenter::query()->create(['name' => 'Summer camp', 'carries' => true]);
        $year->costCenters()->syncWithoutDetaching([$admin->id, $camp->id]);
        AllocationRule::query()->create(['period_id' => $year->id, 'source_cost_center_id' => $admin->id, 'target_cost_center_id' => $camp->id, 'kind' => 'rest', 'value' => 0]);
        $postage = Account::query()->where('name', 'Postage')->value('id');
        app(Journal::class)->post(['date' => '2027-05-01', 'text' => 'Stamps'], [['account' => $postage, 'debit' => 6000, 'cost_center' => $admin->id], ['account' => 'cash', 'credit' => 6000]]);

        // Somebody books more postage of the administration just when the transaction of the closing begins.
        $late = false;
        Event::listen(TransactionBeginning::class, function () use (&$late, $postage, $admin) {
            if (! $late) {
                $late = true;
                app(Journal::class)->post(['date' => '2027-12-30', 'text' => 'More stamps'], [['account' => $postage, 'debit' => 4000, 'cost_center' => $admin->id], ['account' => 'cash', 'credit' => 4000]]);
            }
        });
        /** @var array{allocations: array<int, array{cost: int}>, rows: list<array{cost_center: CostCenter, before: int, allocation: int, after: int}>} $preview */
        $preview = app(Closing::class)->close($year);

        $this->assertTrue($late);
        $this->assertSame(10000, $preview['allocations'][$admin->id]['cost'] ?? null, 'both receipts are allocated');
        $allocation = JournalEntry::query()->where('kind', 'allocation')->sole();
        $this->assertSame(10000, $allocation->totalCents());
        // Everything of the administration is allocated: nothing is left on it, the camp carries 100.00.
        $rows = collect($preview['rows'])->mapWithKeys(fn (array $r) => [$r['cost_center']->name => [$r['before'], $r['allocation'], $r['after']]])->all();
        $this->assertSame([-10000, 10000, 0], $rows['Administration']);
        $this->assertSame([0, -10000, -10000], $rows['Summer camp']);
        $this->assertSame(-10000, app(Balances::class)->fund(Fund::default(), '2027-12-31'), 'the fund of the camp carries both');
    }
}
