<?php

namespace Tests\Feature\Finance;

use App\Filament\Pages\OrganisationSettingsPage;
use App\Models\Account;
use App\Models\ApiToken;
use App\Models\AuditEvent;
use App\Models\Event;
use App\Models\ExpenseClaim;
use App\Models\Invoice;
use App\Models\JournalEntry;
use App\Models\OutgoingPayment;
use App\Models\Period;
use App\Models\Person;
use App\Models\Role;
use App\Support\Accounting\AccountingException;
use App\Support\Accounting\ExpenseClaims;
use App\Support\Accounting\Periods;
use App\Support\Accounting\SepaCreditTransfer;
use App\Support\Accounting\SupplierInvoices;
use App\Support\Finance\AmountText;
use App\Support\Finance\Currency;
use App\Support\Finance\InvoicePdf;
use App\Support\Finance\Invoices;
use App\Support\Finance\Organisations;
use App\Support\Install\Defaults;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

/** N11 (F37): one currency per installation, euro or Swiss franc, chosen until the first amount is there. */
class CurrencyTest extends TestCase
{
    use RefreshDatabase;

    /** Examples of the Swiss Payment Standards: an ordinary IBAN and a QR-IBAN. */
    private const string SWISS = 'CH9300762011623852957';

    private const string QR = 'CH4431999123000889012';

