<?php

namespace Tests\Feature\Accounting;

use App\Models\Account;
use App\Models\CostCenter;
use App\Models\ExpenseClaim;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\OutgoingPayment;
use App\Models\Payment;
use App\Models\Person;
use App\Models\Refund;
use App\Models\Role;
use App\Models\SupplierInvoice;
use App\Models\TransferBatch;
use App\Support\Accounting\AccountingException;
use App\Support\Accounting\Balances;
use App\Support\Accounting\BankReconciliation;
use App\Support\Accounting\CostCenters;
use App\Support\Accounting\ExpenseClaims;
use App\Support\Accounting\Journal;
use App\Support\Accounting\Periods;
use App\Support\Accounting\SupplierInvoices;
use App\Support\Finance\Credits;
use App\Support\Finance\Organisations;
use App\Support\Finance\Payments;
use App\Support\Install\Defaults;
use App\Support\Privacy\Privacy;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Support\WholeAccounting;
use Tests\TestCase;

/**
 * Bank reconciliation of outgoing payments (0.33): the bank import keeps the outgoing lines and matches them with the
 * payouts already booked – by the reference of Kasmin's SEPA transfers, by IBAN and amount, by the total of a SEPA file
 * or by the amount alone; a matched line books nothing; unmatched lines are booked by hand or ignored. The example is
 * the one of the documentation.
 */
class BankReconciliationTest extends TestCase
{
    use RefreshDatabase;
    use WholeAccounting;

    private const array MAPPING = ['date' => 0, 'amount' => 1, 'reference' => 2, 'name' => 3, 'iban' => 4, 'skip_rows' => 1, 'delimiter' => ';', 'date_format' => 'd.m.Y'];

    private BankReconciliation $bank;

