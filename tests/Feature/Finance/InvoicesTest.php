<?php

namespace Tests\Feature\Finance;

use App\Filament\Pages\InvoiceSettingsPage;
use App\Filament\Resources\Invoices\Pages\ListInvoices;
use App\Filament\Resources\Invoices\Pages\ViewInvoice;
use App\Models\Event;
use App\Models\Invoice;
use App\Models\OutgoingMail;
use App\Models\Participation;
use App\Models\Payment;
use App\Models\Person;
use App\Models\Role;
use App\Support\Events\ParticipationConfirmation;
use App\Support\Finance\InvoicePdf;
use App\Support\Finance\AmountText;
use App\Support\Finance\Invoices;
use App\Support\Finance\Payments;
use App\Support\Finance\Reminders;
use App\Support\Finance\SiblingDiscounts;
use App\Support\Install\Defaults;
use App\Support\Install\MailTemplateDefaults;
use App\Support\People\Guardianships;
use App\Support\Settings;
use Filament\Http\Middleware\AuthenticateSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

class InvoicesTest extends TestCase
{
    use RefreshDatabase;

    private Event $event;

    private Person $guardian;

    protected function setUp(): void
    {
        parent::setUp();
        app(Defaults::class)->installRoles();
        app(MailTemplateDefaults::class)->install();
        app()->setLocale('en');
        Settings::set('organisation_name', 'Example Camp');
        Settings::set('organisation_iban', 'AT61 1904 3002 3457 3201');
        Settings::set('organisation_bic', 'BKAUATWW');

        $this->event = Event::query()->create([
            'title' => 'Summer camp 2027', 'starts_at' => now()->addMonths(6), 'ends_at' => now()->addMonths(6)->addWeek(), 'status' => 'open',
            'sibling_mode' => 'staggered', 'sibling_amount_cents' => 2000, 'sibling_cap_position' => 3,
        ]);
        $this->event->roles()->create(['role_key' => 'child', 'capacity' => 40, 'price_cents' => 45000, 'counts_as_sibling' => true]);
        $this->event->roles()->create(['role_key' => 'junior_counsellor', 'capacity' => 6, 'price_cents' => 45000, 'role_discount_cents' => 15000, 'counts_as_sibling' => true]);
        $this->event->installments()->create(['key' => 'deposit', 'label' => ['en' => 'Deposit', 'de' => 'Anzahlung'], 'kind' => 'fixed', 'amount_cents' => 10000, 'due_days' => 14, 'discounts_apply' => false]);
        $this->event->installments()->create(['key' => 'balance', 'label' => ['en' => 'Balance', 'de' => 'Restbetrag'], 'kind' => 'rest', 'due_date' => now()->addMonths(4)->toDateString(), 'discounts_apply' => true]);

        $this->guardian = Person::factory()->create(['first_name' => 'Alex', 'last_name' => 'Example', 'birth_date' => '1985-01-01', 'locale' => 'en',
            'street' => 'Main street 1', 'postal_code' => '1010', 'city' => 'Vienna']);
        $this->guardian->contactPoints()->create(['type' => 'email', 'value' => 'alex@example.org', 'is_primary' => true]);
    }

    private function child(string $name, string $birth, string $role = 'child'): Participation
    {
        $child = Person::factory()->create(['first_name' => $name, 'last_name' => 'Example', 'birth_date' => $birth]);
        app(Guardianships::class)->add($child, $this->guardian, 'admin');

        return Participation::query()->create(['event_id' => $this->event->id, 'person_id' => $child->id, 'role_key' => $role, 'status' => 'registered', 'registered_at' => now()]);
    }

    public function test_staggered_sibling_discount_oldest_pays_full_and_cap(): void
    {
        $a = $this->child('Ann', '2014-01-01');
        $b = $this->child('Ben', '2016-01-01');
        $c = $this->child('Cat', '2017-01-01');
        $d = $this->child('Dan', '2018-01-01');
        $result = app(SiblingDiscounts::class)->compute($this->event->load('roles'), collect([$d, $b, $a, $c])->each->load('person'));

        $this->assertSame([0, 2000, 4000, 4000], [$result[$a->id]['discount'], $result[$b->id]['discount'], $result[$c->id]['discount'], $result[$d->id]['discount']]);
    }

