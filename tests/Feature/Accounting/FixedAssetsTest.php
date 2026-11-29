<?php

namespace Tests\Feature\Accounting;

use App\Models\Account;
use App\Models\AllocationRule;
use App\Models\CostCenter;
use App\Models\FixedAsset;
use App\Models\Fund;
use App\Models\JournalEntry;
use App\Models\Period;
use App\Models\Person;
use App\Models\Role;
use App\Models\User;
use App\Support\Accounting\AccountingException;
use App\Support\Accounting\Balances;
use App\Support\Accounting\Closing;
use App\Support\Accounting\FixedAssets;
use App\Support\Accounting\Journal;
use App\Support\Accounting\Periods;
use App\Support\Accounting\Reports;
use App\Support\Accounting\SupplierInvoices;
use App\Support\Accounting\Suppliers;
use App\Support\Install\Defaults;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Fixed assets (0.33): straight-line depreciation by months, booked at the closing (and shown in its preview, part of
 * the allocation), disposal and sale, assets bought with a supplier invoice or before the start of the accounting.
 * The examples are those of the documentation.
 */
class FixedAssetsTest extends TestCase
{
    use RefreshDatabase;

    private FixedAssets $assets;

    private CostCenter $camp;

    private User $treasurer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2032-12-31 10:00');
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        Settings::set('use_cost_centers', '1');
        $this->assets = app(FixedAssets::class);
        $this->camp = CostCenter::query()->create(['name' => 'Summer camp', 'carries' => true]);
        $person = Person::factory()->create(['first_name' => 'Toni', 'last_name' => 'Teller', 'locale' => 'en']);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'treasurer')->value('id')]);
        $this->treasurer = User::query()->create(['name' => 'Toni', 'email' => 'toni@example.org', 'password' => 'x', 'person_id' => $person->id]);
    }

    /** Calendar years from $from to $to. */
    private function years(int $from, int $to): void
    {
        for ($year = $from; $year <= $to; $year++) {
            app(Periods::class)->create((string) $year, $year.'-01-01', $year.'-12-31');
        }
    }

    private function period(int $year): Period
    {
        return Period::query()->where('name', (string) $year)->firstOrFail();
    }

    /** @param  array<string, mixed>  $data */
    private function asset(string $name, string $date, int $cents, int $years, array $data = []): FixedAsset
    {
        return $this->assets->register($data + ['name' => $name, 'acquired_on' => $date, 'cost_cents' => $cents, 'useful_life_years' => $years, 'cost_center_id' => $this->camp->id], $this->treasurer);
    }

    /** @return array<string, int> asset name => depreciation of the period by the plan */
    private function plan(int $year): array
    {
        return FixedAsset::query()->get()->mapWithKeys(fn (FixedAsset $a) => [$a->name => $this->assets->ofPeriod($a, $this->period($year))])->all();
    }

    private function balance(string $key, string $day, ?int $center = null): int
    {
        return app(Balances::class)->account(Account::system($key), $day, $center);
    }

    private function refused(callable $change, string $contains): void
    {
        try {
            $change();
            $this->fail('expected a refusal: '.$contains);
        } catch (AccountingException $e) {
            $this->assertStringContainsString($contains, $e->getMessage());
        }
    }

    public function test_the_tent_is_depreciated_by_months_over_five_years(): void
    {
        $this->years(2027, 2032);
        $tent = $this->asset('Tent', '2027-03-15', 120000, 5);
        $this->assertSame(['Tent' => 20000], $this->plan(2027), 'March to December: 10 months of 20.00');
        foreach ([2028, 2029, 2030, 2031] as $year) {
            $this->assertSame(['Tent' => 24000], $this->plan($year));
        }
        $this->assertSame(['Tent' => 4000], $this->plan(2032), 'January and February');
        $this->assertSame(100000, $this->assets->bookValue($tent, Carbon::parse('2027-12-31')));
        $this->assertSame(0, $this->assets->bookValue($tent, Carbon::parse('2032-12-31')));

        // Every closing books its part; at the end the asset account is back at 0.
        foreach (range(2027, 2032) as $year) {
            app(Closing::class)->close($this->period($year));
        }
        $this->assertSame([20000, 24000, 24000, 24000, 24000, 4000], JournalEntry::query()->where('kind', 'depreciation')->orderBy('date')->get()->map(fn (JournalEntry $e) => $e->totalCents())->all());
        $this->assertSame(-120000, $this->balance('fixed_assets', '2032-12-31'), 'the acquisition was booked otherwise; Kasmin took 1,200.00 off by depreciation');
        $entry = JournalEntry::query()->where('kind', 'depreciation')->orderBy('date')->firstOrFail();
        $this->assertSame(['2027-12-31', 'Depreciation 2027: Tent'], [$entry->date->toDateString(), $entry->text]);
        $this->assertSame($this->camp->id, $entry->lines()->where('account_id', Account::system('depreciation')->id)->value('cost_center_id'));
    }

    public function test_with_periods_from_the_middle_of_a_month_a_month_belongs_to_the_period_of_its_first_day(): void
    {
        $first = app(Periods::class)->create('2026/27', '2026-10-19', '2027-10-18');
        $second = app(Periods::class)->create('2027/28', '2027-10-19', '2028-10-18');
        $tent = $this->asset('Tent', '2026-10-25', 120000, 5);
        $this->assertSame(26000, $this->assets->ofPeriod($tent, $first), 'October 2026 to October 2027: 13 months');
        $this->assertSame(24000, $this->assets->ofPeriod($tent, $second));
    }

    public function test_cents_are_rounded_so_that_the_years_add_up_to_the_cost(): void
    {
        $this->years(2027, 2029);
        $this->asset('Projector', '2027-01-01', 100000, 3);
        $this->assertSame([33333, 33334, 33333], [$this->plan(2027)['Projector'], $this->plan(2028)['Projector'], $this->plan(2029)['Projector']]);
    }

    public function test_the_closing_preview_shows_the_depreciation_and_allocates_it_and_reopening_removes_it(): void
    {
        $this->years(2027, 2027);
        $year = $this->period(2027);
        $admin = CostCenter::query()->create(['name' => 'Administration', 'carries' => false]);
        $year->costCenters()->syncWithoutDetaching([$admin->id, $this->camp->id]);
        AllocationRule::query()->create(['period_id' => $year->id, 'source_cost_center_id' => $admin->id, 'target_cost_center_id' => $this->camp->id, 'kind' => 'rest', 'value' => 0]);
        $this->asset('Tent', '2027-03-15', 120000, 5, ['acquisition' => 'booking', 'paid_from_account_id' => Account::system('bank')->id]);
        $this->asset('Projector', '2027-01-01', 100000, 3, ['cost_center_id' => $admin->id, 'acquisition' => 'booking', 'paid_from_account_id' => Account::system('bank')->id]);
        app(Journal::class)->post(['date' => '2027-05-01', 'text' => 'Stamps'], [
            ['account' => Account::query()->where('name', 'Postage')->value('id'), 'debit' => 6667, 'cost_center' => $admin->id], ['account' => 'cash', 'credit' => 6667],
        ]);

        $preview = app(Closing::class)->preview($year);
        $this->assertSame(['Projector' => 33333, 'Tent' => 20000], collect($preview['depreciation'])->mapWithKeys(fn (array $d) => [$d['asset']->name => $d['cents']])->all());
        $rows = collect($preview['rows'])->mapWithKeys(fn (array $r) => [$r['cost_center']->name => [$r['before'], $r['allocation'], $r['after']]])->all();
        $this->assertSame([-40000, 40000, 0], $rows['Administration'], 'postage 66.67 and depreciation 333.33');
        $this->assertSame([-20000, -40000, -60000], $rows['Summer camp']);
        $this->assertSame(-60000, $preview['funds'][0]['result']);
        $this->assertSame([], $preview['errors']);

        app(Closing::class)->close($year);
        $this->assertSame(2, JournalEntry::query()->where('kind', 'depreciation')->where('period_closing_id', $year->id)->count());
        $this->assertSame(220000 - 53333, $this->balance('fixed_assets', '2027-12-31'));
        $this->assertSame(-60000, app(Balances::class)->fund(Fund::default(), '2027-12-31'));
        $report = app(Reports::class)->assets($year->refresh());
        $this->assertSame(['Tent', 'Equipment (fixed assets)', '15/03/2027', '1.200,00 €', '5', '0,00 €', '1.200,00 €', '200,00 €', '0,00 €', '1.000,00 €'], $report->rows[1]);
        $this->assertSame(['Projector', '333,33 €', '666,67 €'], [$report->rows[0][0], $report->rows[0][7], $report->rows[0][9]]);
        $this->assertSame(['Total Fixed assets', '1.666,67 €'], [$report->rows[2][0], $report->rows[2][9]]);
        $this->assertSame('1.666,67 €', $report->rows[3][9], 'the balance of the account');
        $this->assertCount(4, $report->rows, 'no difference to the register');

        app(Periods::class)->reopen($year, 'A receipt was missing');
        $this->assertSame(0, JournalEntry::query()->where('kind', 'depreciation')->count(), 'removed with the other bookings of the closing');
        app(Closing::class)->close($year->refresh());
        $this->assertSame(2, JournalEntry::query()->where('kind', 'depreciation')->count(), 'booked again, once');
    }

    /** An asset registered after the closing of the year it was bought in: the next closing (or a disposal) catches up. */
    public function test_the_depreciation_of_closed_periods_is_caught_up(): void
    {
        $this->years(2027, 2029);
        app(Closing::class)->close($this->period(2027));
        $tent = $this->asset('Tent', '2027-03-15', 120000, 5); // already booked by a typed booking in 2027, registered now

        $preview = app(Closing::class)->preview($this->period(2028));
        $this->assertSame(['Tent' => 44000], collect($preview['depreciation'])->mapWithKeys(fn (array $d) => [$d['asset']->name => $d['cents']])->all(),
            '200.00 of 2027 (closed without it) and 240.00 of 2028');
        app(Closing::class)->close($this->period(2028));
        $this->assertSame(-44000, $this->balance('fixed_assets', '2028-12-31'));
        $this->assertSame(24000, app(FixedAssets::class)->forPeriod($this->period(2029))[0]['cents']);

        // A disposal catches up as well: a projector of 2027 registered in 2029 and sold in 2029.
        $projector = $this->asset('Projector', '2027-01-01', 120000, 5);
        $this->assets->dispose($projector, '2029-07-10', 0, null, null, $this->treasurer);
        $until = JournalEntry::query()->where('kind', 'depreciation')->where('source_id', $projector->id)->sole();
        $this->assertSame(12 * 2000 + 12 * 2000 + 6 * 2000, $until->totalCents(), '2027, 2028 and January to June 2029');
        $this->assertSame(120000 - 30 * 2000, $this->balance('asset_disposals', '2029-12-31', $this->camp->id));
        $this->assertSame(-44000 - 120000, $this->balance('fixed_assets', '2029-12-31'), 'the projector is off the books completely');
        $this->assertSame(24000, app(FixedAssets::class)->forPeriod($this->period(2029))[0]['cents'], 'the tent only');
        $this->assertSame($tent->id, app(FixedAssets::class)->forPeriod($this->period(2029))[0]['asset']->id);
    }

    /** A book value at the start is the value on the first day: the start moves only once such values are emptied. */
    public function test_the_start_does_not_move_under_an_opening_value(): void
    {
        $this->years(2027, 2027);
        $trailer = $this->asset('Trailer', '2024-07-01', 300000, 10, ['opening_value_cents' => 200000]);
        $this->refused(fn () => app(Periods::class)->create('2026', '2026-01-01', '2026-12-31'), 'book value at the start (Trailer)');
        $this->refused(fn () => app(Periods::class)->move($this->period(2027), '2026-07-01', '2027-12-31'), 'book value at the start (Trailer)');
        $this->refused(fn () => app(Periods::class)->move($this->period(2027), '2027-02-01', '2027-12-31'), 'book value at the start (Trailer)');
        $this->assertSame(['2027-01-01', 1], [$this->period(2027)->starts_on->toDateString(), Period::query()->count()]);
        $this->assets->update($trailer, ['opening_value_cents' => null]);
        app(Periods::class)->create('2026', '2026-01-01', '2026-12-31');
        $this->assertSame(300000 - 18 * 2500, $this->assets->startValue($trailer->refresh()), 'by the plan at the new start: 18 months of 25.00 before');
        app(Periods::class)->move($this->period(2027), '2027-02-01', '2027-12-31'); // the end of the first period is no start
        $this->assertSame(['2026-01-01', '2027-01-31'], [$this->period(2026)->starts_on->toDateString(), $this->period(2026)->ends_on->toDateString()]);
    }

    public function test_a_sale_books_the_depreciation_until_then_the_book_value_and_the_proceeds(): void
    {
        $this->years(2027, 2029);
        $tent = $this->asset('Tent', '2027-03-15', 120000, 5);
        app(Closing::class)->close($this->period(2027));
        app(Closing::class)->close($this->period(2028));
        $this->refused(fn () => $this->assets->dispose($tent, '2029-07-10', 50000), 'bank or cash account');
        $this->assets->dispose($tent, '2029-07-10', 50000, Account::system('cash'), 'Sold to another club', $this->treasurer);

        $until = JournalEntry::query()->where('kind', 'depreciation')->whereDate('date', '2029-07-10')->sole();
        $this->assertSame([12000, 'Depreciation until the disposal on 10/07/2029: Tent'], [$until->totalCents(), $until->text]);
        $sale = JournalEntry::query()->where('kind', 'asset_disposal')->sole();
        $this->assertSame('Sale of the fixed asset Tent', $sale->text);
        $this->assertSame(64000, $this->balance('asset_disposals', '2029-12-31', $this->camp->id), 'book value: 1,200.00 less 28 months of 20.00');
        $this->assertSame(-50000, $this->balance('asset_sales', '2029-12-31', $this->camp->id));
        $this->assertSame(50000, $this->balance('cash', '2029-12-31'));
        $this->assertSame(-120000, $this->balance('fixed_assets', '2029-12-31'), 'everything taken off: 200 + 240 + 120 + 640');
        $this->assertSame([], app(FixedAssets::class)->forPeriod($this->period(2029)), 'the closing books nothing more');
        $this->assertSame(0, $this->assets->bookValue($tent->refresh(), Carbon::parse('2029-07-10')));
        $this->refused(fn () => $this->assets->dispose($tent, '2029-07-11'), 'already been disposed');

        $report = app(Reports::class)->assets($this->period(2029));
        $this->assertSame(['760,00 €', '0,00 €', '120,00 €', '640,00 €', '0,00 €'], array_slice($report->rows[0], 5));

        // Undone while 2029 is open: depreciated again at the closing.
        $this->assets->undoDisposal($tent, $this->treasurer);
        $this->assertNull($tent->refresh()->disposed_on);
        $this->assertSame(0, $this->balance('asset_disposals', '2029-12-31'));
        $this->assertSame(['Tent' => 24000], collect(app(FixedAssets::class)->forPeriod($this->period(2029)))->mapWithKeys(fn (array $d) => [$d['asset']->name => $d['cents']])->all());
        app(Closing::class)->close($this->period(2029));
        $this->refused(fn () => $this->assets->dispose($tent, '2029-12-01'), 'closed');
    }

    public function test_a_disposal_in_the_month_of_the_acquisition_writes_off_the_whole_cost(): void
    {
        $this->years(2027, 2027);
        $tent = $this->asset('Tent', '2027-03-15', 120000, 5);
        $this->assets->dispose($tent, '2027-03-31', 0, null, 'Stolen');
        $this->assertSame(0, JournalEntry::query()->where('kind', 'depreciation')->count());
        $this->assertSame(120000, $this->balance('asset_disposals', '2027-12-31'));
        $this->assertSame('Disposal of the fixed asset Tent', JournalEntry::query()->where('kind', 'asset_disposal')->value('text'));
    }

    public function test_an_asset_bought_before_the_start_by_its_plan_or_with_an_opening_value(): void
    {
        $this->years(2027, 2027);
        $trailer = $this->asset('Trailer', '2024-07-01', 300000, 10);
        $this->assertSame(225000, $this->assets->startValue($trailer), '30 months of 25.00 fell due before the start');
        $this->assertSame(['Trailer' => 30000], $this->plan(2027));

        $boat = $this->asset('Boat', '2024-07-01', 300000, 10, ['opening_value_cents' => 200000]);
        $this->assertSame(200000, $this->assets->startValue($boat));
        $this->assertSame(26667, $this->plan(2027)['Boat'], '2,000.00 over the 90 months left: 12 of them');
        $this->refused(fn () => $this->asset('Late', '2027-02-01', 1000, 1, ['opening_value_cents' => 500]), 'only for an asset bought before');
        $this->refused(fn () => $this->asset('Old', '2024-07-01', 1000, 1, ['acquisition' => 'booking', 'paid_from_account_id' => Account::system('bank')->id]), 'opening booking');
        $this->refused(fn () => $this->assets->dispose($trailer, '2026-12-01'), 'before the start of the accounting');
    }

    public function test_the_acquisition_from_a_supplier_invoice_and_a_cash_discount_lower_the_cost(): void
    {
        $this->years(2027, 2027);
        $rental = app(Suppliers::class)->create(['name' => 'Tent Rental Ltd']);
        $invoice = app(SupplierInvoices::class)->enter($rental, [
            'number' => 'T-15', 'issued_on' => '2027-03-15', 'amount_cents' => 122450, 'account_id' => Account::system('fixed_assets')->id,
            'cost_center_id' => $this->camp->id, 'text' => 'Tent', 'asset' => ['useful_life_years' => 5],
        ], $this->treasurer);
        $tent = FixedAsset::query()->sole();
        $this->assertSame(['Tent', 122450, 'invoice', $invoice->id, $this->camp->id], [$tent->name, $tent->cost_cents, $tent->acquisition, $tent->supplier_invoice_id, $tent->cost_center_id]);
        $this->assertSame(122450, $this->balance('fixed_assets', '2027-12-31'));
        $this->assertSame(-122450, $this->balance('supplier_payables', '2027-12-31'));

        // Paid less 2 % cash discount: the discount lowers the cost of the asset.
        app(SupplierInvoices::class)->pay([$invoice], Account::system('bank'), '2027-03-20', false, false, null, 120000);
        app(SupplierInvoices::class)->cancel($invoice, '2027-03-20', '2 % cash discount');
        $this->assertSame(120000, $tent->refresh()->cost_cents);
        $this->assertSame(120000, $this->balance('fixed_assets', '2027-12-31'));
        $this->assertSame(['Tent' => 20000], $this->plan(2027));
        $this->refused(fn () => $this->assets->delete($tent), 'cancel the invoice');
        $this->refused(fn () => $this->assets->update($tent, ['cost_cents' => 100000]), 'booked by Kasmin');

        // Without a useful life the invoice is refused; another one is cancelled in full before any depreciation: the asset goes.
        $this->refused(fn () => app(SupplierInvoices::class)->enter($rental, ['number' => 'T-16', 'issued_on' => '2027-04-01', 'amount_cents' => 5000, 'account_id' => Account::system('fixed_assets')->id, 'text' => 'Rope']), 'useful life');
        $rope = app(SupplierInvoices::class)->enter($rental, ['number' => 'T-16', 'issued_on' => '2027-04-01', 'amount_cents' => 5000, 'account_id' => Account::system('fixed_assets')->id, 'text' => 'Rope', 'asset' => ['useful_life_years' => 2]]);
        app(SupplierInvoices::class)->cancel($rope, '2027-04-02', 'Wrong invoice');
        $this->assertSame(['Tent'], FixedAsset::query()->pluck('name')->all());

        // Once depreciation is booked, a cash discount can no longer lower the cost; an invoice in a closed period is refused.
        $late = app(SupplierInvoices::class)->enter($rental, ['number' => 'T-20', 'issued_on' => '2027-12-01', 'amount_cents' => 1000, 'account_id' => Account::system('fixed_assets')->id, 'text' => 'Peg', 'asset' => ['useful_life_years' => 1]]);
        app(Closing::class)->close($this->period(2027));
        app(Periods::class)->create('2028', '2028-01-01', '2028-12-31');
        $this->refused(fn () => app(SupplierInvoices::class)->cancel($late, '2028-01-05', 'Credit note'), 'can no longer be lowered');
        $this->refused(fn () => app(SupplierInvoices::class)->enter($rental, ['number' => 'T-21', 'issued_on' => '2027-12-02', 'amount_cents' => 1000, 'account_id' => Account::system('fixed_assets')->id, 'text' => 'Peg', 'asset' => ['useful_life_years' => 1]]), 'is closed');
        $this->assertSame(2, FixedAsset::query()->count());
    }

    public function test_bookings_made_from_the_form_are_reversed_when_the_asset_is_deleted_and_edits_are_locked_once_booked(): void
    {
        $this->years(2027, 2028);
        $tent = $this->asset('Tent', '2027-03-15', 120000, 5, ['acquisition' => 'booking', 'paid_from_account_id' => Account::system('bank')->id]);
        $entry = JournalEntry::query()->findOrFail($tent->acquisition_entry_id);
        $this->assertSame(['manual', 'Acquisition of the fixed asset Tent', -120000], [$entry->kind, $entry->text, $this->balance('bank', '2027-12-31')]);
        $this->refused(fn () => $this->assets->update($tent, ['cost_cents' => 100000]), 'booked by Kasmin');
        $this->assets->update($tent, ['name' => 'Big tent', 'useful_life_years' => 4]);
        $this->assertSame(['Big tent', 4], [$tent->refresh()->name, $tent->useful_life_years]);
        // The booking of the purchase goes with the asset, never alone (the register would keep an asset that is not bought).
        $this->assertFalse(Journal::reversible($entry));
        $this->refused(fn () => app(Journal::class)->reverse($entry), 'purchase of the fixed asset “Big tent”');
        $this->assertSame(-120000, $this->balance('bank', '2027-12-31'));
        $this->assets->delete($tent);
        $this->assertSame(0, $this->balance('bank', '2027-12-31'), 'the booking of the acquisition is reversed');
        $this->assertSame(0, FixedAsset::query()->count());

        $projector = $this->asset('Projector', '2027-01-01', 100000, 3);
        $this->assets->update($projector, ['cost_cents' => 90000, 'acquired_on' => '2027-02-01']);
        app(Closing::class)->close($this->period(2027));
        $this->refused(fn () => $this->assets->update($projector->refresh(), ['useful_life_years' => 4]), 'already booked depreciation');
        $this->refused(fn () => $this->assets->delete($projector), 'already booked depreciation');
        $this->assets->update($projector, ['note' => 'In the office', 'name' => 'Beamer']);
        $this->assertSame('Beamer', $projector->refresh()->name);
        $this->refused(fn () => $this->asset('Nothing', '2027-01-01', 0, 3), 'more than 0');
        $this->refused(fn () => $this->asset('Forever', '2027-01-01', 1000, 0), 'useful life');
        $this->refused(fn () => $this->asset('Bank', '2027-01-01', 1000, 1, ['account_id' => Account::system('bank')->id]), 'asset account');
    }
}