    private Person $treasurer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-07-15 10:00');
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        Settings::set('organisation_name', 'Example camp');
        Settings::set('organisation_iban', 'AT611904300234573201');
        app(Periods::class)->create('2027', '2027-01-01', '2027-12-31');
        $this->bank = app(BankReconciliation::class);
        $person = Person::factory()->create(['first_name' => 'Toni', 'last_name' => 'Teller']);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'treasurer')->value('id')]);
        $this->treasurer = self::loginAddress($person->id, 'toni@example.org');
    }

    /**
     * Imports a statement: lines of date, amount, reference, name, IBAN.
     *
     * @param  list<array{0: string, 1: string, 2: string, 3: string, 4: string}>  $lines
     * @return array{imported: int, matched: int, suggested: int, duplicates: int, outgoing: int, outgoing_matched: int}
     */
    private function import(array $lines, ?string $account = null): array
    {
        $path = tempnam(sys_get_temp_dir(), 'statement');
        $this->assertIsString($path);
        file_put_contents($path, "Date;Amount;Reference;Name;IBAN\n".implode("\n", array_map(fn (array $l) => implode(';', $l), $lines))."\n");
        try {
            return app(Payments::class)->import($path, 'statement.csv', self::MAPPING, $account);
        } finally {
            @unlink($path);
        }
    }

    private function person(string $first, string $iban): Person
    {
        $person = Person::factory()->create(['first_name' => $first, 'last_name' => 'Example', 'birth_date' => '1990-01-01']);
        app(ExpenseClaims::class)->setIban($person, $iban);

        return $person;
    }

    private function claim(Person $person, int $cents, string $purpose): ExpenseClaim
    {
        $claim = app(ExpenseClaims::class)->submit($person, ['date' => '2027-06-20', 'amount_cents' => $cents, 'purpose' => $purpose]);

        return app(ExpenseClaims::class)->approve($claim, $this->treasurer);
    }

    private function line(string $amount): OutgoingPayment
    {
        return OutgoingPayment::query()->where('amount_cents', (int) round(((float) str_replace(['.', ','], ['', '.'], $amount)) * 100))->firstOrFail();
    }

    /** @return list<int> */
    private function numbers(OutgoingPayment $line): array
    {
        return array_values($line->entries()->orderBy('number')->pluck('number')->map(fn ($n) => (int) $n)->all());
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

    public function test_the_example_of_the_documentation(): void
    {
        // Booked before the statement arrives: two expense claims in one SEPA file, a supplier invoice, a refund.
        $kim = $this->claim($this->person('Kim', 'AT483200000012345864'), 6170, 'Craft material');
        $robin = $this->claim($this->person('Robin', 'DE89370400440532013000'), 1830, 'Postage');
        app(ExpenseClaims::class)->pay([$kim, $robin], Account::system('bank'), '2027-07-01', false, $this->treasurer);
        $lodge = app(Organisations::class)->create(['is_supplier' => true, 'name' => 'Hillside Lodge', 'iban' => 'AT026000000001349870']);
        $house = app(SupplierInvoices::class)->enter($lodge, ['number' => '2027-118', 'issued_on' => '2027-06-25', 'amount_cents' => 100000, 'text' => 'Deposit']);
        app(SupplierInvoices::class)->pay([$house], Account::system('bank'), '2027-07-02');
        $twice = Payment::query()->create(['amount_cents' => 2000, 'paid_on' => '2027-06-20', 'method' => 'bank', 'match' => 'unmatched', 'iban' => 'AT131490022010010999', 'payer_name' => 'Ash family']);
        $refund = app(Credits::class)->makeCredit($twice, 'Paid twice');
        $this->assertInstanceOf(Refund::class, $refund);
        app(Credits::class)->markRefunded($refund, Carbon::parse('2027-07-03'));
        $telco = app(Organisations::class)->create(['is_supplier' => true, 'name' => 'Telco', 'iban' => 'AT071100000012345678']);
        $phone = app(SupplierInvoices::class)->enter($telco, ['number' => 'T-0707', 'issued_on' => '2027-07-01', 'amount_cents' => 4500, 'text' => 'Phone',
            'account_id' => Account::query()->where('name', 'Other expenses')->value('id')]);
        $bookings = JournalEntry::query()->count();
        $bankBefore = app(Balances::class)->account(Account::system('bank'), '2027-12-31');

        $result = $this->import([
            ['02.07.2027', '-61,70', 'KASMIN-A'.$kim->id.' Refund of expenses: Craft material', 'Kim Example', 'AT48 3200 0000 1234 5864'],
            ['02.07.2027', '-18,30', 'Refund of expenses: Postage', 'Robin Example', 'DE89370400440532013000'],
            ['03.07.2027', '-1.000,00', 'Invoice 2027-118', 'Hillside Lodge', 'AT026000000001349870'],
            ['04.07.2027', '-20,00', 'Refund', 'Ash family', 'AT131490022010010999'],
            ['05.07.2027', '-12,40', 'Account fees June', '', ''],
            ['10.07.2027', '-45,00', 'Direct debit T-0707', 'Telco', 'AT071100000012345678'],
            ['11.07.2027', '150,00', 'Donation', 'Friend', 'AT611904300234573201'],
        ]);
        $this->assertSame(['imported' => 1, 'matched' => 0, 'suggested' => 0, 'duplicates' => 0, 'outgoing' => 6, 'outgoing_matched' => 4, 'remaining' => 0, 'ambiguous' => 0], $result);
        $this->assertSame($bookings + 3, JournalEntry::query()->count(), 'matching books nothing; the incoming donation and the two lines not matched are booked on Unclear payments (R18, Q29)');
        $this->assertSame(2, JournalEntry::query()->where('kind', BankReconciliation::UNCLEAR)->count());
        $this->assertSame($bankBefore + 15000 - 1240 - 4500, app(Balances::class)->account(Account::system('bank'), '2027-12-31'), 'the bank follows the statement at once (Q29)');
        $this->assertSame(['auto', 'auto', 'auto', 'auto'], [$this->line('61,70')->match, $this->line('18,30')->match, $this->line('1.000,00')->match, $this->line('20,00')->match]);
        $this->assertSame([JournalEntry::query()->where('kind', 'refund')->value('number')], $this->numbers($this->line('20,00')));
        $this->assertSame(['unmatched', 'unmatched'], [$this->line('12,40')->status, $this->line('45,00')->status]);

        // The rest is booked by hand from the list: the bank fees, and the direct debit pays the open invoice.
        $this->bank->book($this->line('12,40'), ['account_id' => Account::query()->where('name', 'Bank fees')->value('id')], $this->treasurer);
        $this->bank->book($this->line('45,00'), ['supplier_invoice_id' => $phone->id], $this->treasurer);
        $this->assertSame(['matched', 'booked', 'paid'], [$this->line('45,00')->status, $this->line('45,00')->match, $phone->refresh()->status]);
        $fees = JournalEntry::query()->where('kind', 'manual')->sole();
        $this->assertSame(['2027-07-05', 'Account fees June', 1240], [$fees->date->toDateString(), $fees->text, $fees->totalCents()]);
        $this->assertSame($bankBefore + 15000 - 1240 - 4500, app(Balances::class)->account(Account::system('bank'), '2027-12-31'), 'the incoming donation is in the bank at once, on Unclear payments until it is assigned');
        $this->assertSame(0, OutgoingPayment::query()->whereIn('status', OutgoingPayment::OPEN)->count());

        // The same statement again: nothing twice.
        $again = $this->import([['10.07.2027', '-45,00', 'Direct debit T-0707', 'Telco', 'AT071100000012345678']]);
        $this->assertSame([0, 1], [$again['outgoing'], $again['duplicates']]);

        // A payout the statement does not show: the one in cash is not looked for, the one by bank is.
        $sam = $this->person('Sam', 'AT611904300234573201');
        app(ExpenseClaims::class)->pay([$this->claim($sam, 30000, 'Tents')], Account::system('cash'), '2027-07-06', false, $this->treasurer);
        $claim = $this->claim($sam, 25000, 'Boards');
        app(ExpenseClaims::class)->pay([$claim], Account::system('bank'), '2027-07-06', false, $this->treasurer);
        $missing = $this->bank->unconfirmed();
        $this->assertSame([[ExpenseClaim::class, $claim->id, 25000, 4]], $missing->map(fn (array $r) => [$r['entry']->source_type, $r['entry']->source_id, $r['cents'], $r['days']])->all());
    }

    /**
     * A transfer the bank sent back, as the documentation says: the outgoing line is reset and ignored, the incoming line
     * is ignored under Payments – which books it back from "Unclear payments". That book-back takes money out of
     * the bank in the books, but it is no payout: the transfer made again matches the payout, and the payout stays booked
     * once.
     */
    public function test_a_transfer_sent_back_by_the_bank(): void
    {
        $kim = $this->claim($this->person('Kim', 'AT483200000012345864'), 6170, 'Craft material');
        app(ExpenseClaims::class)->pay([$kim], Account::system('bank'), '2027-07-01', false, $this->treasurer);
        $payout = JournalEntry::query()->where('kind', 'expense_payout')->sole();
        $bank = fn () => app(Balances::class)->account(Account::system('bank'), '2027-12-31');
        $this->import([
            ['02.07.2027', '-61,70', 'KASMIN-A'.$kim->id.' Refund of expenses: Craft material', 'Kim Example', 'AT483200000012345864'],
            ['06.07.2027', '61,70', 'Return: account closed', 'Bank', ''],
        ]);
        $this->assertSame([$payout->number], $this->numbers($this->line('61,70')));
        $this->assertSame(0, $bank(), 'the payout out, the money back on Unclear payments');

        $this->bank->reset($this->line('61,70'), $this->treasurer);
        $this->bank->ignore($this->line('61,70'), 'returned by the bank', $this->treasurer);
        app(Payments::class)->ignore(Payment::query()->where('amount_cents', 6170)->sole());
        $this->assertSame(-6170, $bank(), 'the money back is booked back: only the payout is left');
        $this->assertSame([], $this->bank->candidates($this->line('61,70'), true)->pluck('entry.kind')->filter(fn ($k) => $k !== 'expense_payout')->values()->all(),
            'the book-back of the incoming line is no candidate');

        // Transferred again to the right account: the new line confirms the payout.
        $this->import([['09.07.2027', '-61,70', 'Refund of expenses: Craft material', 'Kim Example', 'AT483200000012345864']]);
        $again = OutgoingPayment::query()->whereDate('booked_on', '2027-07-09')->sole();
        $this->assertSame(['matched', [$payout->number]], [$again->status, $this->numbers($again)]);
        $this->assertSame(-6170, $bank(), 'the payout is booked once');
        $this->assertSame([], $this->bank->unconfirmed()->all());
    }

    public function test_a_line_with_the_total_of_one_sepa_file_is_matched_and_one_with_its_identifier_is_certain(): void
    {
        $lodge = app(Organisations::class)->create(['is_supplier' => true, 'name' => 'Hillside Lodge', 'iban' => 'AT026000000001349870']);
        $coaches = app(Organisations::class)->create(['is_supplier' => true, 'name' => 'Rapid Coaches', 'iban' => 'DE89370400440532013000']);
        $a = app(SupplierInvoices::class)->enter($lodge, ['number' => 'L-1', 'issued_on' => '2027-07-01', 'amount_cents' => 100000, 'text' => 'House']);
        $b = app(SupplierInvoices::class)->enter($coaches, ['number' => 'B-1', 'issued_on' => '2027-07-01', 'amount_cents' => 50000, 'text' => 'Bus']);
        $file = (string) app(SupplierInvoices::class)->pay([$a, $b], Account::system('bank'), '2027-07-05')['sepa'];
        $this->import([['06.07.2027', '-1.500,00', 'SEPA collective order', '', '']]);
        $line = $this->line('1.500,00');
        $this->assertSame(['matched', 'auto'], [$line->status, $line->match], 'the total of exactly one open SEPA file (Q30)');
        $this->assertCount(2, $this->numbers($line));
        $this->assertSame(0, JournalEntry::query()->where('kind', BankReconciliation::UNCLEAR)->count(), 'matched at once: nothing on Unclear payments');

        // The identifier of the file in the reference: certain.
        $c = app(SupplierInvoices::class)->enter($lodge, ['number' => 'L-2', 'issued_on' => '2027-07-01', 'amount_cents' => 7000, 'text' => 'Wood']);
        $d = app(SupplierInvoices::class)->enter($coaches, ['number' => 'B-2', 'issued_on' => '2027-07-01', 'amount_cents' => 3000, 'text' => 'Bus']);
        $file = (string) app(SupplierInvoices::class)->pay([$c, $d], Account::system('bank'), '2027-07-08')['sepa'];
        $this->assertSame(1, preg_match('#<MsgId>([^<]+)</MsgId>#', $file, $m));
        $this->import([['09.07.2027', '-100,00', 'Collective order '.($m[1] ?? ''), '', '']]);
        $this->assertSame(['matched', 'auto'], [$this->line('100,00')->status, $this->line('100,00')->match]);
    }

    public function test_one_transfer_per_person_is_matched_by_iban_and_the_amount_alone_is_only_a_suggestion(): void
    {
        $kim = $this->person('Kim', 'AT483200000012345864');
        $glue = $this->claim($kim, 1000, 'Glue');
        $tape = $this->claim($kim, 500, 'Tape');
        app(ExpenseClaims::class)->pay([$glue, $tape], Account::system('bank'), '2027-07-01', true);
        $stamps = app(Journal::class)->post(['date' => '2027-07-02', 'text' => 'Stamps'], [
            ['account' => Account::query()->where('name', 'Postage')->value('id'), 'debit' => 9900], ['account' => 'bank', 'credit' => 9900],
        ]);
        $this->import([
            ['02.07.2027', '-15,00', 'Refund of expenses: Glue, Tape', 'Kim Example', 'AT483200000012345864'],
            ['03.07.2027', '-99,00', 'Post office', '', ''],
        ]);
        $this->assertSame('matched', $this->line('15,00')->status, 'both claims, one transfer');
        $this->assertCount(2, $this->numbers($this->line('15,00')));
        $post = $this->line('99,00');
        $this->assertSame(['suggested', [$stamps->id]], [$post->status, $post->suggestion]);

        // A wrong confirmation is reset; matching by hand needs the same amount.
        $this->bank->match($post, [], $this->treasurer);
        $this->refused(fn () => $this->bank->match($post->refresh(), [$stamps->id]), 'already matched');
        $this->bank->reset($post, $this->treasurer);
        $this->assertSame(['suggested', []], [$post->refresh()->status, $this->numbers($post)]);
        $glueEntry = JournalEntry::query()->where('kind', 'expense_payout')->where('source_id', $glue->id)->value('id');
        $this->refused(fn () => $this->bank->match($post, [(int) $glueEntry]), 'confirmed by another line');
        $other = app(Journal::class)->post(['date' => '2027-07-02', 'text' => 'Paper'], [
            ['account' => Account::query()->where('name', 'Material')->value('id'), 'debit' => 1000], ['account' => 'bank', 'credit' => 1000],
        ]);
        $this->refused(fn () => $this->bank->match($post, [$other->id]), 'the amounts must be the same');
        $this->bank->match($post, [$stamps->id], $this->treasurer);
        $this->assertSame('manual', $post->refresh()->match);

        // A reversed booking no longer confirms the line.
        app(Journal::class)->reverse($stamps);
        $this->assertSame(['unmatched', []], [$post->refresh()->status, $this->numbers($post)]);

        // One of two bookings of a line reversed: the line is open again as a whole.
        $paper = app(Journal::class)->post(['date' => '2027-07-02', 'text' => 'Paper'], [
            ['account' => Account::query()->where('name', 'Material')->value('id'), 'debit' => 8900], ['account' => 'bank', 'credit' => 8900],
        ]);
        $this->bank->match($post, [$other->id, $paper->id], $this->treasurer);
        $this->assertCount(2, $this->numbers($post));
        app(Journal::class)->reverse($paper);
        $this->assertSame(['unmatched', []], [$post->refresh()->status, $this->numbers($post)]);
        $this->assertFalse(BankReconciliation::confirms($other));
    }

    /**
     * One transfer for many invoices: the end-to-end id keeps the ids that fit into 35 characters whole and ends with "+";
     * the statement line names the first ones, and with the others of the file to the same payee it is matched.
     */
    public function test_a_long_transfer_keeps_whole_ids_and_is_matched_by_its_file_and_payee(): void
    {
        $other = app(Organisations::class)->create(['is_supplier' => true, 'name' => 'Corner shop']);
        foreach (range(1, 9) as $n) { // payments 1 to 9, so that the transfer has two-digit ids
            app(SupplierInvoices::class)->pay([app(SupplierInvoices::class)->enter($other, ['number' => 'C-'.$n, 'issued_on' => '2027-07-01', 'amount_cents' => 500, 'text' => 'Milk'])], Account::system('cash'), '2027-07-01');
        }
        $lodge = app(Organisations::class)->create(['is_supplier' => true, 'name' => 'Hillside Lodge', 'iban' => 'AT026000000001349870']);
        $invoices = array_map(fn (int $n) => app(SupplierInvoices::class)->enter($lodge, ['number' => 'L-'.$n, 'issued_on' => '2027-07-01', 'amount_cents' => 1000, 'text' => 'Night '.$n]), range(1, 15));
        $paid = app(SupplierInvoices::class)->pay($invoices, Account::system('bank'), '2027-07-05', true, true);
        $ids = array_map(fn ($p) => 'S'.$p->id, $paid['payments']);
        $this->assertSame(1, preg_match('#<EndToEndId>([^<]+)</EndToEndId>#', (string) $paid['sepa'], $m));
        $id = $m[1] ?? '';
        $this->assertLessThanOrEqual(35, strlen($id));
        $this->assertStringEndsWith('+', $id, 'not all ids fit');
        $named = BankReconciliation::tokens($id);
        $this->assertSame(array_slice($ids, 0, count($named)), $named, 'only whole ids, the first ones of the transfer');
        $this->assertLessThan(15, count($named));
        if ($ids[0] === 'S10') { // a fresh database (SQLite): the ids of the documentation
            $this->assertSame('KASMIN-S10-11-12-13-14-15-16-17-18+', $id);
        }

        $this->import([['06.07.2027', '-150,00', $id.' Invoices L-1 to L-15', 'Hillside Lodge', '']]);
        $line = $this->line('150,00');
        $this->assertSame('matched', $line->status);
        $this->assertCount(15, $this->numbers($line));
    }

    /**
     * Reversing a supplier payment locks its booking before it reads anything else and reads the statement with a lock: on
     * MariaDB/MySQL a plain read would come from the snapshot of the first read, so a line matched with the payment while
     * the reversal waited for the lock was not seen and a confirmed payment was reversed.
     */
    public function test_reversing_a_supplier_payment_locks_its_booking_first(): void
    {
        $lodge = app(Organisations::class)->create(['is_supplier' => true, 'name' => 'Hillside Lodge', 'iban' => 'AT026000000001349870']);
        $house = app(SupplierInvoices::class)->enter($lodge, ['number' => 'L-1', 'issued_on' => '2027-07-01', 'amount_cents' => 100000, 'text' => 'House']);
        $payment = app(SupplierInvoices::class)->pay([$house], Account::system('bank'), '2027-07-05')['payments'][0];
        $queries = [];
        DB::listen(function ($query) use (&$queries) {
            $queries[] = strtolower($query->sql);
        });
        app(SupplierInvoices::class)->reversePayment($payment, 'Did not happen');
        $entry = array_key_first(array_filter($queries, fn (string $sql) => str_contains($sql, 'from "journal_entries"') || str_contains($sql, 'from `'.DB::getTablePrefix().'journal_entries`')));
        $period = array_key_first(array_filter($queries, fn (string $sql) => str_contains($sql, 'from "periods"') || str_contains($sql, 'from `'.DB::getTablePrefix().'periods`')));
        $statement = array_key_first(array_filter($queries, fn (string $sql) => str_contains($sql, 'outgoing_payment_entries')));
        $this->assertNotNull($entry);
        $this->assertNotNull($period);
        $this->assertLessThan($period, $entry, 'the booking is read (and locked) before the period');
        $this->assertLessThan($period, $statement, 'and the statement before anything else is read');
        if (DB::getDriverName() !== 'sqlite') {
            $this->assertStringContainsString('for update', $queries[(int) $entry]);
            $this->assertMatchesRegularExpression('/lock in share mode|for share/', $queries[(int) $statement]);
        }
        $this->assertSame('open', SupplierInvoice::query()->findOrFail($house->id)->status);
    }

    public function test_a_confirmed_supplier_payment_cannot_be_reversed_and_lines_before_the_start_are_ignored(): void
    {
        $lodge = app(Organisations::class)->create(['is_supplier' => true, 'name' => 'Hillside Lodge', 'iban' => 'AT026000000001349870']);
        $house = app(SupplierInvoices::class)->enter($lodge, ['number' => 'L-1', 'issued_on' => '2027-07-01', 'amount_cents' => 100000, 'text' => 'House']);
        $payment = app(SupplierInvoices::class)->pay([$house], Account::system('bank'), '2027-07-05')['payments'][0];
        $this->import([
            ['06.07.2027', '-1.000,00', 'KASMIN-S'.$payment->id.' Invoice L-1', 'Hillside Lodge', ''],
            ['30.12.2026', '-5,00', 'Fees', '', ''],
        ]);
        $this->assertSame('matched', $this->line('1.000,00')->status);
        $this->refused(fn () => app(SupplierInvoices::class)->reversePayment($payment, 'Did not happen'), 'bank statement shows this payment');
        $this->bank->reset($this->line('1.000,00'));
        app(SupplierInvoices::class)->reversePayment($payment, 'Did not happen');
        $this->assertSame('open', SupplierInvoice::query()->findOrFail($house->id)->status);

        $old = $this->line('5,00');
        $this->refused(fn () => $this->bank->book($old, ['account_id' => Account::query()->where('name', 'Bank fees')->value('id')]), 'before the start of the accounting');
        $this->refused(fn () => $this->bank->book($old, ['account_id' => Account::system('receivables')->id]), 'before the start');
        $this->refused(fn () => $this->bank->ignore($old, ' '), 'reason');
        $this->bank->ignore($old, 'From the old year', $this->treasurer);
        $this->assertSame(['ignored', 'From the old year'], [$old->refresh()->status, $old->note]);
        $this->refused(fn () => $this->bank->ignore($old, 'again'), 'already matched or ignored');
        $this->assertSame('unmatched', $this->bank->reset($old)->status);
    }

    public function test_each_bank_account_is_reconciled_on_its_own(): void
    {
        $savings = Account::query()->create(['name' => 'Savings', 'type' => 'asset', 'money' => 'bank', 'iban' => 'AT611904300234573201', 'sort' => 5, 'active' => true]);
        app(Journal::class)->post(['date' => '2027-07-02', 'text' => 'Fees'], [
            ['account' => Account::query()->where('name', 'Bank fees')->value('id'), 'debit' => 300], ['account' => $savings, 'credit' => 300],
        ]);
        $this->import([['03.07.2027', '-3,00', 'Fees', '', '']]);
        $this->assertSame([Account::system('bank')->id, 'unmatched'], [$this->line('3,00')->account_id, $this->line('3,00')->status], 'the standard bank has no such booking');
        $again = $this->import([['03.07.2027', '-3,00', 'Fees', '', ''], ['03.07.2027', '5,00', 'Interest', '', '']], 'AT61 1904 3002 3457 3201');
        $this->assertSame([1, 1, 0], [$again['outgoing'], $again['imported'], $again['duplicates']], 'the same rows on the statement of another account are its own');
        $line = OutgoingPayment::query()->where('account_id', $savings->id)->sole();
        $this->assertSame('suggested', $line->status);
        $this->assertSame([0, 2], [$this->import([['03.07.2027', '-3,00', 'Fees', '', ''], ['03.07.2027', '5,00', 'Interest', '', '']], 'AT61 1904 3002 3457 3201')['outgoing'],
            $this->import([['03.07.2027', '-3,00', 'Fees', '', ''], ['03.07.2027', '5,00', 'Interest', '', '']], 'AT61 1904 3002 3457 3201')['duplicates']]);
        $this->refused(fn () => $this->bank->book($line, ['account_id' => $savings->id]), 'not this bank account');
    }

    /** Money moved between two own bank accounts: the line of the account it left confirms the booking of the move. */
    public function test_a_transfer_between_own_accounts_can_be_confirmed(): void
    {
        $savings = Account::query()->create(['name' => 'Savings', 'type' => 'asset', 'money' => 'bank', 'iban' => 'AT611904300234573201', 'sort' => 5, 'active' => true]);
        // The bank receives 200.00 from the savings account; booked on another account: the savings account.
        $this->import([['06.07.2027', '200,00', 'From savings', 'Example camp', '']]);
        $payment = Payment::query()->sole();
        app(Payments::class)->bookElsewhere($payment, $savings, null, 'From savings');
        $move = JournalEntry::query()->where('source_id', $payment->id)->where('kind', 'credit')->sole();
        $this->assertSame(20000, BankReconciliation::out($move, $savings->id));

        // The statement of the savings account shows the money leaving it.
        $this->import([['06.07.2027', '-200,00', 'To the bank', 'Example camp', '']], 'AT61 1904 3002 3457 3201');
        $line = OutgoingPayment::query()->where('account_id', $savings->id)->sole();
        $this->assertSame(['suggested', [$move->id]], [$line->status, array_map(intval(...), (array) $line->suggestion)]);
        $this->bank->match($line, [], $this->treasurer);
        $this->assertSame(['matched', [(int) $move->number]], [$line->refresh()->status, $this->numbers($line)]);
    }

    public function test_a_line_that_was_reset_is_only_suggested_from_then_on(): void
    {
        $kim = $this->person('Kim', 'AT483200000012345864');
        $glue = $this->claim($kim, 1000, 'Glue');
        app(ExpenseClaims::class)->pay([$glue], Account::system('bank'), '2027-07-01', false, $this->treasurer);
        $this->import([['02.07.2027', '-10,00', 'Refund of expenses: Glue', 'Kim Example', 'AT483200000012345864']]);
        $line = $this->line('10,00');
        $this->assertSame(['matched', 'auto'], [$line->status, $line->match]);

        $this->bank->reset($line, $this->treasurer);
        $this->assertSame(['suggested', false], [$line->refresh()->status, $line->auto_match], 'after a reset only a suggestion');
        $this->import([['03.07.2027', '-99,00', 'Something else', '', '']]);
        $this->assertSame('suggested', $line->refresh()->status, 'a later import does not match it by itself again');
        $this->assertSame(0, $this->bank->matchOpen());
        $this->bank->match($line, [], $this->treasurer);
        $this->assertSame(['matched', 'confirmed'], [$line->refresh()->status, $line->match]);
    }

    public function test_identical_lines_of_one_file_are_all_imported_and_never_twice(): void
    {
        $lines = [['05.07.2027', '-0,10', 'Transfer fee', '', ''], ['05.07.2027', '-0,10', 'Transfer fee', '', ''], ['05.07.2027', '25,00', 'Gift', 'Friend', ''], ['05.07.2027', '25,00', 'Gift', 'Friend', '']];
        $first = $this->import($lines);
        $this->assertSame([2, 2, 0], [$first['outgoing'], $first['imported'], $first['duplicates']]);
        $again = $this->import($lines);
        $this->assertSame([0, 0, 4], [$again['outgoing'], $again['imported'], $again['duplicates']]);
        $longer = $this->import([...$lines, ['05.07.2027', '-0,10', 'Transfer fee', '', '']]);
        $this->assertSame([1, 4], [$longer['outgoing'], $longer['duplicates']], 'a third fee of the same day in a longer export is new');
        $this->assertSame(3, OutgoingPayment::query()->count());
        $this->assertSame(2, Payment::query()->count());
    }

    public function test_the_reference_is_read_with_and_without_its_line_breaks_and_names_invoice_numbers(): void
    {
        $this->assertSame(['S12', 'S13'], BankReconciliation::tokens('EREF: KASMIN-S12-13 SVWZ: Invoice 2027-118'));
        $this->assertContains('A12', BankReconciliation::tokens('KASMIN-A1 2 Refund of expenses'), 'an id broken over two lines');
        $this->assertContains('A12', BankReconciliation::tokens('KASMIN-A12 2027 camp'), 'a number after the id');
        $this->assertSame(['A5', 'A6'], BankReconciliation::tokens('kasmin-p3-5-6'));
        $this->assertSame(['KASMIN-20270705101530-K3X9QZ'], BankReconciliation::fileIds('Sammelauftrag KASMIN-20270705101530-K3X9QZ-1'));

        // Without the IBAN of the payee: the invoice numbers in the reference and the amount are certain.
        $lodge = app(Organisations::class)->create(['is_supplier' => true, 'name' => 'Hillside Lodge', 'iban' => 'AT026000000001349870']);
        $a = app(SupplierInvoices::class)->enter($lodge, ['number' => 'L-2027-7', 'issued_on' => '2027-07-01', 'amount_cents' => 30000, 'text' => 'Rooms']);
        $b = app(SupplierInvoices::class)->enter($lodge, ['number' => 'L-2027-8', 'issued_on' => '2027-07-01', 'amount_cents' => 12000, 'text' => 'Kitchen']);
        app(SupplierInvoices::class)->pay([$a, $b], Account::system('bank'), '2027-07-02', false);
        $this->import([['04.07.2027', '-420,00', 'Invoice L-2027-7, L-2027-8', 'Hillside Lodge', '']]);
        $line = $this->line('420,00');
        $this->assertSame(['matched', 'auto'], [$line->status, $line->match]);
        $this->assertCount(2, $this->numbers($line));

        // The amount alone prefers the payee the line names.
        $bus = app(Journal::class)->post(['date' => '2027-07-07', 'text' => 'Deposit for the bus'], [
            ['account' => Account::query()->where('name', 'Travel')->value('id'), 'debit' => 50000], ['account' => 'bank', 'credit' => 50000],
        ]);
        $coaches = app(Organisations::class)->create(['is_supplier' => true, 'name' => 'Rapid Coaches']);
        $c = app(SupplierInvoices::class)->enter($coaches, ['number' => 'RC-1', 'issued_on' => '2027-07-01', 'amount_cents' => 50000, 'text' => 'Bus']);
        $paid = app(SupplierInvoices::class)->pay([$c], Account::system('bank'), '2027-07-05', false)['payments'][0];
        $this->import([['07.07.2027', '-500,00', 'Order 4711', 'RAPID COACHES LTD', '']]);
        $byName = app(SupplierInvoices::class)->bookedPayment($paid);
        $this->assertNotNull($byName);
        $this->assertSame(['suggested', [$byName->id]], [$this->line('500,00')->status, $this->line('500,00')->suggestion]);
        $this->assertNotSame($bus->id, $byName->id);
    }

    public function test_payouts_and_refunds_transferred_in_online_banking_are_booked_from_the_line(): void
    {
        $kim = $this->person('Kim', 'AT483200000012345864');
        $glue = $this->claim($kim, 1000, 'Glue');
        $tape = $this->claim($kim, 500, 'Tape');
        $twice = Payment::query()->create(['amount_cents' => 2000, 'paid_on' => '2027-06-20', 'method' => 'bank', 'match' => 'unmatched', 'iban' => 'AT131490022010010999', 'payer_name' => 'Ash family']);
        $refund = app(Credits::class)->makeCredit($twice, 'Paid twice');
        $this->assertInstanceOf(Refund::class, $refund);
        $this->import([
            ['08.07.2027', '-15,00', 'Glue and tape', 'Kim Example', 'AT483200000012345864'],
            ['09.07.2027', '-20,00', 'Your money back', 'Ash', 'AT131490022010010999'],
        ]);
        $this->assertSame(['unmatched', 'unmatched'], [$this->line('15,00')->status, $this->line('20,00')->status], 'nothing is booked yet');
        $bankBefore = app(Balances::class)->account(Account::system('bank'), '2027-12-31');

        $this->refused(fn () => $this->bank->book($this->line('15,00'), ['kind' => 'expense_claims', 'expense_claim_ids' => [$glue->id]]), 'the amounts must be the same');
        $this->bank->book($this->line('15,00'), ['kind' => 'expense_claims', 'expense_claim_ids' => [$glue->id, $tape->id]], $this->treasurer);
        $this->assertSame(['paid', '2027-07-08', 'paid'], [$glue->refresh()->status, $glue->paid_on?->toDateString(), $tape->refresh()->status]);
        $this->assertSame(['matched', 'booked'], [$this->line('15,00')->status, $this->line('15,00')->match]);
        $this->assertSame($bankBefore, app(Balances::class)->account(Account::system('bank'), '2027-12-31'), 'the line left the bank at the import (Q29); booking it moves it off Unclear payments');
        $this->assertCount(2, $this->numbers($this->line('15,00')));
        $this->assertSame(0, TransferBatch::query()->count(), 'no SEPA file for money that is already gone');
        $this->refused(fn () => $this->bank->book($this->line('15,00'), ['kind' => 'expense_claims', 'expense_claim_ids' => [$glue->id]]), 'already matched');

        $this->bank->book($this->line('20,00'), ['kind' => 'refund', 'refund_id' => $refund->id], $this->treasurer);
        $this->assertSame(['done', '2027-07-09'], [$refund->refresh()->status, $refund->done_on?->toDateString()]);
        $this->assertSame([JournalEntry::query()->where('kind', 'refund')->value('number')], $this->numbers($this->line('20,00')));
        $this->assertSame(1, JournalEntry::query()->where('kind', 'refund')->count(), 'booked once, also after the transaction');
        $this->assertSame($bankBefore, app(Balances::class)->account(Account::system('bank'), '2027-12-31'));
        $this->assertSame(2000 - 3500, $bankBefore, 'the payment of 20.00 that came in twice, and both lines in the bank since the import (Q29)');
        $this->assertSame(0, app(Balances::class)->account(Account::system('suspense'), '2027-12-31'), 'nothing left on Unclear payments');
    }

    /**
     * More was transferred than is booked (docs/admin/correcting-mistakes.md): 80.00 for a claim of 50.00. The line confirms
     * the payout and the difference on "Other receivables"; the money that comes back closes it.
     */
    public function test_more_transferred_than_booked_waits_on_other_receivables_until_it_comes_back(): void
    {
        $claim = $this->claim($this->person('Kim', 'AT483200000012345864'), 5000, 'Craft material');
        app(ExpenseClaims::class)->pay([$claim], Account::system('bank'), '2027-07-01', false, $this->treasurer);
        $payout = JournalEntry::query()->where('kind', 'expense_payout')->sole();
        $balance = fn (string $key) => app(Balances::class)->account(Account::system($key), '2027-12-31');
        $this->import([['02.07.2027', '-80,00', 'Refund of expenses', 'Kim Example', 'AT483200000012345864']]);
        $line = $this->line('80,00');
        $this->assertSame(['unmatched', -13000, 8000], [$line->status, $balance('bank'), $balance('suspense')], 'the payout and the line that is not matched yet');
        $this->refused(fn () => $this->bank->match($line, [$payout->id], $this->treasurer), '50,00');

        $this->bank->book($line, ['kind' => 'overpaid', 'entry_ids' => [$payout->id]], $this->treasurer);
        $rest = JournalEntry::query()->where('kind', 'manual')->sole();
        $this->assertSame(['matched', 'booked'], [$line->refresh()->status, $line->match]);
        $this->assertSame([$payout->number, $rest->number], $this->numbers($line));
        $this->assertSame(['2027-07-02', 3000, 'Kim Example: Refund of expenses', $this->treasurer->id], [$rest->date->toDateString(), $rest->totalCents(), $rest->text, $rest->created_by_id]);
        $this->assertSame([-8000, 3000, 0, 0], [$balance('bank'), $balance('other_receivables'), $balance('suspense'), $balance('open_expenses')]);

        // Kim sends the 30.00 back: an incoming payment, booked on the same account.
        $this->import([['12.07.2027', '30,00', 'Paid too much', 'Kim Example', 'AT483200000012345864']]);
        app(Payments::class)->bookElsewhere(Payment::query()->where('amount_cents', 3000)->sole(), Account::system('other_receivables'), null, 'Kim: 30.00 back');
        $this->assertSame([-5000, 0, 0], [$balance('bank'), $balance('other_receivables'), $balance('suspense')]);

        // Nothing left over is refused; a difference booked by mistake is reversed like every typed booking: the line is open again.
        $this->import([['13.07.2027', '-50,00', 'Twice', 'Kim Example', 'AT483200000012345864']]);
        $second = $this->line('50,00');
        $this->refused(fn () => $this->bank->book($second, ['kind' => 'overpaid', 'entry_ids' => [$payout->id]], $this->treasurer), 'Nothing is left over');
        $this->bank->book($second, ['kind' => 'overpaid', 'text' => 'Kim: paid twice'], $this->treasurer);
        $twice = $second->refresh()->entries()->sole();
        $this->assertSame(['Kim: paid twice', 5000, 5000], [$twice->text, $twice->totalCents(), $balance('other_receivables')]);
        app(Journal::class)->reverse($twice);
        $this->assertSame([0, 'unmatched', 5000], [$balance('other_receivables'), $second->refresh()->status, $balance('suspense')]);
    }

    public function test_a_booking_moved_with_its_cost_centre_still_confirms_the_line(): void
    {
        $camp = CostCenter::query()->create(['name' => 'Camp']);
        $this->import([['10.07.2027', '-30,00', 'Shop', 'Market', '']]);
        $this->bank->book($this->line('30,00'), ['account_id' => Account::query()->where('name', 'Food')->value('id'), 'cost_center_id' => $camp->id], $this->treasurer);
        $this->assertSame('matched', $this->line('30,00')->status);
        $this->refused(fn () => app(CostCenters::class)->delete($camp, null), 'choose a cost centre'); // bookings are never deleted
        app(CostCenters::class)->delete($camp, CostCenter::default());
        $this->assertSame('matched', $this->line('30,00')->status);
        $this->assertSame(CostCenter::default()->id, JournalLine::query()->where('account_id', Account::query()->where('name', 'Food')->value('id'))->value('cost_center_id'));
    }

    public function test_typed_bookings_on_the_bank_that_no_statement_shows_are_listed(): void
    {
        $fees = app(Journal::class)->post(['date' => '2027-07-03', 'text' => 'Fees of the quarter'], [
            ['account' => Account::query()->where('name', 'Bank fees')->value('id'), 'debit' => 1500], ['account' => 'bank', 'credit' => 1500],
        ]);
        $this->assertCount(0, $this->bank->unconfirmed(), 'no statement imported yet: nothing to compare');
        $this->import([['10.07.2027', '-1,00', 'Card fee', '', '']]);
        $this->assertSame([[$fees->id, 1500, 7]], $this->bank->unconfirmed()->map(fn (array $r) => [$r['entry']->id, $r['cents'], $r['days']])->all());
        $this->refused(fn () => $this->bank->match($this->line('1,00'), [], $this->treasurer), 'Choose bookings'); // no suggestion to confirm
    }

    public function test_an_anonymised_person_keeps_no_name_or_iban_on_old_lines_of_the_statement(): void
    {
        $kim = $this->person('Kim', 'AT483200000012345864');
        $glue = $this->claim($kim, 1000, 'Glue');
        app(ExpenseClaims::class)->pay([$glue], Account::system('bank'), '2027-07-01', false, $this->treasurer);
        $this->import([
            ['02.07.2027', '-10,00', 'Refund of expenses: Glue', 'Kim Example', 'AT483200000012345864'],
            ['03.07.2027', '-4,00', 'Fees', 'Bank', ''],
        ]);
        $this->assertSame('matched', $this->line('10,00')->status);

        app(Privacy::class)->anonymise($kim, 'request');
        $this->assertSame(['Kim Example', 'AT483200000012345864'], [$this->line('10,00')->name, $this->line('10,00')->iban], 'within the retention period the line stays');

        $this->travelTo('2035-01-10 10:00');
        app(Privacy::class)->anonymise($kim->refresh(), 'request');
        $line = $this->line('10,00');
        $this->assertSame([null, null, null, 'matched', 1000], [$line->name, $line->iban, $line->reference, $line->status, $line->amount_cents]);
        $this->assertSame('Bank', $this->line('4,00')->name, 'lines of others stay');
        $this->assertSame(0, $this->import([['02.07.2027', '-10,00', 'Refund of expenses: Glue', 'Kim Example', 'AT483200000012345864']])['outgoing'], 'still recognised');
    }
}