    public function test_role_discount_replaces_sibling_discount_but_counts_as_sibling(): void
    {
        $a = $this->child('Ann', '2010-01-01', 'junior_counsellor');
        $b = $this->child('Ben', '2015-01-01');
        $result = app(SiblingDiscounts::class)->compute($this->event->load('roles'), collect([$a, $b])->each->load('person'));

        $this->assertSame(['role', 15000], [$result[$a->id]['kind'], $result[$a->id]['discount']]);
        $this->assertSame(['sibling', 2000, 2], [$result[$b->id]['kind'], $result[$b->id]['discount'], $result[$b->id]['position']]);
    }

    public function test_all_siblings_mode_needs_minimum(): void
    {
        $this->event->update(['sibling_mode' => 'all', 'sibling_amount_cents' => 1500, 'sibling_min_children' => 3]);
        $this->event->refresh();
        $a = $this->child('Ann', '2014-01-01');
        $b = $this->child('Ben', '2016-01-01');
        $two = app(SiblingDiscounts::class)->compute($this->event->load('roles'), collect([$a, $b])->each->load('person'));
        $this->assertSame([0, 0], array_column($two, 'discount'));

        $c = $this->child('Cat', '2017-01-01');
        $three = app(SiblingDiscounts::class)->compute($this->event->load('roles'), collect([$a, $b, $c])->each->load('person'));
        $this->assertSame([1500, 1500, 1500], (array_column($three, 'discount')));
    }

    public function test_invoice_run_deposit_then_balance_with_discounts_only_on_balance(): void
    {
        $this->child('Ann', '2014-01-01');
        $this->child('Ben', '2016-01-01');
        $this->assertSame(1, $this->draftRun('deposit'));
        $this->assertSame(0, $this->draftRun('deposit'), 'run is idempotent');
        $deposit = Invoice::query()->where('installment_key', 'deposit')->firstOrFail();
        $this->assertSame(20000, $deposit->total_cents);
        $this->assertSame($this->guardian->id, $deposit->payer_id);
        $this->assertSame(['Alex Example', "Main street 1\n1010 Vienna"], [$deposit->payer_name, $deposit->payer_address], 'the address of the paying legal guardian (R2)');

        $this->draftRun('balance');
        $balance = Invoice::query()->where('installment_key', 'balance')->firstOrFail();
        // 2 × (450 − 100) − 20 sibling discount
        $this->assertSame(68000, $balance->total_cents);
        $this->assertSame([35000, 33000], $balance->lines->pluck('amount_cents')->all());
    }

    public function test_a_discount_is_its_own_position_on_the_invoice(): void
    {
        $this->child('Ann', '2014-01-01');
        $ben = $this->child('Ben', '2016-01-01');
        $this->draftRun('balance');
        $balance = Invoice::query()->where('installment_key', 'balance')->with('lines')->firstOrFail();
        $line = $balance->lines->firstWhere('participation_id', $ben->id);
        $this->assertNotNull($line);
        // The line says what is charged; the discount has its own text, kind and position.
        $this->assertStringNotContainsString('discount', strtolower($line->description));
        $this->assertSame([35000, 33000, 2000, 'sibling', 2], [$line->grossCents(), $line->amount_cents, $line->discount_cents, $line->discount_kind, $line->discount_position]);
        $this->assertSame(trans('finance.discount_sibling', ['position' => 2]), $line->discount_label);
        $this->assertTrue($line->hasOwnDiscountLine());

        $html = app(InvoicePdf::class)->html($balance);
        $this->assertStringContainsString('<tr class="discount">', $html);
        $this->assertStringContainsString(e((string) $line->discount_label), $html);
        $this->assertStringContainsString('−'.Invoice::money(2000), $html);
        $this->assertStringContainsString(Invoice::money(35000), $html);

        // Lines of invoices made before keep their old look: discount in the same line.
        $old = $balance->replicate(['number', 'reference']);
        $old->save();
        $old->lines()->create(['description' => 'Balance Ben – Sibling discount (2nd child)', 'amount_cents' => 33000, 'discount_cents' => 2000, 'discount_kind' => 'sibling', 'sort' => 0]);
        $html = app(InvoicePdf::class)->html($old->refresh()->load('lines'));
        $this->assertStringNotContainsString('<tr class="discount">', $html);
        $this->assertStringContainsString(e(__('finance.discount')), $html);

        // Also without any discount: every invoice made before the update keeps the column it was issued with.
        $plain = $balance->replicate(['number', 'reference']);
        $plain->save();
        $plain->lines()->create(['description' => 'Balance Ann', 'amount_cents' => 35000, 'discount_cents' => 0, 'sort' => 0]);
        $render = fn () => app(InvoicePdf::class)->html($plain->refresh()->load('lines'));
        $this->assertStringNotContainsString('<th class="r">'.e(__('finance.discount')).'</th>', $render());
        Settings::set('invoice_discount_lines_from', (string) ($plain->id + 1)); // as if the update came after it
        $this->assertStringContainsString('<th class="r">'.e(__('finance.discount')).'</th>', $render());
    }