    private Person $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2027-03-10 10:00'));
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        $person = Person::factory()->create(['first_name' => 'Ada', 'last_name' => 'Admin']);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $this->admin = self::loginAddress($person->id, 'ada@example.org');
    }

    private function invoice(): Invoice
    {
        return app(Invoices::class)->issue(app(Invoices::class)->single(Person::factory()->create(), [['description' => 'Course', 'amount_cents' => 123450]]));
    }

    private function token(): string
    {
        return ApiToken::issue($this->admin, 'Settings', ['settings:write', 'events:read', 'finance:read'])['plain'];
    }

    public function test_amounts_are_written_as_where_the_currency_is_used(): void
    {
        $this->assertSame(['1.234,50 €', '-5,00 €', '€'], [Invoice::money(123450), Invoice::money(-500), Currency::symbol()]);
        Currency::set('CHF', 'test');
        $this->assertSame(['CHF 1’234.50', 'CHF -5.00', 'CHF'], [Invoice::money(123450), Invoice::money(-500), Currency::symbol()]);
        $this->assertSame('1.234,50 €', Invoice::money(123450, 'EUR'), 'a document keeps its own currency');
        // What is written can be read again, also from a bank statement.
        foreach (['1’234.50', "1'234.50", '1234.50', '1 234.50'] as $text) {
            $this->assertSame(123450, AmountText::cents($text), $text);
        }
        $this->assertSame(['CHF', 'CHF', 'EUR', 'EUR'], array_map(Currency::ofCountry(...), ['CH', 'LI', 'AT', null]));
    }

    public function test_it_is_proposed_with_the_country_and_fixed_by_the_first_amount(): void
    {
        $this->actingAs($this->admin);
        Livewire::test(OrganisationSettingsPage::class)->assertFormFieldIsEnabled('currency')->set('data.organisation_country', 'CH')->assertSet('data.currency', 'CHF')
            ->call('save')->assertHasNoFormErrors();
        $this->assertSame('CHF', Currency::code());
        $this->assertEquals(['currency' => ['old' => 'EUR', 'new' => 'CHF']], AuditEvent::query()->where('action', 'settings.currency_changed')->sole()->changes);

        $invoice = $this->invoice();
        $this->assertSame(['CHF', __('finance.currency.stays', ['currency' => 'CHF'])], [$invoice->currency, Currency::whyStays()]);
        Livewire::test(OrganisationSettingsPage::class)->assertFormFieldIsDisabled('currency')->set('data.organisation_country', 'AT')->assertSet('data.currency', 'CHF')
            ->call('save')->assertHasNoFormErrors();
        $this->assertSame(['AT', 'CHF'], [Settings::get('organisation_country'), Currency::code()]);
        $this->expectException(AccountingException::class);
        Currency::set('EUR', 'test');
    }

    public function test_rest_shows_it_and_changes_it_only_until_then(): void
    {
        $token = $this->token();
        $this->withToken($token)->getJson('/api/v1/settings')->assertOk()->assertJsonPath('data.currency', 'EUR');
        $this->withToken($token)->patchJson('/api/v1/settings', ['currency' => 'USD'])->assertUnprocessable()->assertJsonValidationErrors('currency');
        $this->withToken($token)->patchJson('/api/v1/settings', ['currency' => 'CHF'])->assertOk()->assertJsonPath('data.currency', 'CHF');
        $event = Event::query()->create(['title' => 'Course', 'status' => 'open', 'starts_at' => '2027-07-01', 'ends_at' => '2027-07-02']);
        $this->withToken($token)->getJson('/api/v1/events/'.$event->public_id)->assertOk()->assertJsonPath('data.currency', 'CHF');
        $this->invoice();
        $this->withToken($token)->patchJson('/api/v1/settings', ['currency' => 'EUR'])->assertUnprocessable()->assertJsonValidationErrors('currency');
        $this->withToken($token)->patchJson('/api/v1/settings', ['currency' => 'CHF'])->assertOk();
    }

    public function test_the_payment_code_of_the_invoice_fits_the_currency(): void
    {
        Settings::set('organisation_iban', self::SWISS);
        $this->assertNotNull(InvoicePdf::epcPayload($this->invoice()));
        Invoice::query()->toBase()->delete();
        Currency::set('CHF', 'test');
        $this->assertNull(InvoicePdf::epcPayload($this->invoice()), 'the code of the euro area carries only euros');
    }

    /** The file that pays one invoice of a supplier with this IBAN. */
    private function transferTo(string $iban, string $name = 'Berghaus Zürich'): string
    {
        if (Period::query()->doesntExist()) {
            app(Periods::class)->create('2027', '2027-01-01', '2027-12-31');
        }
        Account::system('bank')->update(['iban' => self::SWISS]);
        $supplier = app(Organisations::class)->create(['is_supplier' => true, 'name' => $name, 'iban' => $iban]);
        $invoice = app(SupplierInvoices::class)->enter($supplier, ['number' => 'B-77', 'issued_on' => '2027-03-01', 'amount_cents' => 98050, 'text' => 'Nights', 'account_id' => Account::query()->where('name', 'Accommodation')->sole()->id]);

        return (string) app(SupplierInvoices::class)->pay([$invoice], Account::system('bank'), '2027-03-10')['sepa'];
    }

    public function test_the_transfer_file_in_francs_follows_the_swiss_payment_standards(): void
    {
        Currency::set('CHF', 'test');
        $doc = simplexml_load_string($this->transferTo('CH5604835012345678009'));
        $this->assertNotFalse($doc);
        $doc->registerXPathNamespace('p', SepaCreditTransfer::NAMESPACE);
        $get = fn (string $path): array => array_map(strval(...), array_values((array) $doc->xpath($path)));
        $this->assertSame(['980.50'], $get('//p:InstdAmt'));
        $this->assertSame(['CHF'], $get('//p:InstdAmt/@Ccy'));
        $this->assertSame(['CH5604835012345678009'], $get('//p:CdtrAcct/p:Id/p:IBAN'));
        $this->assertSame(['Berghaus Zuerich'], $get('//p:Cdtr/p:Nm'));
        // Payment type D: no service level SEPA, no charges, the own bank by its number from the IBAN – and not by a BIC as well.
        $this->assertSame([[], [], []], [$get('//p:SvcLvl'), $get('//p:ChrgBr'), $get('//p:DbtrAgt//p:BICFI')]);
        $this->assertSame([['CHBCC'], ['00762']], [$get('//p:DbtrAgt//p:ClrSysId/p:Cd'), $get('//p:DbtrAgt//p:MmbId')]);
    }

    public function test_in_francs_nothing_goes_abroad_or_to_a_qr_iban(): void
    {
        Currency::set('CHF', 'test');
        foreach (['AT611904300234573201' => 'francs_abroad', self::QR => 'francs_qr_iban'] as $iban => $reason) {
            try {
                $this->transferTo($iban, 'Payee '.$reason);
                $this->fail($reason);
            } catch (AccountingException $e) {
                $this->assertSame(__('accounting.errors.'.$reason, ['names' => 'Payee '.$reason]), $e->getMessage());
            }
            $this->assertSame(0, JournalEntry::query()->where('kind', 'supplier_payment')->count(), 'nothing is booked without the file');
        }
    }

    public function test_a_claim_in_francs_has_no_payment_code_in_euro(): void
    {
        $kim = Person::factory()->create(['first_name' => 'Kim', 'last_name' => 'Berg']);
        $kim->forceFill(['payout_iban' => 'CH9300762011623852957'])->save();
        $claim = ExpenseClaim::query()->create(['person_id' => $kim->id, 'date' => '2027-02-01', 'amount_cents' => 5000, 'purpose' => 'Paint', 'status' => 'approved']);
        $this->assertNotNull(app(ExpenseClaims::class)->qrCode($claim));
        Settings::set(Currency::SETTING, 'CHF');
        $this->assertNull(app(ExpenseClaims::class)->qrCode($claim), 'the code is always in euro: CHF 50 would be paid as EUR 50');
    }

    public function test_a_payment_that_left_the_bank_locks_the_currency(): void
    {
        $this->assertNull(Currency::whyStays());
        OutgoingPayment::query()->create(['account_id' => Account::system('bank')->id, 'amount_cents' => 5000, 'booked_on' => '2027-03-01', 'hash' => 'a']);
        $this->assertNotNull(Currency::whyStays());
    }
}
