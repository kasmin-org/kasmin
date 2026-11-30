<?php

namespace Tests\Feature\Finance;

use App\Models\Automation;
use App\Models\Event;
use App\Models\Invoice;
use App\Models\Participation;
use App\Models\Person;
use App\Support\Automations\Actions\InvoiceRun;
use App\Support\Finance\Corrections;
use App\Support\Finance\Invoices;
use App\Support\Install\Defaults;
use App\Support\People\Guardianships;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * 0.34.1: invoice runs of an event with many paying people. In 0.34.0 every paying person loaded all participations of the
 * event and their families again and worked out the age of every participant (400 children, 162 payers: 115 s instead of
 * 5 s in 0.33); refreshing the drafts and the invoice automation did the same per draft and per item.
 */
class InvoiceRunsAtScaleTest extends TestCase
{
    use RefreshDatabase;

    private Event $event;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2027-01-15 12:00'));
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        $this->event = Event::query()->create(['title' => 'Camp', 'starts_at' => '2027-08-01 09:00', 'ends_at' => '2027-08-08 16:00', 'status' => 'open',
            'sibling_mode' => 'staggered', 'sibling_amount_cents' => 2000, 'sibling_cap_position' => 3]);
        $this->event->roles()->create(['role_key' => 'child', 'capacity' => 100, 'price_cents' => 45000]);
        $this->event->installments()->create(['key' => 'deposit', 'label' => ['en' => 'Deposit'], 'kind' => 'fixed', 'amount_cents' => 10000, 'due_days' => 14, 'refundable' => false, 'discounts_apply' => false, 'sort' => 1]);
        $this->event->installments()->create(['key' => 'balance', 'label' => ['en' => 'Balance'], 'kind' => 'rest', 'due_date' => '2027-06-01', 'refundable' => true, 'discounts_apply' => true, 'sort' => 2]);
        // Eight families of two children; in the last one the children have different paying legal guardians.
        for ($f = 0; $f < 8; $f++) {
            $a = Person::factory()->create(['first_name' => 'A'.$f, 'last_name' => 'Family'.$f, 'birth_date' => '1985-01-01', 'locale' => 'en']);
            $b = Person::factory()->create(['first_name' => 'B'.$f, 'last_name' => 'Family'.$f, 'birth_date' => '1986-01-01', 'locale' => 'en']);
            foreach (['2015-03-01', '2017-03-01'] as $n => $birth) {
                $child = Person::factory()->create(['first_name' => 'C'.$f.$n, 'last_name' => 'Family'.$f, 'birth_date' => $birth, 'locale' => 'en']);
                app(Guardianships::class)->add($child, $a, 'admin');
                app(Guardianships::class)->add($child, $b, 'admin');
                if ($f === 7 && $n === 1) {
                    app(Guardianships::class)->setPayer($child, $b, 'admin');
                }
                Participation::query()->create(['event_id' => $this->event->id, 'person_id' => $child->id, 'role_key' => 'child', 'status' => 'registered', 'registered_at' => now()]);
            }
        }
    }

    /** @return array{0: int, 1: mixed} queries that load the participations of the event, and the result */
    private function participationLoads(callable $run): array
    {
        $loads = 0;
        DB::listen(function ($query) use (&$loads) {
            if (preg_match('/^select \* from [`"]participations[`"] where [`"]event_id[`"] = \?/', $query->sql) === 1) {
                $loads++;
            }
        });
        $result = $run();

        return [$loads, $result];
    }

    /** The age is worked out with PHP's date_diff now (about a thousand times faster than Carbon's diffInYears), the same. */
    public function test_the_age_is_the_completed_years(): void
    {
        $person = new Person(['birth_date' => '2016-02-29']);
        $this->assertSame(9, $person->ageAt(Carbon::parse('2026-02-28 23:59')));
        $this->assertSame(10, $person->ageAt(Carbon::parse('2026-03-01 00:00')));
        $this->assertSame(10, (new Person(['birth_date' => '2016-08-01']))->ageAt(Carbon::parse('2026-08-01 09:00')), 'the birthday counts');
        $this->assertSame(9, (new Person(['birth_date' => '2016-08-02']))->ageAt(Carbon::parse('2026-08-01 09:00')));
        $this->assertSame(4, (new Person(['birth_date' => '2030-05-05']))->ageAt(Carbon::parse('2026-05-04 10:00')), 'as before: the distance');
        $this->assertNull((new Person)->ageAt());
    }

    public function test_a_run_loads_the_participations_of_the_event_once_and_bills_the_whole_family(): void
    {
        $event = Event::query()->findOrFail($this->event->id);
        $balance = $event->installments()->where('key', 'balance')->firstOrFail();

        [$loads, $created] = $this->participationLoads(fn () => app(Invoices::class)->draftRun($event, $balance));

        $this->assertSame(9, $created, 'one invoice per paying person');
        $this->assertLessThanOrEqual(2, $loads, 'not again for every paying person');
        // The sibling discount counts the family across the two payers of the last family: the younger child is the second.
        $discounts = Invoice::query()->where('installment_key', 'balance')->with('lines')->get()->flatMap->lines->sum('discount_cents');
        $this->assertSame(8 * 2000, $discounts);
    }

    public function test_refreshing_the_drafts_loads_the_participations_of_the_event_once(): void
    {
        $event = Event::query()->findOrFail($this->event->id);
        $balance = $event->installments()->where('key', 'balance')->firstOrFail();
        app(Invoices::class)->draftRun($event, $balance);
        $this->assertSame(9, Invoice::query()->where('status', 'draft')->where('installment_key', 'balance')->count());

        [$loads, $changed] = $this->participationLoads(fn () => app(Corrections::class)->refreshDrafts($event));

        $this->assertSame(0, $changed, 'nothing changed');
        $this->assertLessThanOrEqual(2, $loads, 'not again for each of the 9 drafts');

        // A child that leaves: its draft is recalculated, the sibling discount moves to nobody in that family.
        $first = Participation::query()->where('event_id', $event->id)->orderBy('id')->firstOrFail();
        $first->update(['status' => 'cancelled', 'cancelled_at' => now()]);
        $this->assertSame(1, app(Corrections::class)->refreshDrafts($event));
        $this->assertSame(7 * 2000, Invoice::query()->where('installment_key', 'balance')->with('lines')->get()->flatMap->lines->sum('discount_cents'));
    }

    public function test_the_invoice_automation_works_out_the_pending_payers_once_per_run(): void
    {
        $automation = Automation::query()->create(['name' => 'Balance', 'action' => 'invoice_run', 'config' => ['installment' => 'pos:last', 'send' => false], 'trigger' => 'manual', 'mode' => 'confirm']);
        $event = Event::query()->with('roles', 'installments')->findOrFail($this->event->id);
        $action = app(InvoiceRun::class);
        $items = $action->plan($automation, $event);
        $this->assertCount(9, $items);

        [$loads, $results] = $this->participationLoads(fn () => array_map(fn (array $item) => $action->execute($automation, $item, $event), $items));

        $this->assertCount(9, array_filter($results, fn (string $r) => str_starts_with($r, 'invoice ')));
        $this->assertLessThanOrEqual(2, $loads, 'not again for every item');
        // Started a second time, the run invoices nobody twice.
        $this->assertSame(['skipped: already invoiced'], array_values(array_unique(array_map(fn (array $item) => app(InvoiceRun::class)->execute($automation, $item, $event), $items))));
    }
}