    public function test_the_confirmation_of_participation_counts_what_was_paid_after_the_discount(): void
    {
        $this->child('Ann', '2014-01-01');
        $ben = $this->child('Ben', '2016-01-01');
        $this->draftRun('balance');
        $balance = Invoice::query()->where('installment_key', 'balance')->firstOrFail();
        $balance->forceFill(['status' => 'paid', 'paid_cents' => $balance->total_cents])->save();
        // 330 were paid for Ben (350 minus 20 sibling discount); the discount was subtracted twice before.
        $this->assertSame(33000, ParticipationConfirmation::paidCents($ben));
    }

    public function test_an_invoiced_instalment_cannot_be_deleted(): void
    {
        $this->child('Ann', '2014-01-01');
        $this->draftRun('deposit');
        $this->expectException(\RuntimeException::class);
        $this->event->installments()->where('key', 'deposit')->firstOrFail()->delete();
    }

    public function test_issue_assigns_number_and_valid_rf_reference(): void
    {
        $this->child('Ann', '2014-01-01');
        Settings::set('invoice_next_number', '516');
        app(Invoices::class);
        $invoice = $this->issuedDeposit();

        $this->assertSame('R516', $invoice->number);
        $this->assertSame('issued', $invoice->status);
        $this->assertTrue(self::validRf((string) $invoice->reference), (string) $invoice->reference);
        $this->assertSame('RF18539007547034', Invoices::creditorReference('539007547034'), 'ISO 11649 example');
        $this->assertSame('517', Settings::get('invoice_next_number'));
    }

    public function test_pdf_and_epc_payload(): void
    {
        $this->child('Ann', '2014-01-01');
        app(Invoices::class);
        $invoice = $this->issuedDeposit();

        $payload = (string) InvoicePdf::epcPayload($invoice);
        $lines = explode("\n", $payload);
        $this->assertSame(['BCD', '002', '1', 'SCT', 'BKAUATWW', 'Example Camp', 'AT611904300234573201', 'EUR100.00'], array_slice($lines, 0, 8));
        $this->assertSame($invoice->reference, $lines[9]);

        $pdf = app(InvoicePdf::class)->render($invoice);
        // Found by sending the mails of two camp years for real: the whole font was embedded, 880 KB per invoice.
        $this->assertLessThan(150 * 1024, strlen($pdf), 'an invoice PDF stays small');
        $this->assertStringStartsWith('%PDF', $pdf);
        $this->assertSame('Invoice-'.$invoice->number.'.pdf', app(InvoicePdf::class)->fileName($invoice));
    }

