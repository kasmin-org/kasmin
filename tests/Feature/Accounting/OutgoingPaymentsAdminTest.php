<?php

namespace Tests\Feature\Accounting;

use App\Filament\Resources\OutgoingPayments\Pages\ManageOutgoingPayments;
use App\Filament\Resources\Payments\Pages\ListPayments;
use App\Models\Account;
use App\Models\BankImport;
use App\Models\ExpenseClaim;
use App\Models\JournalEntry;
use App\Models\OutgoingPayment;
use App\Models\Payment;
use App\Models\Person;
use App\Models\Role;
use App\Support\Accounting\Advances;
use App\Support\Accounting\BankReconciliation;
use App\Support\Accounting\ExpenseClaims;
use App\Support\Accounting\Journal;
use App\Support\Accounting\Periods;
use App\Support\Finance\Payments;
use App\Support\Install\Defaults;
use App\Support\Settings;
use Filament\Http\Middleware\AuthenticateSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/** The admin page of the outgoing payments of the bank statement (0.33) and the bank import with the bank account. */
class OutgoingPaymentsAdminTest extends TestCase
{
    use RefreshDatabase;

    private const array MAPPING = ['date' => 0, 'amount' => 1, 'reference' => 2, 'name' => 3, 'iban' => 4, 'skip_rows' => 1, 'delimiter' => ';', 'date_format' => 'd.m.Y'];

