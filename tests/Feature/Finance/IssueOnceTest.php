<?php

namespace Tests\Feature\Finance;

use App\Filament\Pages\InvoiceSettingsPage;
use App\Filament\Resources\Invoices\Pages\ListInvoices;
use App\Filament\Resources\Invoices\Pages\ViewInvoice;
use App\Models\ArchivedInvoice;
use App\Models\Event;
use App\Models\Invoice;
use App\Models\OutgoingMail;
use App\Models\Participation;
use App\Models\Person;
use App\Models\Role;
use App\Support\Finance\Corrections;
use App\Support\Finance\InvoiceArchive;
use App\Support\Finance\Invoices;
use App\Support\Finance\NoDraft;
use App\Support\Install\Defaults;
use App\Support\LocalTime;
use App\Support\Settings;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * A draft is issued once. What a request knows of it may be old – two people, a double click –, so it is locked and read again:
 * no second number, no gap, and nobody deletes or recalculates an invoice that is being issued.
 */
class IssueOnceTest extends TestCase
{
    use RefreshDatabase;

    private Invoices $invoices;

    protected function setUp(): void
    {
        parent::setUp();
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        $this->invoices = app(Invoices::class);
        $admin = Person::factory()->create(['first_name' => 'Alex', 'last_name' => 'Admin']);
        $admin->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $this->actingAs(self::loginAddress($admin->id, 'alex@example.org'));
    }

    private function draft(string $name = 'Ann'): Invoice
    {
        $payer = Person::factory()->create(['first_name' => $name, 'last_name' => 'Ash']);

        return $this->invoices->single(self::loginAddress($payer->id, strtolower($name).'@example.org'), [['description' => 'Fee', 'amount_cents' => 5000]]);
    }

    public function test_a_draft_that_somebody_else_has_issued_gets_no_second_number(): void
    {
        $draft = $this->draft();
        $old = Invoice::query()->findOrFail($draft->id); // as another window knows it
        $this->invoices->issue($draft);
        $number = $draft->number;
        foreach ([fn () => $this->invoices->issue($old), fn () => $this->invoices->deleteDraft($old)] as $late) {
            try {
                $late();
                $this->fail('it is no draft any more');
            } catch (NoDraft $e) {
                $this->assertSame('This invoice is no draft any more: it has been issued or deleted already.', $e->getMessage());
            }
        }
        $this->assertNull($this->invoices->issueAndSend($old));
        $this->assertSame([$number, 'issued'], [$draft->refresh()->number, $draft->status]);
        $this->assertSame('2', Settings::get('invoice_next_number'), 'no number is lost');
        $this->assertSame('1', (string) DB::table('system_meta')->where('key', 'invoice_next_number')->count());

        $gone = $this->draft('Ben');
        $stale = Invoice::query()->findOrFail($gone->id);
        $this->invoices->deleteDraft($gone);
        $this->assertNull($this->invoices->issueAndSend($stale));
        $this->assertSame('2', Settings::get('invoice_next_number'));
    }

    public function test_the_pages_say_it_and_go_on(): void
    {
        [$first, $second] = [$this->draft(), $this->draft('Ben')];
        // Issued between the moment the page reads the invoice and the click takes effect.
        $this->whenRead($first, fn () => $this->invoices->issue(Invoice::query()->findOrFail($first->id)));
        Livewire::test(ListInvoices::class)->callTableBulkAction('issue_send', [$first, $second])->assertNotified('1 invoice(s) issued and sent');
        $this->assertSame(['1', '2'], array_map(fn (Invoice $invoice): ?string => preg_replace('/^.*\D/', '', (string) $invoice->refresh()->number), [$first, $second]));
        $this->assertSame([$second->payer_id], OutgoingMail::query()->pluck('person_id')->all(), 'only the one this click has issued is sent');

        $third = $this->draft('Cem');
        $page = Livewire::test(ViewInvoice::class, ['record' => $third->getRouteKey()]);
        DB::table('invoices')->where('id', $third->id)->update(['status' => 'issued', 'number' => '3']);
        $page->call('$refresh')->assertActionHidden('issue')->assertActionHidden('delete');
    }

    public function test_drafts_of_an_event_are_not_recalculated_once_they_are_issued(): void
    {
        $event = Event::query()->create(['title' => 'Course', 'status' => 'open', 'starts_at' => now()->addMonths(3), 'ends_at' => now()->addMonths(3)->addDay()]);
        $role = $event->roles()->create(['role_key' => 'participant', 'name' => 'Participant', 'kind' => 'participant', 'price_cents' => 10000]);
        $installment = $event->installments()->create(['key' => 'price', 'label' => 'Price', 'kind' => 'rest', 'due_days' => 14, 'sort' => 1]);
        foreach (['Ann', 'Ben'] as $name) {
            Participation::query()->create(['event_id' => $event->id, 'person_id' => Person::factory()->create(['first_name' => $name, 'birth_date' => '1990-01-01'])->id, 'role_key' => 'participant', 'status' => 'registered', 'registered_at' => now()]);
        }
        $this->assertSame(2, $this->invoices->draftRun($event, $installment));
        [$ann, $ben] = Invoice::query()->orderBy('id')->get()->all();
        $role->update(['price_cents' => 12000]);
        $this->whenRead($ann, fn () => DB::table('invoices')->where('id', $ann->id)->update(['status' => 'issued', 'number' => '7']));

        $this->assertSame(1, app(Corrections::class)->refreshDrafts($event->refresh()));
        $this->assertSame([10000, 12000], [$ann->refresh()->total_cents, $ben->refresh()->total_cents]);
        $this->assertSame([10000, 12000], [(int) $ann->lines()->sum('amount_cents'), (int) $ben->lines()->sum('amount_cents')]);
    }