    public function test_send_queues_invoice_mail_with_pdf(): void
    {
        $this->child('Ann', '2014-01-01');
        $invoices = app(Invoices::class);
        $invoice = $this->issuedDeposit();

        $this->assertTrue($invoices->send($invoice));
        $mail = OutgoingMail::query()->latest('id')->firstOrFail();
        $this->assertSame('alex@example.org', $mail->to_address);
        $this->assertStringContainsString($invoice->number.'', $mail->subject);
        $this->assertStringContainsString((string) $invoice->reference, $mail->html);
        $this->assertEquals([['invoice_id' => $invoice->id, 'paid' => false]], $mail->attachments); // MySQL sorts JSON keys
    }

    /** Follow-up N1 (175B): a line of the bank file with an ambiguous amount (0.125) is counted and not imported; 1.234 is a thousand. */
    public function test_n1_bank_import_refuses_ambiguous_amounts(): void
    {
        $csv = tempnam(sys_get_temp_dir(), 'bank');
        file_put_contents($csv, "Date;Amount;Text;Name;IBAN\n"
            .now()->format('d.m.Y').";0.125;ambiguous;Someone;\n"
            .now()->format('d.m.Y').";1.234;a thousand;Someone;\n"
            .now()->format('d.m.Y').";12,5;twelve fifty;Someone;\n");
        $result = app(Payments::class)->import($csv, 'bank.csv', ['date' => 0, 'amount' => 1, 'reference' => 2, 'name' => 3, 'iban' => 4]);
        $this->assertSame([2, 1], [$result['imported'], $result['ambiguous']], 'the heading is no number and not counted');
        $this->assertEqualsCanonicalizing([123400, 1250], Payment::query()->pluck('amount_cents')->all());
    }

    /** N1 (175B): the one reading of typed amounts. */
    public function test_n1_amount_text(): void
    {
        $cases = ['1234' => 123400, '1.234,5' => 123450, '1,234.50' => 123450, '-20' => -2000, '+12,50' => 1250, '250,00 €' => 25000, '1.234' => 123400,
            '12,345' => 1234500, '1.234.567' => 123456700, '12.' => 1200, '0.125' => null, ',125' => null, '0,500' => null, '00.125' => null, '1.2345' => null,
            '1.234,567' => null, '1,234.567' => null, 'abc' => null, '' => null, '1.2.3' => null];
        foreach ($cases as $text => $cents) {
            $this->assertSame($cents, AmountText::cents((string) $text), 'text '.$text);
        }
        $this->assertTrue(AmountText::looksLikeNumber('0.125'));
        $this->assertFalse(AmountText::looksLikeNumber('Amount'));
    }

    public function test_bank_import_matches_by_reference_and_confirms_payment(): void
    {
        $this->child('Ann', '2014-01-01');
        app(Invoices::class);
        $invoice = $this->issuedDeposit();

        $csv = tempnam(sys_get_temp_dir(), 'bank');
        file_put_contents($csv, "Date;Amount;Text;Name;IBAN\n"
            .now()->format('d.m.Y').";100,00;Payment {$invoice->reference} thanks;Alex Example;AT02 2011 1000 0000 1234\n"
            .now()->format('d.m.Y').";-30,00;Bank fee;;\n"
            .now()->format('d.m.Y').";55,00;something else;Someone;\n");
        $mapping = ['date' => 0, 'amount' => 1, 'reference' => 2, 'name' => 3, 'iban' => 4];
        $result = app(Payments::class)->import($csv, 'bank.csv', $mapping);

        $this->assertSame(['imported' => 2, 'matched' => 1, 'suggested' => 0, 'duplicates' => 0, 'outgoing' => 1, 'outgoing_matched' => 0, 'remaining' => 0, 'ambiguous' => 0], $result, 'the fee goes to the outgoing payments (0.33)');
        $this->assertSame('paid', $invoice->fresh()?->status);
        $confirmation = OutgoingMail::query()->where('subject', 'like', 'Payment received%')->firstOrFail();
        $this->assertEquals([['invoice_id' => $invoice->id, 'paid' => true]], $confirmation->attachments); // MySQL sorts JSON keys

        $again = app(Payments::class)->import($csv, 'bank.csv', $mapping);
        $this->assertSame(3, $again['duplicates']);
        unlink($csv);
    }

