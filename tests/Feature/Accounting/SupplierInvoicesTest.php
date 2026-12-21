<?php

namespace Tests\Feature\Accounting;

use App\Models\Account;
use App\Models\AuditEvent;
use App\Models\CostCenter;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\Organisation;
use App\Models\Period;
use App\Models\Person;
use App\Models\Role;
use App\Models\SupplierInvoice;
use App\Models\SupplierPayment;
use App\Support\Accounting\AccountingException;
use App\Support\Accounting\Balances;
use App\Support\Accounting\Periods;
use App\Support\Accounting\Reports;
use App\Support\Accounting\SepaCreditTransfer;
use App\Support\Accounting\SupplierInvoices;
use App\Support\Finance\Organisations;
use App\Support\Install\Defaults;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Supplier invoices (0.33): booked as expense against the payables of the supplier, paid in parts or with a SEPA file,
 * reversed when a payment did not happen, the rest cancelled (credit note, cash discount); open items per supplier.
 */
class SupplierInvoicesTest extends TestCase
{
    use RefreshDatabase;

    private SupplierInvoices $invoices;

    private Person $treasurer;

    private CostCenter $camp;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-06-30 10:00');
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        Settings::set('organisation_name', 'Example camp');
        Settings::set('organisation_iban', 'AT611904300234573201');
        Settings::set('organisation_bic', 'BKAUATWW');
        app(Periods::class)->create('2027', '2027-01-01', '2027-12-31');
        $this->invoices = app(SupplierInvoices::class);
        $this->camp = CostCenter::query()->create(['name' => 'Summer camp', 'carries' => true]);
        $person = Person::factory()->create(['first_name' => 'Toni', 'last_name' => 'Teller']);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'treasurer')->value('id')]);
        $this->treasurer = self::loginAddress($person->id, 'toni@example.org');
    }

    private function supplier(string $name, ?string $iban = null, ?string $customer = null): Organisation
    {
        return app(Organisations::class)->create(['is_supplier' => true, 'name' => $name, 'iban' => $iban, 'customer_number' => $customer, 'address' => "Main road 1\n1234 Hilltown"]);
    }

    /** @param  array<string, mixed>  $data */
    private function enter(Organisation $supplier, string $number, int $cents, string $date, array $data = []): SupplierInvoice
    {
        return $this->invoices->enter($supplier, $data + [
            'number' => $number, 'issued_on' => $date, 'amount_cents' => $cents, 'text' => 'Accommodation summer camp',
            'account_id' => $this->account('Accommodation')->id, 'cost_center_id' => $this->camp->id,
        ], $this->treasurer);
    }

    private function account(string $name): Account
    {
        return Account::query()->where('name', $name)->firstOrFail();
    }

    private function balance(string $account, string $day = '2027-12-31', ?int $center = null): int
    {
        $model = Account::query()->where('system_key', $account)->first() ?? $this->account($account);

        return app(Balances::class)->account($model, $day, $center);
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

    /**
     * The values at an XPath of a SEPA file (namespace prefix p).
     *
     * @return \Closure(string): list<string>
     */
    private function sepa(string $xml): \Closure
    {
        $doc = simplexml_load_string($xml);
        $this->assertNotFalse($doc);
        $doc->registerXPathNamespace('p', SepaCreditTransfer::NAMESPACE);

        return fn (string $path): array => array_map(strval(...), array_values($doc->xpath($path) ?: []));
    }

    public function test_the_example_of_the_documentation(): void
    {
        $lodge = $this->supplier('Hillside Lodge', 'AT48 3200 0000 1234 5864');
        $coaches = $this->supplier('Rapid Coaches', 'DE89370400440532013000');
        $bank = Account::system('bank');

        // Invoice 2027-118 over 2,400.00, due on 2 April: a deposit of 1,000.00 with a SEPA file, the rest later.
        $house = $this->enter($lodge, '2027-118', 240000, '2027-03-03', ['due_on' => '2027-04-02']);
        $entry = JournalEntry::query()->where('kind', 'supplier_invoice')->sole();
        $this->assertSame(['2027-03-03', '2027-118'], [$entry->date->toDateString(), $entry->receipt]);
        $this->assertSame('Supplier invoice 2027-118 – Hillside Lodge: Accommodation summer camp', $entry->text);
        $this->assertSame(240000, $this->balance('Accommodation', '2027-03-03', $this->camp->id));
        $this->assertSame(-240000, $this->balance('supplier_payables', '2027-03-03'));
        $this->assertSame([$lodge->id], JournalLine::query()->where('account_id', Account::system('supplier_payables')->id)->pluck('supplier_id')->all());

        $deposit = $this->invoices->pay([$house], $bank, '2027-03-10', true, $this->treasurer, 100000);
        $this->assertNotNull($deposit['sepa']);
        $this->assertSame(['partially_paid', 100000, 140000], [$house->refresh()->status, $house->paid_cents, $house->openCents()]);
        $this->invoices->pay([$house], $bank, '2027-03-28', false, $this->treasurer);
        $this->assertSame(['paid', 0], [$house->refresh()->status, $house->openCents()]);

        // Invoice B-77 over 980.00 with 2 % cash discount: 960.40 paid, the 19.60 cancelled.
        $bus = $this->enter($coaches, 'B-77', 98000, '2027-06-15', ['account_id' => $this->account('Travel')->id, 'text' => 'Bus to the camp', 'due_on' => '2027-06-29']);
        $this->invoices->pay([$bus], $bank, '2027-06-20', true, $this->treasurer, 96040);
        $this->invoices->cancel($bus, '2027-06-20', '2 % cash discount', $this->treasurer);
        $this->assertSame(['paid', 96040, 1960, 0], [$bus->refresh()->status, $bus->paid_cents, $bus->cancelled_cents, $bus->openCents()]);

        $this->assertSame(0, $this->balance('supplier_payables'));
        $this->assertSame(240000, $this->balance('Accommodation', '2027-12-31', $this->camp->id));
        $this->assertSame(96040, $this->balance('Travel', '2027-12-31', $this->camp->id));
        $this->assertSame(-336040, $this->balance('bank'));
        $this->assertSame(['supplier_cancel', 'supplier_invoice', 'supplier_invoice', 'supplier_payment', 'supplier_payment', 'supplier_payment'],
            JournalEntry::query()->orderBy('kind')->pluck('kind')->all());

        // On 20 March the lodge was still owed 1,400.00.
        $open = app(Reports::class)->openItems(Carbon::parse('2027-03-20'));
        $this->assertContains(['Payables to suppliers', 'Hillside Lodge', '1.400,00 €'], $open->rows);
        $this->assertSame('Person, organisation or supplier', $open->headers[1]);
        $payables = app(Reports::class)->payables(Carbon::parse('2027-04-05'))->rows;
        $this->assertSame([['Total open', '', '', '', '', '', '0,00 €', '']], $payables, 'paid on 28 March');
        $payables = app(Reports::class)->payables(Carbon::parse('2027-03-20'))->rows;
        $this->assertSame(['Hillside Lodge', '2027-118', '03/03/2027', '02/04/2027', '2.400,00 €', '1.000,00 €', '1.400,00 €', ''], $payables[0]);
        $this->assertSame('1.400,00 €', $payables[1][6]);
    }

    public function test_an_invoice_needs_the_accounting_a_number_once_and_sensible_dates(): void
    {
        $lodge = $this->supplier('Hillside Lodge');
        $this->enter($lodge, 'R-15', 5000, '2027-05-01');
        $this->refused(fn () => $this->enter($lodge, 'r-15', 5000, '2027-05-02'), 'has already been entered');
        $this->refused(fn () => $this->enter($lodge, ' ', 5000, '2027-05-02'), 'number of the invoice');
        $this->refused(fn () => $this->enter($lodge, 'R-16', 5000, '2027-07-01'), 'cannot be in the future');
        $this->refused(fn () => $this->enter($lodge, 'R-16', 5000, '2027-05-02', ['due_on' => '2027-05-01']), 'before the invoice date');
        $this->refused(fn () => $this->enter($lodge, 'R-16', 0, '2027-05-02'), 'more than 0');
        $this->refused(fn () => $this->enter($lodge, 'R-16', 5000, '2027-05-02', ['text' => '']), 'what the invoice is for');
        $this->refused(fn () => $this->enter($lodge, 'R-16', 5000, '2027-05-02', ['account_id' => Account::system('bank')->id]), 'expense account');
        $this->assertSame('2027-05-02', $this->enter($lodge, 'R-17', 5000, '2027-05-02')->due_on?->toDateString(), 'without a due date it is due at once');

        // Another supplier may use the same number; a cancelled invoice can be entered again (corrected).
        $this->enter($this->supplier('Rapid Coaches'), 'R-15', 7000, '2027-05-01');
        $wrong = SupplierInvoice::query()->where('number', 'R-15')->where('supplier_id', $lodge->id)->sole();
        $this->invoices->cancel($wrong, '2027-05-03', 'Wrong amount', $this->treasurer);
        $this->assertSame('cancelled', $wrong->refresh()->status);
        $this->assertSame(5500, $this->enter($lodge, 'R-15', 5500, '2027-05-01')->amount_cents);

        app(Organisations::class)->update($lodge, ['active' => false]);
        $this->refused(fn () => $this->enter($lodge->refresh(), 'R-18', 5000, '2027-05-02'), 'switched off');

        // Without a period the accounting has not started.
        DB::table('periods')->delete();
        $this->refused(fn () => $this->enter($this->supplier('Shop'), 'X1', 5000, '2027-05-02'), 'has not started');
    }

    public function test_a_sepa_file_has_one_transfer_per_invoice_needs_the_iban_and_copies_it(): void
    {
        $lodge = $this->supplier('Hillside Lodge', 'AT48 3200 0000 1234 5864', 'K-4711');
        $shop = $this->supplier('Müller & Söhne', 'DE89370400440532013000');
        $a = $this->enter($lodge, '2027-118', 240000, '2027-06-01');
        $b = $this->enter($lodge, '2027-131', 18050, '2027-06-02');
        $c = $this->enter($shop, 'M-9', 4999, '2027-06-03', ['account_id' => $this->account('Material')->id, 'text' => 'Paint']);
        $noIban = $this->enter($this->supplier('Cash only'), '1', 1000, '2027-06-03');
        $this->refused(fn () => $this->invoices->pay([$a, $noIban], Account::system('bank'), '2027-07-01'), 'No valid IBAN for: Cash only');
        $this->assertSame(0, SupplierPayment::query()->count());

        $result = $this->invoices->pay([$a, $b, $c], Account::system('bank'), '2027-07-01', true, $this->treasurer);
        $sepa = $this->sepa((string) $result['sepa']);
        $this->assertSame(['3'], $sepa('//p:GrpHdr/p:NbOfTxs'));
        $this->assertSame(['2630.49'], $sepa('//p:GrpHdr/p:CtrlSum'));
        $this->assertSame(['2027-07-01'], $sepa('//p:ReqdExctnDt/p:Dt'));
        $this->assertSame(['AT611904300234573201'], $sepa('//p:DbtrAcct/p:Id/p:IBAN'));
        $this->assertSame(['AT483200000012345864', 'AT483200000012345864', 'DE89370400440532013000'], $sepa('//p:CdtTrfTxInf/p:CdtrAcct/p:Id/p:IBAN'));
        $this->assertSame(['Invoice 2027-118, customer no. K-4711', 'Invoice 2027-131, customer no. K-4711', 'Invoice M-9'], $sepa('//p:CdtTrfTxInf/p:RmtInf/p:Ustrd'));
        $this->assertSame('Mueller + Soehne', $sepa('//p:CdtTrfTxInf/p:Cdtr/p:Nm')[2]);
        $ids = array_map(fn (SupplierPayment $p) => 'KASMIN-S'.$p->id, $result['payments']);
        $this->assertSame($ids, $sepa('//p:CdtTrfTxInf/p:PmtId/p:EndToEndId'));
        $this->assertSame(['sepa', 'AT483200000012345864'], [$result['payments'][0]->method, $result['payments'][0]->iban]);
        $this->assertSame(3, JournalEntry::query()->where('kind', 'supplier_payment')->count(), 'one booking per invoice');

        // Two invoices of the same supplier: still one transfer each, never their sum.
        $d = $this->enter($lodge, '2027-140', 1000, '2027-06-10');
        $e = $this->enter($lodge, '2027-141', 2000, '2027-06-11');
        $sepa = $this->sepa((string) $this->invoices->pay([$d, $e], Account::system('bank'), '2027-06-30', true)['sepa']);
        $this->assertSame(['2'], $sepa('//p:GrpHdr/p:NbOfTxs'));
        $this->assertSame(['10.00', '20.00'], $sepa('//p:CdtTrfTxInf/p:Amt/p:InstdAmt'));
        $this->assertSame(['Invoice 2027-140, customer no. K-4711', 'Invoice 2027-141, customer no. K-4711'], $sepa('//p:Ustrd'));

        // Cash and a transfer elsewhere need no IBAN and give no file.
        $cash = $this->invoices->pay([$noIban], Account::system('cash'), '2027-06-30', true);
        $this->assertSame([null, 'cash'], [$cash['sepa'], $cash['payments'][0]->method]);
        $this->assertSame(-1000, $this->balance('cash'));
    }

    public function test_payments_are_refused_when_too_much_twice_or_before_the_invoice(): void
    {
        $lodge = $this->supplier('Hillside Lodge', 'AT483200000012345864');
        $house = $this->enter($lodge, '2027-118', 240000, '2027-06-01');
        $other = $this->enter($lodge, '2027-119', 1000, '2027-06-01');
        $bank = Account::system('bank');
        $this->refused(fn () => $this->invoices->pay([$house], $bank, '2027-06-02', false, null, 240001), 'at most what is still open (2.400,00 €)');
        $this->refused(fn () => $this->invoices->pay([$house, $other], $bank, '2027-06-02', false, null, 1000), 'at most what is still open');
        $this->refused(fn () => $this->invoices->pay([$house], $bank, '2027-05-31'), 'cannot be dated before its invoice');
        $this->refused(fn () => $this->invoices->pay([], $bank, '2027-06-02'), 'at least one');
        $this->refused(fn () => $this->invoices->pay([$house], $this->account('Food'), '2027-06-02'), 'bank or cash account');

        // Two people pay the same invoice at once: the second one finds it paid (the rows are locked and read again).
        $stale = SupplierInvoice::query()->findOrFail($house->id);
        $this->invoices->pay([$house], $bank, '2027-06-02', false);
        $this->refused(fn () => $this->invoices->pay([$stale], $bank, '2027-06-02', false), 'Invoice 2027-118 is paid');
        $this->assertSame(1, SupplierPayment::query()->where('supplier_invoice_id', $house->id)->count());
        $this->assertSame(-240000, $this->balance('bank'));
    }

    public function test_a_payment_that_did_not_happen_is_reversed_and_a_cancellation_is_final(): void
    {
        $lodge = $this->supplier('Hillside Lodge', 'AT483200000012345864');
        $house = $this->enter($lodge, '2027-118', 240000, '2027-06-01');
        $paid = $this->invoices->pay([$house], Account::system('bank'), '2027-06-05', true)['payments'][0];
        $this->refused(fn () => $this->invoices->reversePayment($paid, ' '), 'reason');
        $this->invoices->reversePayment($paid, 'SEPA file never uploaded', $this->treasurer);
        $this->assertSame(['open', 0, '2027-06-05'], [$house->refresh()->status, $house->paid_cents, $paid->refresh()->reversed_on?->toDateString()]);
        $reversal = JournalEntry::query()->whereNotNull('reverses_id')->sole();
        $this->assertSame(['supplier_payment', '2027-06-05'], [$reversal->kind, $reversal->date->toDateString()]);
        $this->assertSame(0, $this->balance('bank'));
        $this->assertSame(-240000, $this->balance('supplier_payables'));
        $this->assertSame($lodge->id, $reversal->lines()->where('account_id', Account::system('supplier_payables')->id)->value('supplier_id'));
        $this->refused(fn () => $this->invoices->reversePayment($paid, 'again'), 'already been reversed');

        // Paid in part, the rest cancelled (credit note of the supplier): the invoice is settled; that is final.
        $part = $this->invoices->pay([$house], Account::system('bank'), '2027-06-20', false, null, 200000)['payments'][0];
        $this->refused(fn () => $this->invoices->cancel($house, '2027-05-31', 'Credit note'), 'before the invoice');
        $this->invoices->cancel($house, '2027-06-21', 'Credit note for one room less');
        $this->assertSame(['paid', 40000], [$house->refresh()->status, $house->cancelled_cents]);
        $this->assertSame(200000, $this->balance('Accommodation'));
        $this->assertSame(0, $this->balance('supplier_payables'));
        $this->refused(fn () => $this->invoices->cancel($house, '2027-06-22', 'again'), 'Nothing of this invoice is open');
        $this->refused(fn () => $this->invoices->reversePayment($part, 'oops'), 'final');

        // The reversal of a payment of a closed period is dated today.
        $year = Period::query()->sole();
        $next = app(Periods::class)->create('2028', '2028-01-01', '2028-12-31');
        $late = $this->enter($lodge, '2027-200', 5000, '2027-06-25');
        $payment = $this->invoices->pay([$late], Account::system('bank'), '2027-06-26', false)['payments'][0];
        $year->forceFill(['status' => 'closed'])->save();
        $this->travelTo('2028-01-10 09:00');
        $this->invoices->reversePayment($payment, 'Bank refused the transfer');
        $this->assertSame('2028-01-10', $payment->refresh()->reversed_on?->toDateString());
        $this->assertSame($next->id, Period::of('2028-01-10')?->id);
    }

    public function test_invoices_before_the_first_period_are_not_booked_but_their_payments_are(): void
    {
        $lodge = $this->supplier('Hillside Lodge', 'AT483200000012345864');
        $old = $this->enter($lodge, '2026-900', 30000, '2026-12-20');
        $this->assertSame(0, JournalEntry::query()->count(), 'its expense belongs to the time before the accounting');
        $this->invoices->pay([$old], Account::system('bank'), '2027-01-08', false);
        $this->assertSame(30000, $this->balance('supplier_payables'), 'the payment is booked; the payable belongs into the opening booking');

        // The accounting starts earlier: the invoice is booked now.
        app(Periods::class)->create('2026', '2026-01-01', '2026-12-31');
        $this->assertSame(1, JournalEntry::query()->where('kind', 'supplier_invoice')->count());
        $this->assertSame(0, $this->balance('supplier_payables'));
        $this->assertSame(30000, $this->balance('Accommodation', '2026-12-31'));
        $this->assertSame(0, app(SupplierInvoices::class)->backfill(Carbon::parse('2026-01-01')), 'booked once');
    }

    public function test_the_iban_is_encrypted_masked_and_never_in_the_audit_log(): void
    {
        $lodge = $this->supplier('Hillside Lodge', 'at48 3200 0000 1234 5864');
        $this->assertSame('AT483200000012345864', $lodge->refresh()->iban);
        $this->assertSame('AT** **** **** **** 5864', $lodge->maskedIban());
        $this->assertDoesNotMatchRegularExpression('/3200 ?0000 ?1234 ?5864/', (string) DB::table('organisations')->value('iban'), 'stored encrypted');
        $this->assertArrayNotHasKey('iban', $lodge->toArray());
        $house = $this->enter($lodge, '2027-118', 240000, '2027-06-01');
        $this->invoices->pay([$house], Account::system('bank'), '2027-06-05', true);
        $this->assertDoesNotMatchRegularExpression('/3200 ?0000 ?1234 ?5864/', (string) DB::table('supplier_payments')->value('iban'));
        $this->assertDoesNotMatchRegularExpression('/3200 ?0000 ?1234 ?5864/', AuditEvent::query()->get()->map(fn (AuditEvent $e) => json_encode($e->changes).json_encode($e->meta))->implode(' '));
        $this->refused(fn () => app(Organisations::class)->update($lodge, ['iban' => 'AT00 1234']), 'not valid');
        $this->refused(fn () => app(Organisations::class)->create(['is_supplier' => true, 'name' => 'hillside lodge']), 'already has this name');
        $this->refused(fn () => app(Organisations::class)->delete($lodge), 'cannot be deleted');
        $unused = $this->supplier('Unused');
        app(Organisations::class)->delete($unused);
        $this->assertFalse(Organisation::query()->whereKey($unused->id)->exists());
    }
}
