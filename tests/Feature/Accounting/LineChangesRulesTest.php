<?php

namespace Tests\Feature\Accounting;

use App\Models\Account;
use App\Models\CostCenter;
use App\Models\Event;
use App\Models\EventSeries;
use App\Models\Invoice;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\JournalLineChange;
use App\Models\Person;
use App\Models\Role;
use App\Support\Accounting\Journal;
use App\Support\Accounting\LineChanges;
use App\Support\Accounting\Periods;
use App\Support\Finance\Invoices;
use App\Support\Install\Defaults;
use App\Support\Privacy\Privacy;
use App\Support\Settings;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\Support\WholeAccounting;
use Tests\TestCase;

/**
 * The rules of changed bookings that keep pairs and documents right: counter-bookings stay with their original, the document
 * follows only the lines that changed, locks come in the order of the other services, one failing booking does not stop the
 * others, notes are anonymised with the person, and a line of an event keeps the cost centre of its series.
 */
class LineChangesRulesTest extends TestCase
{
    use RefreshDatabase;
    use WholeAccounting;

    private Person $treasurer;

    private CostCenter $general;

    private CostCenter $camp;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-07-15 10:00');
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        Settings::set('use_cost_centers', '1');
        app(Periods::class)->create('2027', '2027-01-01', '2027-12-31');
        $this->general = CostCenter::default();
        $this->camp = CostCenter::query()->create(['name' => 'Summer camp', 'carries' => true]);
        $person = Person::factory()->create(['first_name' => 'Toni', 'last_name' => 'Treasurer']);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'treasurer')->value('id')]);
        $this->treasurer = self::loginAddress($person->id, 'toni@example.org');
    }

    /** Debit minus credit of an account on a cost centre. */
    private function on(Account $account, CostCenter $center): int
    {
        $q = JournalLine::query()->where('account_id', $account->id)->where('cost_center_id', $center->id);

        return (int) $q->sum('debit_cents') - (int) $q->sum('credit_cents');
    }

    /**
     * @param  list<JournalEntry>  $entries
     * @param  array{cost_center?: int|null, account_from?: int|null, account_to?: int|null}  $change
     * @return array{changed: int, refused: array<string, list<int>>}
     */
    private function change(array $entries, array $change): array
    {
        return app(LineChanges::class)->apply(array_map(fn (JournalEntry $e) => $e->id, $entries), $change, 'wrong account', $this->treasurer);
    }

    /** @param  list<array{description: string, amount_cents: int, revenue_account_id?: int|null}>  $lines */
    private function single(array $lines): JournalEntry
    {
        $payer = Person::factory()->create(['first_name' => 'Alex', 'last_name' => 'Ash']);
        $invoice = app(Invoices::class)->issue(app(Invoices::class)->single($payer, $lines));

        return JournalEntry::query()->where('kind', 'invoice')->where('source_id', $invoice->id)->sole();
    }

    public function test_a_credit_note_is_never_changed_without_its_invoice(): void
    {
        $entry = $this->single([['description' => 'Songbook', 'amount_cents' => 1500]]);
        app(Invoices::class)->cancel(Invoice::query()->findOrFail($entry->source_id), 'Ordered twice');
        $credit = JournalEntry::query()->where('kind', 'credit_note')->sole();

        $result = $this->change([$credit, $entry], ['cost_center' => $this->camp->id]);
        $this->assertSame(['changed' => 0, 'refused' => ['its document has a credit note or a cancellation' => [$credit->number, $entry->number]]], $result);
        $other = Account::system('other_income');
        $this->assertSame([0, 0], [$this->on($other, $this->general), $this->on($other, $this->camp)]);
    }

    public function test_the_invoice_follows_only_the_lines_that_changed(): void
    {
        $sales = Account::query()->create(['name' => 'Sales', 'type' => 'income']);
        $other = Account::system('other_income');
        $donations = Account::system('donations');
        $entry = $this->single([['description' => 'Songbook', 'amount_cents' => 1500], ['description' => 'Gift', 'amount_cents' => 700, 'revenue_account_id' => $donations->id]]);
        $invoice = Invoice::query()->findOrFail($entry->source_id);

        $this->change([$entry], ['cost_center' => $this->camp->id, 'account_from' => $other->id, 'account_to' => $sales->id]);
        $lines = $invoice->lines()->orderBy('id')->get(['revenue_account_id', 'cost_center_id'])->map(fn ($l) => [$l->revenue_account_id, $l->cost_center_id])->all();
        $this->assertSame([[$sales->id, $this->camp->id], [$donations->id, $this->general->id]], $lines, 'the gift keeps its cost centre, as its booking does');

        // The credit note copies the lines and mirrors the booking: every account and cost centre is at 0 again.
        app(Invoices::class)->cancel($invoice->refresh(), 'Ordered twice');
        $this->assertSame([0, 0, 0], [$this->on($sales, $this->camp), $this->on($donations, $this->general), $this->on($other, $this->general)]);
        $credit = Invoice::query()->findOrFail(JournalEntry::query()->where('kind', 'credit_note')->sole()->source_id);
        $this->assertSame([$donations->id, $this->general->id], [$credit->lines()->where('description', 'like', 'Gift%')->value('revenue_account_id'), $credit->lines()->where('description', 'like', 'Gift%')->value('cost_center_id')]);
    }

    public function test_the_document_is_locked_first_and_the_rules_are_read_again_under_the_locks(): void
    {
        $entry = $this->single([['description' => 'Songbook', 'amount_cents' => 1500]]);
        $this->assertSame([], app(LineChanges::class)->preview([$entry], ['cost_center' => $this->camp->id])['refused']);
        // Between the window and saving, the invoice gets a credit note: the change is refused.
        app(Invoices::class)->cancel(Invoice::query()->findOrFail($entry->source_id), 'Ordered twice');
        $queries = [];
        DB::listen(function (QueryExecuted $q) use (&$queries) {
            // Without quotes and the prefix of the tables, so that the order reads the same on SQLite, MariaDB and MySQL.
            $queries[] = str_replace(DB::getTablePrefix() !== '' ? ['"', '`', DB::getTablePrefix()] : ['"', '`'], '', $q->sql);
        });
        $this->assertSame(0, $this->change([$entry], ['cost_center' => $this->camp->id])['changed']);
        $first = fn (string $needle) => array_key_first(array_filter($queries, fn (string $sql) => str_contains($sql, $needle)));
        $this->assertNotNull($first('from invoices where invoices.id = ?'));
        $this->assertLessThan($first(' periods'), $first('from invoices where invoices.id = ?'), 'the document before the periods');
        $this->assertLessThan($first('journal_entries.id in'), $first(' periods'), 'the periods before the bookings');
    }

    public function test_one_failing_booking_does_not_stop_the_others_and_long_names_fit(): void
    {
        Settings::set('use_account_numbers', '1');
        $long = Account::query()->create(['name' => str_repeat('m', 120), 'number' => str_repeat('9', 20), 'type' => 'expense']);
        $post = fn (string $text) => app(Journal::class)->post(['date' => '2027-05-01', 'text' => $text], [['account' => $long->id, 'debit' => 1000], ['account' => 'bank', 'credit' => 1000]]);
        $bad = $post('Breaks');
        $good = $post('Works');
        JournalLineChange::creating(function (JournalLineChange $note) use ($bad) {
            if ($note->journal_entry_id === $bad->id) {
                throw new RuntimeException('disk full');
            }
        });
        $this->treasurer->update(['first_name' => str_repeat('A', 200), 'last_name' => str_repeat('B', 200)]);

        $material = Account::query()->where('name', 'Material')->firstOrFail();
        $result = $this->change([$bad, $good], ['cost_center' => $this->camp->id, 'account_from' => $long->id, 'account_to' => $material->id]);
        $this->assertSame(1, $result['changed']);
        $this->assertSame($this->general->id, $bad->lines()->where('account_id', $long->id)->value('cost_center_id'), 'rolled back');
        $this->assertSame([[$bad->number]], array_values($result['refused']));
        $this->assertStringStartsWith('error while saving (disk full', (string) array_key_first($result['refused']));
        $note = JournalLineChange::query()->where('field', 'account')->sole();
        $this->assertSame([$good->id, 250, $long->label()], [$note->journal_entry_id, mb_strlen((string) $note->changed_by_name), $note->old_name]);
        $this->assertSame(141, mb_strlen($long->label()));
    }

    public function test_the_notes_are_anonymised_with_the_person(): void
    {
        $entry = app(Journal::class)->post(['date' => '2027-05-01', 'text' => 'Food'], [['account' => Account::query()->where('name', 'Food')->firstOrFail()->id, 'debit' => 1000], ['account' => 'bank', 'credit' => 1000]]);
        app(LineChanges::class)->apply([$entry->id], ['cost_center' => $this->camp->id], 'asked by Toni Treasurer', $this->treasurer);
        $this->treasurer->roleAssignments()->delete();
        app(Privacy::class)->anonymise($this->treasurer->refresh(), 'Left the club');
        $note = JournalLineChange::query()->sole();
        $anonymous = __('privacy.anonymous').' #'.$this->treasurer->id;
        $this->assertSame([$anonymous, 'asked by '.$anonymous], [$note->changed_by_name, $note->reason]);
    }

    public function test_a_line_of_an_event_keeps_the_cost_centre_of_its_series(): void
    {
        $series = EventSeries::query()->create(['name' => 'Camps', 'cost_center_id' => $this->camp->id]);
        $event = Event::query()->create(['title' => 'Holiday camp 2027', 'starts_at' => '2027-07-01 10:00', 'ends_at' => '2027-07-08 16:00', 'event_series_id' => $series->id]);
        $food = Account::query()->where('name', 'Food')->firstOrFail();
        $entry = app(Journal::class)->post(['date' => '2027-07-02', 'text' => 'Food'], [['account' => $food->id, 'debit' => 1000, 'event' => $event->id], ['account' => 'bank', 'credit' => 1000]]);
        $other = app(Journal::class)->post(['date' => '2027-07-02', 'text' => 'Paper'], [['account' => $food->id, 'debit' => 500], ['account' => 'bank', 'credit' => 500]]);

        $result = $this->change([$entry, $other], ['cost_center' => $this->general->id]);
        $this->assertSame(['changed' => 1, 'refused' => ['a line of the event “Holiday camp 2027” stays on the cost centre of its series' => [$entry->number]]], $result);
        $this->assertSame([1000, 0], [$this->on($food, $this->camp), $this->on($food, $this->general) - 500]);
        // The account of such a line may change.
        $material = Account::query()->where('name', 'Material')->firstOrFail();
        $this->assertSame(1, $this->change([$entry], ['account_from' => $food->id, 'account_to' => $material->id])['changed']);
    }
}