    public function test_partial_payment_and_suggestion_by_amount_and_name(): void
    {
        $this->child('Ann', '2014-01-01');
        app(Invoices::class);
        $invoice = $this->issuedDeposit();

        app(Payments::class)->record($invoice, 4000, Carbon::now());
        $this->assertSame(['partially_paid', 6000], [$invoice->fresh()?->status, $invoice->fresh()?->openCents()]);

        $csv = tempnam(sys_get_temp_dir(), 'bank');
        file_put_contents($csv, "Date;Amount;Text;Name\n".now()->format('d.m.Y').";60,00;camp;EXAMPLE ALEX\n");
        $result = app(Payments::class)->import($csv, 'bank.csv', ['date' => 0, 'amount' => 1, 'reference' => 2, 'name' => 3]);
        $this->assertSame(1, $result['suggested']);
        unlink($csv);
    }

    public function test_cancel_creates_credit_note(): void
    {
        $this->child('Ann', '2014-01-01');
        $invoices = app(Invoices::class);
        $invoice = $this->issuedDeposit();

        $credit = $invoices->cancel($invoice, 'cancelled registration');
        $this->assertSame(['credit_note', -10000, $invoice->id], [$credit->type, $credit->total_cents, $credit->corrects_id]);
        $this->assertNotSame($invoice->number, $credit->number);
        $this->assertSame('cancelled', $invoice->fresh()?->status);
    }

    public function test_reminders_before_due_and_overdue_are_sent_once(): void
    {
        $this->child('Ann', '2014-01-01');
        app(Invoices::class);
        $invoice = $this->issuedDeposit();
        $reminders = app(Reminders::class);

        $this->assertSame(0, $reminders->run(), 'nothing due yet');
        $this->travel(12)->days();
        $this->assertSame(1, $reminders->run());
        $this->assertSame(0, $reminders->run(), 'only once');
        $this->assertSame(1, OutgoingMail::query()->where('subject', 'like', 'Friendly reminder%')->count());

        $this->travel(10)->days(); // 8 days overdue
        $this->assertSame(1, $reminders->run());
        $this->assertSame(1, OutgoingMail::query()->where('subject', 'like', 'Payment reminder%')->count());

        app(Payments::class)->record($invoice->fresh() ?? $invoice, 10000, Carbon::now());
        $this->travel(20)->days();
        $this->assertSame(0, $reminders->run(), 'paid invoices get no reminders');
    }

    public function test_admin_pages_respect_finance_roles(): void
    {
        $this->child('Ann', '2014-01-01');
        $invoice = $this->issuedDeposit();
        $this->withoutMiddleware(AuthenticateSession::class);
        $make = function (string $role): Person {
            $person = Person::factory()->create();
            $person->roleAssignments()->create(['role_id' => Role::query()->where('key', $role)->value('id')]);

            return self::loginAddress($person->id, $role.'@example.org');
        };
        $treasurer = $make('treasurer');
        $leader = $make('camp_leader');

        foreach (['/admin/invoices', '/admin/invoices/'.$invoice->id, '/admin/payments', '/admin/settings/invoices', '/admin/events/'.$this->event->id.'/edit'] as $page) {
            $this->actingAs($treasurer)->withSession(['two_factor_passed' => true])->get($page)->assertOk();
        }
        $this->actingAs($treasurer)->withSession(['two_factor_passed' => true])->get('/admin/invoices/'.$invoice->id.'/pdf')
            ->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->actingAs($leader)->withSession(['two_factor_passed' => true])->get('/admin/invoices')->assertForbidden();
        $this->actingAs($leader)->withSession(['two_factor_passed' => true])->get('/admin/invoices/'.$invoice->id.'/pdf')->assertForbidden();
    }