    private Person $treasurer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-07-15 10:00');
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        Settings::set('organisation_iban', 'AT611904300234573201');
        app(Periods::class)->create('2027', '2027-01-01', '2027-12-31');
        $this->withoutMiddleware(AuthenticateSession::class);
        $this->treasurer = $this->user('treasurer', 'Toni');
    }

    private function user(string $role, string $name): Person
    {
        $person = Person::factory()->create(['first_name' => $name, 'last_name' => 'User', 'locale' => 'en']);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', $role)->value('id')]);

        return self::loginAddress($person->id, strtolower($name).'@example.org');
    }

    /** @param  list<string>  $lines  date;amount;reference;name;IBAN */
    private function statement(array $lines): string
    {
        return "Date;Amount;Reference;Name;IBAN\n".implode("\n", $lines)."\n";
    }

    /** @param  list<string>  $lines */
    private function import(array $lines): void
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'statement');
        file_put_contents($path, $this->statement($lines));
        app(Payments::class)->import($path, 'statement.csv', self::MAPPING);
        @unlink($path);
    }

    private function line(int $cents): OutgoingPayment
    {
        return OutgoingPayment::query()->where('amount_cents', $cents)->firstOrFail();
    }

    private function claim(string $first, string $iban, int $cents): ExpenseClaim
    {
        $person = Person::factory()->create(['first_name' => $first, 'last_name' => 'Example', 'locale' => 'en', 'birth_date' => '1990-01-01']);
        app(ExpenseClaims::class)->setIban($person, $iban);
        $claim = app(ExpenseClaims::class)->submit($person, ['date' => '2027-06-20', 'amount_cents' => $cents, 'purpose' => 'Material']);

        return app(ExpenseClaims::class)->approve($claim, $this->treasurer);
    }

    public function test_the_page_opens_for_finance_and_auditors_only_read(): void
    {
        $this->import(['05.07.2027;-12,40;Account fees June;;']);
        $auditor = $this->user('auditor', 'Audrey');
        $counsellor = $this->user('counsellor', 'Cara');
        $this->actingAs($this->treasurer)->withSession(['two_factor_passed' => true]);
        $this->get('/admin/outgoing-payments')->assertOk()->assertSee('Account fees June')->assertSee('Bank import')->assertSee('Match again')->assertSee('Not on the statement');

        $this->actingAs($auditor)->withSession(['two_factor_passed' => true]);
        $this->get('/admin/outgoing-payments')->assertOk()->assertSee('Account fees June')->assertDontSee('Bank import')->assertDontSee('Match again');
        Livewire::test(ManageOutgoingPayments::class)->assertTableActionHidden('book', $this->line(1240))->assertTableActionHidden('ignore', $this->line(1240));
        $this->actingAs($counsellor)->get('/admin/outgoing-payments')->assertForbidden();
    }

    public function test_the_statement_of_a_second_bank_account_is_imported_on_it(): void
    {
        $this->travelBack(); // uploads in tests get no file type in a travelled time
        Storage::fake('local');
        $savings = Account::query()->create(['name' => 'Savings', 'type' => 'asset', 'money' => 'bank', 'iban' => 'AT48 3200 0000 1234 5864', 'sort' => 5, 'active' => true]);
        $this->actingAs($this->treasurer)->withSession(['two_factor_passed' => true]);
        $file = UploadedFile::fake()->createWithContent('statement.csv', $this->statement(['05.07.2027;-3,00;Fees;;', '06.07.2027;150,00;Donation;Friend;']));
        Livewire::test(ManageOutgoingPayments::class)->mountAction('import')->fillForm([
            'file' => $file, 'account_id' => $savings->id, 'date' => 1, 'amount' => 2, 'reference' => 3, 'name' => 4, 'iban' => 5,
            'skip_rows' => 1, 'delimiter' => ';', 'date_format' => 'd.m.Y',
        ])->callMountedAction()->assertHasNoActionErrors()->assertNotified('1 imported, 0 matched automatically, 0 suggestions, 0 already present');
        $this->assertSame($savings->id, $this->line(300)->account_id);
        $this->assertSame('AT483200000012345864', BankImport::query()->whereKey(Payment::query()->sole()->bank_import_id)->value('account'), 'incoming payments of the statement go to the same account');
        $this->assertSame([], Storage::disk('local')->allFiles('bank-imports'), 'the file is not kept');

        // The incoming page offers the same import.
        Livewire::test(ListPayments::class)->assertActionVisible('import');
    }

    public function test_confirm_match_book_ignore_and_reset_from_the_list(): void
    {
        $kim = $this->claim('Kim', 'AT483200000012345864', 6170);
        $sam = $this->claim('Sam', 'DE89370400440532013000', 2500);
        // Transferred in online banking (no SEPA file): the line without IBAN is only a suggestion (one file would match it, Q30).
        app(ExpenseClaims::class)->pay([$kim], Account::system('bank'), '2027-07-01', false, $this->treasurer, sepa: false);
        $advance = app(Advances::class)->handOut(Person::query()->where('first_name', 'Sam')->firstOrFail(), 10000, Account::system('bank'), '2027-07-02');
        $this->import([
            '02.07.2027;-61,70;Refund of expenses;Somebody;',
            '03.07.2027;-100,00;Advance;Sam Example;',
            '05.07.2027;-12,40;Account fees June;;',
            '06.07.2027;-25,00;Refund of expenses: Material;Sam Example;DE89370400440532013000',
            '30.12.2026;-5,00;Old fee;;',
        ]);
        $this->actingAs($this->treasurer)->withSession(['two_factor_passed' => true]);
        $page = Livewire::test(ManageOutgoingPayments::class)->assertCanSeeTableRecords([$this->line(6170), $this->line(1240)]);
        $this->assertSame(['suggested', 'suggested'], [$this->line(6170)->status, $this->line(10000)->status]);

        // A suggestion is confirmed with one click, another matched by hand.
        $page->callTableAction('confirm', $this->line(6170))->assertNotified();
        $this->assertSame(['matched', 'confirmed'], [$this->line(6170)->status, $this->line(6170)->match]);
        $advanceEntry = (int) JournalEntry::query()->where('kind', 'advance')->where('source_id', $advance->id)->value('id');
        Livewire::test(ManageOutgoingPayments::class)->callTableAction('match', $this->line(10000), ['entries' => [$advanceEntry]])->assertHasNoTableActionErrors();
        $this->assertSame(['matched', 'manual'], [$this->line(10000)->status, $this->line(10000)->match]);

        // Bank fees are booked on an account; Sam's claim was transferred in online banking.
        Livewire::test(ManageOutgoingPayments::class)->callTableAction('book', $this->line(1240), [
            'kind' => 'account', 'account_id' => Account::query()->where('name', 'Bank fees')->value('id'), 'text' => 'Fees June',
        ])->assertHasNoTableActionErrors();
        $this->assertSame(['matched', 'booked'], [$this->line(1240)->status, $this->line(1240)->match]);
        $this->assertSame(['Fees June', '2027-07-05'], [$this->line(1240)->entries()->sole()->text, $this->line(1240)->entries()->sole()->date->toDateString()]);
        Livewire::test(ManageOutgoingPayments::class)->removeTableFilters()->mountTableAction('show', $this->line(1240))->assertMountedActionModalSee(['Fees June', 'Bank fees']);
        Livewire::test(ManageOutgoingPayments::class)->callTableAction('book', $this->line(2500), ['kind' => 'expense_claims', 'expense_claim_ids' => [$sam->id]])
            ->assertHasNoTableActionErrors();
        $this->assertSame(['paid', 'matched'], [$sam->refresh()->status, $this->line(2500)->status]);

        // A line of the old year is ignored with a reason; a wrong match is reset.
        Livewire::test(ManageOutgoingPayments::class)->callTableAction('ignore', $this->line(500), ['reason' => 'Before the accounting'])->assertHasNoTableActionErrors();
        $this->assertSame(['ignored', 'Before the accounting'], [$this->line(500)->status, $this->line(500)->note]);
        Livewire::test(ManageOutgoingPayments::class)->removeTableFilters()->assertTableActionHidden('book', $this->line(500))
            ->callTableAction('reset', $this->line(10000));
        $this->assertSame(['suggested', false], [$this->line(10000)->status, $this->line(10000)->auto_match]);
        $this->assertSame(0, OutgoingPayment::query()->where('status', 'unmatched')->count());
    }

    public function test_bookings_not_on_the_statement_and_matching_again(): void
    {
        $kim = $this->claim('Kim', 'AT483200000012345864', 6170);
        $this->import(['10.07.2027;-61,70;Refund of expenses: Material;Kim Example;AT483200000012345864']);
        $this->assertSame('unmatched', $this->line(6170)->status, 'not paid out in Kasmin yet');
        $fees = app(Journal::class)->post(['date' => '2027-07-08', 'text' => 'Quarterly fees'], [
            ['account' => Account::query()->where('name', 'Bank fees')->value('id'), 'debit' => 900], ['account' => 'bank', 'credit' => 900],
        ]);
        $this->actingAs($this->treasurer)->withSession(['two_factor_passed' => true]);
        Livewire::test(ManageOutgoingPayments::class)->mountAction('unconfirmed')->assertMountedActionModalSee(['Quarterly fees', '2 days before the last line']);

        // The payout is recorded after the import (a SEPA file): matching again finds it.
        app(ExpenseClaims::class)->pay([$kim], Account::system('bank'), '2027-07-09', false, $this->treasurer);
        Livewire::test(ManageOutgoingPayments::class)->callAction('rematch')->assertNotified('One line matched.');
        $this->assertSame(['matched', 'auto'], [$this->line(6170)->status, $this->line(6170)->match]);
        $this->assertSame([$fees->id], app(BankReconciliation::class)->unconfirmed()->map(fn (array $r) => $r['entry']->id)->all());
    }
}