    /** The settings are open while somebody issues an invoice: saving another field does not set the next number back. */
    public function test_saving_the_settings_keeps_the_next_number_of_meanwhile(): void
    {
        $page = Livewire::test(InvoiceSettingsPage::class);
        $this->invoices->issue($this->draft());
        $page->set('data.invoice_due_days', 30)->call('save', 'section-1')->assertHasNoErrors();
        $this->assertSame(['30', '2'], [Settings::get('invoice_due_days'), Settings::get('invoice_next_number')]);
        $page->call('save')->assertHasNoErrors();
        $this->assertSame('2', Settings::get('invoice_next_number'), 'the whole page');
        // Changed here: that is meant.
        $page->set('data.invoice_next_number', 10)->call('save', 'section-1')->assertHasNoErrors();
        $this->invoices->issue($this->draft('Ben'));
        $this->assertSame('11', Settings::get('invoice_next_number'));
    }

    public function test_a_number_is_never_given_twice_whatever_the_settings_say(): void
    {
        Settings::set('invoice_number_format', 'R_{year}/{number}-A');
        $year = LocalTime::now()->format('Y');
        $issue = fn (string $name): ?string => $this->invoices->issue($this->draft($name))->number;
        $this->assertSame(["R_{$year}/1-A", "R_{$year}/2-A", "R_{$year}/3-A"], array_map($issue, ['Ann', 'Ben', 'Cem']));
        // With {year} in the format the numbers count per year.
        Settings::set('invoice_next_number_'.$year, '1'); // set back by hand
        $this->assertSame(["R_{$year}/4-A", '5'], [$issue('Dan'), Settings::get('invoice_next_number_'.$year)]);
        // Another format with the year goes on in the range of the year; without the year the numbers run over the years.
        Settings::set('invoice_number_format', '{number}/{year}');
        $this->assertSame("5/{$year}", $issue('Eva'));
        Settings::set('invoice_number_format', 'R{number}');
        $this->assertSame(['R1', '2'], [$issue('Fee'), Settings::get('invoice_next_number')]);
    }

    /** Old invoices of this year imported into the archive with a format with {year}: their numbers are never given again. */
    public function test_numbers_per_year_skip_the_numbers_of_the_archive(): void
    {
        $year = LocalTime::now()->format('Y');
        Settings::set('invoice_number_format', '{year}-{number}');
        foreach (['1', '2', '142'] as $n) {
            ArchivedInvoice::query()->create(['number' => $year.'-'.$n, 'payer_name' => 'Old', 'total_cents' => 1000, 'status' => 'paid']);
        }
        ArchivedInvoice::query()->create(['number' => '2020-17', 'payer_name' => 'Old', 'total_cents' => 1000, 'status' => 'paid']);
        $issue = fn (string $name): ?string => $this->invoices->issue($this->draft($name))->number;
        // Even without continueNumbering() (the range of the year still at 1): no number of the archive again.
        $this->assertSame($year.'-143', $issue('Ann'));
        // The import continues every year of the archive after its highest number.
        Settings::set('invoice_next_number_'.$year, '1');
        $this->assertSame(143, app(InvoiceArchive::class)->continueNumbering(), 'the newest year of the archive');
        $this->assertSame(['18', '143'], [Settings::get('invoice_next_number_2020'), Settings::get('invoice_next_number_'.$year)]);
        $this->assertSame($year.'-144', $issue('Ben'));

        // "Next number" on the settings page is the number of the current year while the format has {year}.
        $page = Livewire::test(InvoiceSettingsPage::class)->assertSet('data.invoice_next_number', '145');
        $page->set('data.invoice_next_number', 2)->call('save', 'section-1')->assertHasNoErrors();
        $this->assertSame(['2', '1'], [Settings::get('invoice_next_number_'.$year), Settings::get('invoice_next_number')]);
        $this->assertSame($year.'-145', $issue('Cem'), 'set back by hand: still no number twice');
    }

    /** The year ends while the request waits for its turn: range, year and day of the invoice stay together. */
    public function test_an_invoice_issued_at_midnight_on_new_years_eve_belongs_to_one_year(): void
    {
        Settings::set('invoice_number_format', '{year}-{number}');
        $this->travelTo(LocalTime::parse('2026-12-31 23:59:58'));
        $waited = false;
        DB::listen(function (QueryExecuted $query) use (&$waited): void {
            if (! $waited && in_array('invoice_next_number_2026', $query->bindings, true)) {
                $waited = true;
                $this->travelTo(LocalTime::parse('2027-01-01 00:00:03'));
            }
        });
        [$last, $first] = [$this->invoices->issue($this->draft()), $this->invoices->issue($this->draft('Ben'))];
        $this->assertTrue($waited);
        $this->assertSame([['2026-1', '2026-12-31'], ['2027-1', '2027-01-01']], array_map(fn (Invoice $invoice): array => [$invoice->number, $invoice->issued_on?->toDateString()], [$last, $first]));
    }

    /** Something happens right after the invoice is read for the first time. */
    private function whenRead(Invoice $invoice, callable $then): void
    {
        $done = false;
        Invoice::retrieved(function (Invoice $read) use (&$done, $invoice, $then): void {
            if (! $done && $read->is($invoice)) {
                $done = true;
                $then();
            }
        });
    }
}
