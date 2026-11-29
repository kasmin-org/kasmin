<?php

namespace Tests\Feature\Finance;

use App\Filament\Resources\Invoices\Pages\ViewInvoice;
use App\Models\Account;
use App\Models\ApiToken;
use App\Models\Event;
use App\Models\Household;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\Participation;
use App\Models\Person;
use App\Models\Role;
use App\Models\User;
use App\Support\Accounting\DocumentBookings;
use App\Support\Accounting\Periods;
use App\Support\Events\ParticipationConfirmation;
use App\Support\Finance\Corrections;
use App\Support\Finance\InvoicePdf;
use App\Support\Finance\Invoices;
use App\Support\Install\Defaults;
use App\Support\Reports\Statistics;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

/**
 * R5: a credit note mirrors the invoice it cancels – every line with its amount before the discount and the reason, the
 * discount as its own position with the opposite sign – so it reads like the invoice and has the same total. The example
 * of docs/admin/invoices.md: price 450, deposit 100, balance 350, sibling discount 25 for the second child.
 */
class CreditNotesTest extends TestCase
{
    use RefreshDatabase;

    private Event $event;

    private Household $household;

    private Person $guardian;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2027-03-01 12:00'));
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        Settings::set('organisation_name', 'Example Camp');
        Settings::set('organisation_iban', 'AT61 1904 3002 3457 3201');
        $this->event = Event::query()->create(['title' => 'Summer camp', 'starts_at' => '2027-08-01 09:00', 'ends_at' => '2027-08-08 16:00', 'status' => 'open',
            'sibling_mode' => 'staggered', 'sibling_amount_cents' => 2500, 'sibling_cap_position' => 3]);
        $this->event->roles()->create(['role_key' => 'child', 'capacity' => 40, 'price_cents' => 45000]);
        $this->event->installments()->create(['key' => 'deposit', 'label' => 'Deposit', 'kind' => 'fixed', 'amount_cents' => 10000, 'due_days' => 14, 'discounts_apply' => false, 'sort' => 1]);
        $this->event->installments()->create(['key' => 'balance', 'label' => 'Balance', 'kind' => 'rest', 'due_date' => '2027-06-01', 'discounts_apply' => true, 'refundable' => true, 'sort' => 2]);
        $this->household = Household::query()->create(['name' => 'Example']);
        $this->guardian = Person::factory()->create(['first_name' => 'Alex', 'last_name' => 'Example', 'birth_date' => '1985-01-01', 'locale' => 'en']);
        $this->household->members()->attach($this->guardian->id, ['role' => 'guardian']);
    }

    private function child(string $name, string $birth): Participation
    {
        $child = Person::factory()->create(['first_name' => $name, 'last_name' => 'Example', 'birth_date' => $birth]);
        $child->guardians()->attach($this->guardian->id);
        $this->household->members()->attach($child->id, ['role' => 'child']);

        return Participation::query()->create(['event_id' => $this->event->id, 'person_id' => $child->id, 'role_key' => 'child', 'status' => 'registered', 'registered_at' => now()]);
    }

    private function balance(): Invoice
    {
        $event = Event::query()->findOrFail($this->event->id);
        app(Invoices::class)->draftRun($event, $event->installments()->where('key', 'balance')->firstOrFail());

        return app(Invoices::class)->issue(Invoice::query()->where('installment_key', 'balance')->where('status', 'draft')->firstOrFail());
    }

    private function html(Invoice $invoice): string
    {
        $invoice = Invoice::query()->with('lines', 'event')->findOrFail($invoice->id);

        return view('pdf.invoice', ['invoice' => $invoice, 'paid' => ! $invoice->isMirroringCreditNote() && $invoice->status === 'paid', 'qr' => null,
            'org' => InvoicePdf::organisation(), 'locale' => 'en'])->render();
    }

    /** @return list<array{0: string, 1: int, 2: int, 3: string|null}> description, amount before the discount, discount position, its text */
    private function shown(Invoice $invoice): array
    {
        return array_values($invoice->lines()->get()->map(fn (InvoiceLine $l) => [$l->description, $l->grossCents(), -$l->discount_cents, $l->discount_label])->all());
    }

    /** @return list<string> the lines of an entry as "account: +debit/−credit" */
    private function lines(JournalEntry $entry): array
    {
        return array_values($entry->lines->map(fn (JournalLine $l) => (Account::query()->findOrFail($l->account_id)->system_key ?? '?').': '.($l->debit_cents > 0 ? '+'.$l->debit_cents : '-'.$l->credit_cents))->all());
    }

    private function entry(Invoice $invoice, string $kind): JournalEntry
    {
        return JournalEntry::query()->where('source_type', $invoice->getMorphClass())->where('source_id', $invoice->id)->where('kind', $kind)->with('lines')->sole();
    }

    public function test_the_credit_note_reads_like_the_invoice_with_the_opposite_signs(): void
    {
        $this->child('Ann', '2014-01-01');
        $this->child('Ben', '2016-01-01');
        $invoice = $this->balance();
        $this->assertSame([['Balance – Ann Example', 35000, 0, null], ['Balance – Ben Example', 35000, -2500, 'sibling discount (child no. 2)']], $this->shown($invoice));
        $this->assertSame(67500, $invoice->total_cents);

        $credit = app(Invoices::class)->cancel($invoice, 'Camp cancelled');
        $this->assertSame([['Balance – Ann Example (Camp cancelled)', -35000, 0, null], ['Balance – Ben Example (Camp cancelled)', -35000, 2500, 'sibling discount (child no. 2)']], $this->shown($credit));
        $this->assertSame([-67500, -67500], [$credit->total_cents, (int) $credit->lines()->sum('amount_cents')], 'the same total as before');
        $this->assertSame(['sibling', 2], [$credit->lines()->where('discount_cents', '!=', 0)->value('discount_kind'), $credit->lines()->where('discount_cents', '!=', 0)->value('discount_position')]);

        // The PDF: gross amounts, the discount as its own position with a plus, the cancelled invoice, no "paid" stamp.
        $html = $this->html($credit);
        $this->assertStringContainsString(e('Balance – Ben Example (Camp cancelled)'), $html);
        $this->assertStringContainsString(Invoice::money(-35000), $html);
        $this->assertStringContainsString('<tr class="discount">', $html);
        $this->assertStringContainsString('+'.Invoice::money(2500), $html);
        $this->assertStringNotContainsString('−'.Invoice::money(2500), $html);
        $this->assertStringContainsString(Invoice::money(-67500), $html);
        $this->assertStringContainsString(e(__('finance.cancels_invoice')).'</td><td>'.$invoice->number, $html);
        $this->assertStringContainsString(e(__('finance.pdf_credit_text')), $html);
        $this->assertStringNotContainsString('class="stamp"', $html);
        $this->assertStringNotContainsString((string) $credit->reference, $html, 'nobody pays a credit note');
        $this->assertStringStartsWith('%PDF', app(InvoicePdf::class)->render($credit));

        // The admin interface and the API show the same.
        $this->withoutMiddleware(AuthenticateSession::class);
        $person = Person::factory()->create(['locale' => 'en']);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $admin = User::query()->create(['name' => 'Admin', 'email' => 'admin@example.org', 'password' => 'x', 'person_id' => $person->id]);
        $this->actingAs($admin)->withSession(['two_factor_passed' => true]);
        Livewire::test(ViewInvoice::class, ['record' => $credit->getRouteKey()])->assertSee('+'.Invoice::money(2500))->assertSee('sibling discount (child no. 2)');
        $token = ApiToken::issue($admin, 'read', ['finance:read'])['plain'];
        $this->withToken($token)->getJson('/api/v1/invoices/'.$credit->id)->assertOk()->assertJsonPath('data.total', -675)
            ->assertJsonPath('data.lines.1.gross', -350)->assertJsonPath('data.lines.1.discount', -25)->assertJsonPath('data.lines.1.amount', -325)
            ->assertJsonPath('data.lines.1.discount_label', 'sibling discount (child no. 2)');
    }

    public function test_credit_notes_issued_before_keep_their_look(): void
    {
        $this->child('Ann', '2014-01-01');
        $this->child('Ben', '2016-01-01');
        $invoice = $this->balance();
        // As Kasmin made them up to 0.32: the amount after the discount, no discount line.
        $old = $invoice->replicate(['number', 'reference', 'issued_on', 'due_on', 'paid_cents']);
        $old->fill(['type' => 'credit_note', 'status' => 'draft', 'total_cents' => -67500, 'corrects_id' => $invoice->id])->save();
        $old->lines()->create(['description' => 'Balance – Ann Example (Camp cancelled)', 'amount_cents' => -35000, 'sort' => 0]);
        $old->lines()->create(['description' => 'Balance – Ben Example (Camp cancelled)', 'amount_cents' => -32500, 'sort' => 1]);
        app(Invoices::class)->issue($old);
        Settings::set('credit_note_mirror_from', (string) ($old->id + 1)); // as if the update came after it

        $html = $this->html($old);
        $this->assertStringContainsString(Invoice::money(-32500), $html);
        $this->assertStringNotContainsString('<tr class="discount">', $html);
        $this->assertStringNotContainsString(e(__('finance.cancels_invoice')), $html);
        $this->assertStringContainsString('class="stamp"', $html, 'the look it was issued with');

        // A new one mirrors the invoice.
        $html = $this->html(app(Invoices::class)->cancel($invoice, 'Camp cancelled'));
        $this->assertStringContainsString('+'.Invoice::money(2500), $html);
        $this->assertStringNotContainsString('class="stamp"', $html);
    }

    public function test_a_credit_note_of_an_invoice_in_the_old_look_has_the_old_look(): void
    {
        $ben = $this->child('Ben', '2016-01-01');
        // An invoice from before discounts were their own position (0.30): the discount in the line, without a text of its own.
        $old = Invoice::query()->create(['event_id' => $this->event->id, 'installment_key' => 'balance', 'household_id' => $this->household->id, 'payer_id' => $this->guardian->id,
            'payer_name' => 'Alex Example', 'total_cents' => 32500]);
        $old->lines()->create(['participation_id' => $ben->id, 'person_id' => $ben->person_id, 'description' => 'Balance Ben – Sibling discount (2nd child)', 'amount_cents' => 32500,
            'discount_cents' => 2500, 'discount_kind' => 'sibling', 'sort' => 0]);
        app(Invoices::class)->issue($old);

        $credit = app(Invoices::class)->cancel($old, 'Moved away');
        $this->assertTrue($credit->refresh()->showsDiscountsInLine(), 'it looks like the invoice it cancels');
        $html = $this->html($credit);
        $this->assertStringContainsString('<th class="r">'.e(__('finance.discount')).'</th>', $html);
        $this->assertStringContainsString('+'.Invoice::money(2500), $html);
        $this->assertStringContainsString(Invoice::money(-32500), $html);
        $this->assertStringNotContainsString('<tr class="discount">', $html);
    }

    /** The booking of the credit note is the mirror of the booked invoice – and so are the credit note's own lines. */
    public function test_the_booking_of_the_credit_note_stays_the_mirror_of_the_invoice(): void
    {
        app(Periods::class)->create('2027', '2027-01-01', '2027-12-31');
        $this->child('Ann', '2014-01-01');
        $this->child('Ben', '2016-01-01');
        $invoice = $this->balance();
        $this->assertSame(['receivables: +67500', 'event_income: -35000', 'event_income: -35000', 'discounts: +2500'], $this->lines($this->entry($invoice, 'invoice')));

        $credit = app(Invoices::class)->cancel($invoice, 'Camp cancelled');
        $mirror = ['receivables: -67500', 'event_income: +35000', 'event_income: +35000', 'discounts: -2500'];
        $this->assertSame($mirror, $this->lines($this->entry($credit, 'credit_note')));
        $booked = $this->entry($invoice, 'invoice')->lines->values();
        foreach ($this->entry($credit, 'credit_note')->lines->values() as $i => $line) {
            $this->assertSame([$booked[$i]?->debit_cents, $booked[$i]?->credit_cents, $booked[$i]?->cost_center_id, $booked[$i]?->person_id], [$line->credit_cents, $line->debit_cents, $line->cost_center_id, $line->person_id]);
        }

        // Booked from its own lines – as when the invoice it cancels cannot be found –, the credit note gives the same.
        $this->entry($credit, 'credit_note')->lines()->delete();
        $this->entry($credit, 'credit_note')->delete();
        DB::table('invoices')->where('id', $credit->id)->update(['corrects_id' => null]);
        $this->assertSame($mirror, $this->lines((app(DocumentBookings::class)->bookInvoice($credit) ?? $this->fail('not booked'))->load('lines')));
    }

    public function test_corrections_mirror_too_and_the_statistics_count_each_invoice_once(): void
    {
        $this->child('Ann', '2014-01-01');
        $ben = $this->child('Ben', '2016-01-01');
        $carl = $this->child('Carl', '2018-01-01');
        $invoice = $this->balance();
        $this->assertSame(97500, $invoice->total_cents, '350 + 325 + 300');

        // Carl is cancelled: the correction cancels the invoice with a credit note and writes a new one.
        $carl->update(['status' => 'cancelled', 'cancelled_at' => now()]);
        $new = app(Corrections::class)->correct(Event::query()->findOrFail($this->event->id), $invoice, 'Carl cancelled') ?? $this->fail('no new invoice');
        $credit = Invoice::query()->where('corrects_id', $invoice->id)->where('type', 'credit_note')->sole();
        $this->assertSame([['Balance – Ann Example (Carl cancelled)', -35000, 0, null], ['Balance – Ben Example (Carl cancelled)', -35000, 2500, 'sibling discount (child no. 2)'],
            ['Balance – Carl Example (Carl cancelled)', -35000, 5000, 'sibling discount (child no. 3)']], $this->shown($credit));
        $this->assertSame([-97500, 67500], [$credit->total_cents, $new->total_cents]);

        // Statistics: the valid invoice only – not the corrected one, and not the credit note a second time.
        $costs = app(Statistics::class)->costs(Event::query()->findOrFail($this->event->id));
        $this->assertSame([67500, 2500], [$costs['income'], $costs['discounts']]);
        $this->assertSame([2 => ['count' => 1, 'cents' => 2500]], app(Statistics::class)->discounts($this->event)['sibling']);
        // The confirmation of participation counts paid invoices, never credit notes.
        $new->forceFill(['status' => 'paid', 'paid_cents' => $new->total_cents])->save();
        $this->assertSame(32500, ParticipationConfirmation::paidCents($ben));
    }

    public function test_two_cancellations_at_once_give_one_credit_note(): void
    {
        $this->child('Ann', '2014-01-01');
        $invoice = $this->balance();
        $stale = Invoice::query()->findOrFail($invoice->id); // loaded by a second request before the first one cancelled it
        app(Invoices::class)->cancel($invoice, 'Camp cancelled');
        $this->assertSame('cancelled', $invoice->status, 'the caller sees the new status');

        try {
            app(Invoices::class)->cancel($stale, 'Camp cancelled');
            $this->fail('cancelled twice');
        } catch (RuntimeException) {
            $this->assertSame(1, Invoice::query()->where('type', 'credit_note')->count());
        }
    }
}