    public function test_invoice_run_issue_payment_and_settings_through_the_admin_interface(): void
    {
        $this->child('Ann', '2014-01-01');
        $person = Person::factory()->create();
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'treasurer')->value('id')]);
        $this->actingAs(self::loginAddress($person->id, 't@example.org'));
        $deposit = $this->event->installments()->where('key', 'deposit')->firstOrFail();

        Livewire::test(ListInvoices::class)->callAction('run', data: ['event_id' => $this->event->id, 'installment_id' => $deposit->id])->assertHasNoActionErrors();
        $invoice = Invoice::query()->firstOrFail();
        $this->assertSame('draft', $invoice->status);

        Livewire::test(ViewInvoice::class, ['record' => $invoice->id])->callAction('issue')->assertHasNoActionErrors();
        $this->assertSame('issued', $invoice->fresh()?->status);
        $this->assertSame(1, OutgoingMail::query()->where('subject', 'like', 'Invoice%')->count());

        Livewire::test(ViewInvoice::class, ['record' => $invoice->id])->callAction('payment', data: ['amount' => '100.00', 'paid_on' => now()->toDateString(), 'method' => 'cash'])->assertHasNoActionErrors();
        $this->assertSame('paid', Invoice::query()->findOrFail($invoice->id)->status);

        Livewire::test(InvoiceSettingsPage::class)->fillForm(['organisation_iban' => 'AT00 1234'])->call('save')->assertHasFormErrors(['organisation_iban']);
        Livewire::test(InvoiceSettingsPage::class)->fillForm(['organisation_iban' => 'de89 3704 0044 0532 0130 00', 'invoice_number_format' => '{year}-{number}'])->call('save')->assertHasNoFormErrors();
        $this->assertSame('DE89370400440532013000', Settings::get('organisation_iban'));
    }

    public function test_portal_shows_own_invoices_only(): void
    {
        $ann = $this->child('Ann', '2014-01-01');
        $invoice = $this->issuedDeposit();
        $this->assertSame($this->guardian->id, $invoice->payer_id);
        // Ann gets another legal guardian afterwards (P38, by the administration): the issued invoice stays with its payer.
        $robin = Person::factory()->create(['first_name' => 'Robin', 'last_name' => 'Example', 'birth_date' => '1984-01-01', 'locale' => 'en']);
        app(Guardianships::class)->change(Person::query()->findOrFail($ann->person_id), $robin, 'admin');
        $this->assertSame($this->guardian->id, $invoice->refresh()->payer_id);
        $user = self::loginAddress($this->guardian->id, 'alex@example.org');
        $other = self::loginAddress(Person::factory()->create()->id, 'other@example.org');
        $coGuardian = self::loginAddress($robin->id, 'robin@example.org');

        // English dates are written day first, not in the ambiguous American order.
        $this->assertSame('08/12/2026', Carbon::parse('2026-12-08')->isoFormat('L'));
        $this->actingAs($user)->get('/portal')->assertOk()->assertSee((string) $invoice->number)->assertSee((string) $invoice->due_on?->isoFormat('LL'))->assertSee((string) $invoice->reference);
        $this->actingAs($user)->get('/portal/invoices/'.$invoice->id.'.pdf')->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->actingAs($other)->get('/portal/invoices/'.$invoice->id.'.pdf')->assertNotFound();
        $this->actingAs($other)->get('/portal')->assertDontSee((string) $invoice->reference);
        $this->actingAs($coGuardian)->get('/portal')->assertOk()->assertDontSee((string) $invoice->reference);
        $this->actingAs($coGuardian)->get('/portal/invoices/'.$invoice->id.'.pdf')->assertNotFound();
    }

    private function draftRun(string $installment): int
    {
        $event = $this->event->fresh(['roles', 'installments']) ?? $this->event;

        return app(Invoices::class)->draftRun($event, $event->installments->firstWhere('key', $installment) ?? throw new \RuntimeException('no instalment'));
    }

    private function issuedDeposit(): Invoice
    {
        $this->draftRun('deposit');

        return app(Invoices::class)->issue(Invoice::query()->firstOrFail());
    }

    private static function validRf(string $rf): bool
    {
        $s = substr($rf, 4).substr($rf, 0, 4);
        $n = '';
        foreach (str_split($s) as $ch) {
            $n .= ctype_alpha($ch) ? (string) (ord($ch) - 55) : $ch;
        }

        return bcmod($n, '97') === '1';
    }
}
