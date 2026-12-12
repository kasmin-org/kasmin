<?php

namespace Tests\Feature\Accounting;

use App\Filament\Pages\AccountingSettingsPage;
use App\Filament\Resources\ExpenseClaims\Pages\ManageExpenseClaims;
use App\Models\Account;
use App\Models\ApiToken;
use App\Models\AuditEvent;
use App\Models\ExpenseClaim;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\OutgoingPayment;
use App\Models\Person;
use App\Models\Role;
use App\Models\SystemNotification;
use App\Support\Accounting\BankReconciliation;
use App\Support\Accounting\ExpenseClaims;
use App\Support\Accounting\Journal;
use App\Support\Accounting\Periods;
use App\Support\Accounting\Retention;
use App\Support\Install\Defaults;
use App\Support\Settings;
use App\Support\System\CronTasks;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Notifications\Notification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Retention of receipt files and IBAN copies (R38): the examples of the section "Retention" of docs/admin/accounting.md.
 * Periods 19 October to 18 October, receipt files 7 years after the end of the calendar year in which the period of the
 * booking ends, IBAN copies in the night after the payout.
 */
class RetentionTest extends TestCase
{
    use RefreshDatabase;

    private ExpenseClaims $claims;

    private Person $treasurer;

    protected function setUp(): void
    {
        parent::setUp();
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        Settings::set('organisation_iban', 'AT611904300234573201');
        $this->withoutMiddleware(AuthenticateSession::class);
        Storage::fake('local');
        $this->travelTo('2026-10-20 10:00');
        app(Periods::class)->create('2026/27', '2026-10-19', '2027-10-18');
        app(Periods::class)->create('2027/28', '2027-10-19', '2028-10-18');
        $this->claims = app(ExpenseClaims::class);
        $person = Person::factory()->create(['first_name' => 'Toni', 'last_name' => 'Teller', 'locale' => 'en']);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'treasurer')->value('id')]);
        $this->treasurer = self::loginAddress($person->id, 'toni@example.org');
    }

    private function person(string $first): Person
    {
        $person = Person::factory()->create(['first_name' => $first, 'last_name' => 'Lee', 'locale' => 'en']);
        $this->claims->setIban($person, 'AT483200000012345864');

        return $person;
    }

    private function claim(Person $person, string $date, int $cents, string $purpose): ExpenseClaim
    {
        $this->travelTo($date.' 10:00');

        return $this->claims->submit($person, ['date' => $date, 'amount_cents' => $cents, 'purpose' => $purpose, 'receipt' => UploadedFile::fake()->image('receipt.jpg')]);
    }

    private function paid(ExpenseClaim $claim, string $on): ExpenseClaim
    {
        $this->claims->approve($claim, $this->treasurer);
        $this->travelTo($on.' 10:00');
        $this->claims->pay([$claim->refresh()], Account::system('bank'), $on, false, $this->treasurer);

        return $claim->refresh();
    }

    /**
     * Kim's claim of 3 November 2026 paid by bank on 5 November, a typed booking with a receipt of 15 March 2027, Robin's
     * claim of 25 October 2027 paid on 26 October, a claim of 2 November 2027 rejected and one of 10 November 2027 that is
     * still waiting for a decision.
     *
     * @return array{kim: ExpenseClaim, shop: JournalEntry, robin: ExpenseClaim, rejected: ExpenseClaim, open: ExpenseClaim}
     */
    private function documents(): array
    {
        $kim = $this->paid($this->claim($this->person('Kim'), '2026-11-03', 6170, 'Craft material'), '2026-11-05');
        $this->travelTo('2027-03-15 10:00');
        Storage::disk('local')->put('receipts/shop.pdf', '%PDF-1.4');
        $shop = app(Journal::class)->post(['date' => '2027-03-15', 'text' => 'Shop', 'receipt_path' => 'receipts/shop.pdf'], [
            ['account' => Account::query()->where('name', 'Food')->value('id'), 'debit' => 4250], ['account' => 'cash', 'credit' => 4250],
        ]);
        $robin = $this->paid($this->claim($this->person('Robin'), '2027-10-25', 1830, 'Postage'), '2027-10-26');
        $rejected = $this->claim($this->person('Ray'), '2027-11-02', 900, 'Private snacks');
        $this->claims->reject($rejected, $this->treasurer, 'Not for the camp');
        $open = $this->claim($this->person('Ola'), '2027-11-10', 1500, 'Tape');

        return ['kim' => $kim, 'shop' => $shop, 'robin' => $robin, 'rejected' => $rejected->refresh(), 'open' => $open];
    }

    public function test_how_long_a_receipt_is_kept(): void
    {
        // Booked in the period 19 Oct 2026 – 18 Oct 2027: the period ends in 2027, so 7 years after 31 Dec 2027.
        $this->assertSame('2034-12-31', Retention::keptUntil(Carbon::parse('2026-11-03'), 7)->toDateString());
        $this->assertSame('2034-12-31', Retention::keptUntil(Carbon::parse('2027-10-18'), 7)->toDateString());
        // The next period ends in 2028.
        $this->assertSame('2035-12-31', Retention::keptUntil(Carbon::parse('2027-10-25'), 7)->toDateString());
        // Without a period: the calendar year of the booking.
        $this->assertSame('2033-12-31', Retention::keptUntil(Carbon::parse('2026-05-01'), 7)->toDateString());
        $this->assertSame([7, 60], [Retention::receiptYears(), Retention::ibanDays()], 'the defaults (Q17: IBAN copies at the latest after 60 days)');
        Settings::set(Retention::RECEIPT_YEARS, 'never');
        Settings::set(Retention::IBAN_DAYS, 'x');
        $this->assertSame([null, null], [Retention::receiptYears(), Retention::ibanDays()], 'off – and anything else than a number – keeps them for good');
    }

    /**
     * Q17 (0.39): an IBAN copy goes as soon as the bank statement confirms the payout (bank reconciliation), at the latest
     * after the days chosen (default 60); installations with the old default (0) get the new one.
     */
    public function test_an_iban_copy_goes_once_the_bank_statement_confirms_the_payout_at_the_latest_after_60_days(): void
    {
        $docs = $this->documents();
        $this->travelTo('2027-10-27 03:40');
        $due = fn () => app(Retention::class)->ibansDue(Retention::ibanDays())->pluck('id')->all();
        $this->assertSame([$docs['kim']->id], $due(), 'Kim was paid out a year ago; Robin yesterday – nobody has confirmed it yet');

        // The statement of 28 October shows Robin's 18.30: matched with the payout, the copy is no longer needed.
        $payout = JournalEntry::query()->where('kind', 'expense_payout')->where('source_id', $docs['robin']->id)->sole();
        $line = OutgoingPayment::query()->create(['account_id' => Account::system('bank')->id, 'booked_on' => '2027-10-28', 'amount_cents' => 1830,
            'name' => 'Robin', 'hash' => 'robin-1', 'status' => 'unmatched', 'auto_match' => true]);
        app(BankReconciliation::class)->match($line, [$payout->id]);
        $this->assertSame([$docs['kim']->id, $docs['robin']->id], $due());
        $this->assertSame(0, Artisan::call('kasmin:accounting:retention'));
        $this->assertNull($docs['robin']->refresh()->getAttributes()['iban']);

        // Not confirmed: at the latest 60 days after the payout was recorded.
        $this->travelTo('2027-11-20 10:00');
        $late = $this->paid($this->claim($this->person('Lou'), '2027-11-18', 2500, 'Paint'), '2027-11-20');
        $this->travelTo('2028-01-19 03:40');
        $this->assertNotContains($late->id, $due(), '60 days are not over yet');
        $this->travelTo('2028-01-20 03:40');
        $this->assertContains($late->id, $due());

        // The migration: the old default 0 becomes 60, another choice stays.
        $migration = require database_path('migrations/2027_07_10_000200_keep_iban_copies_until_the_bank_confirms_the_payout.php');
        foreach (['0' => '60', '14' => '14', Retention::NEVER => Retention::NEVER] as $before => $after) {
            Settings::set(Retention::IBAN_DAYS, (string) $before);
            $migration->up();
            $this->assertSame($after, DB::table('system_meta')->where('key', Retention::IBAN_DAYS)->value('value'));
        }
    }

    public function test_the_nightly_run_deletes_only_the_files_and_the_iban_copies(): void
    {
        $docs = $this->documents();
        $this->assertNotNull($docs['kim']->getAttributes()['iban']);
        $kimFile = (string) $docs['kim']->receipt_path;
        $lines = JournalLine::query()->count();
        $entries = JournalEntry::query()->count();

        // In the night after Robin's payout only the IBAN copies are due.
        $this->travelTo('2027-10-27 03:40');
        $this->assertSame(['receipts' => 0, 'ibans' => 2], app(Retention::class)->due(7, 0));
        Settings::set(Retention::IBAN_DAYS, '0'); // chosen: in the night after the payout
        $this->assertSame(0, Artisan::call('kasmin:accounting:retention'));
        $this->assertNull($docs['kim']->refresh()->getAttributes()['iban']);
        $this->assertNull($docs['robin']->refresh()->getAttributes()['iban']);
        $this->assertSame('Kim Lee', $docs['kim']->account_holder, 'the name stays');
        $this->assertNotNull($docs['kim']->person->payout_iban, 'the IBAN the person saved for refunds stays');

        // 31 December 2034 is the last day of Kim's receipt and of the typed booking.
        $this->travelTo('2034-12-31 03:40');
        $this->assertSame(['receipts' => 0, 'ibans' => 0], app(Retention::class)->due(7, 0));
        $this->travelTo('2035-01-01 03:40');
        $this->assertSame(0, Artisan::call('kasmin:accounting:retention', ['--dry-run' => true]));
        Storage::disk('local')->assertExists($kimFile);
        $this->assertSame(0, Artisan::call('kasmin:accounting:retention'));

        Storage::disk('local')->assertMissing($kimFile);
        Storage::disk('local')->assertMissing('receipts/shop.pdf');
        $kim = $docs['kim']->refresh();
        $this->assertNull($kim->receipt_path);
        $this->assertSame('2035-01-01', $kim->receipt_deleted_at?->toDateString());
        $this->assertSame([6170, 'Craft material', '2026-11-03', 'paid'], [$kim->amount_cents, $kim->purpose, $kim->date->toDateString(), $kim->status]);
        $this->assertSame(0, JournalEntry::query()->where('source_type', $kim->getMorphClass())->where('source_id', $kim->id)->whereNotNull('receipt_path')->count(), 'the bookings lose their copy of the file');
        $this->assertNull($docs['shop']->refresh()->receipt_path);
        $this->assertNotNull($docs['shop']->receipt_deleted_at);
        $this->assertSame(['Shop', 4250], [$docs['shop']->text, $docs['shop']->totalCents()]);
        $this->assertSame([$entries, $lines], [JournalEntry::query()->count(), JournalLine::query()->count()], 'no booking is deleted');

        // The next period, the rejected claim of it and the claim waiting for a decision keep their files.
        foreach (['robin', 'rejected', 'open'] as $key) {
            Storage::disk('local')->assertExists((string) $docs[$key]->refresh()->receipt_path);
        }
        $run = AuditEvent::query()->where('action', 'accounting.retention_deleted')->latest('id')->firstOrFail();
        $this->assertEquals(['receipt_files' => 2, 'iban_copies' => 0, 'expense_claims' => [$kim->id], 'bookings' => [$docs['shop']->id]],
            array_intersect_key((array) $run->meta, array_flip(['receipt_files', 'iban_copies', 'expense_claims', 'bookings'])));
        $this->assertSame('system', $run->actor_type);
        $this->assertTrue(AuditEvent::query()->where('action', 'ExpenseClaim.updated')->where('subject_id', $kim->id)->where('changes', 'like', '%receipt_path%')->exists());

        // A year later the rest of the period 2027/28 – the open claim stays as long as it is open.
        $this->travelTo('2036-01-01 03:40');
        Artisan::call('kasmin:accounting:retention');
        $this->assertNull($docs['robin']->refresh()->receipt_path);
        $this->assertNull($docs['rejected']->refresh()->receipt_path);
        $this->assertNotNull($docs['open']->refresh()->receipt_path);

        // The admin interface and the API say that the file was deleted.
        $admin = Person::factory()->create(['first_name' => 'Ada']);
        $admin->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $ada = self::loginAddress($admin->id, 'ada@example.org');
        $this->actingAs($this->treasurer)->withSession(['two_factor_passed' => true]);
        $this->get(route('admin.expense-claims.receipt', $kim->id))->assertNotFound();
        $this->assertStringContainsString('Receipt deleted after the retention period on 01/01/2035', Livewire::test(ManageExpenseClaims::class)->filterTable('status', ['paid'])->html());
        $token = ApiToken::issue($ada, 'test', ['finance:read'])['plain'];
        $claim = collect((array) $this->withToken($token)->getJson('/api/v1/expense-claims?status=paid')->assertOk()->json('data'))->firstWhere('id', $kim->id);
        $this->assertSame([false, null], [$claim['receipt'], $claim['iban']]);
        $this->assertStringStartsWith('2035-01-01', (string) $claim['receipt_deleted_at']);
        $this->withToken($token)->getJson('/api/v1/accounting/bookings/'.$docs['shop']->id)->assertOk()->assertJsonPath('data.has_receipt_file', false);

        // The person sees it in the portal.
        $login = self::loginAddress($kim->person_id, 'kim@example.org');
        $this->actingAs($login)->get('/portal/expenses')->assertOk()->assertSeeHtml('data-receipt-deleted')->assertSee('Receipt deleted after the retention period on 01/01/2035');
    }

    public function test_iban_copies_after_a_number_of_days_and_kept_for_good(): void
    {
        // 30 days: the payout recorded on 5 November is kept 30 full days and deleted in the night to 6 December.
        Settings::set(Retention::IBAN_DAYS, '30');
        $kim = $this->paid($this->claim($this->person('Kim'), '2026-11-03', 6170, 'Craft material'), '2026-11-05');
        $this->assertSame('2026-11-05 10:00', $kim->paid_at?->format('Y-m-d H:i'));
        $this->travelTo('2026-12-05 03:40');
        Artisan::call('kasmin:accounting:retention');
        $this->assertNotNull($kim->refresh()->getAttributes()['iban']);
        $this->travelTo('2026-12-06 03:40');
        Artisan::call('kasmin:accounting:retention');
        $this->assertNull($kim->refresh()->getAttributes()['iban']);

        // A payout typed in with an earlier day counts from the day it was recorded, not from that day.
        $late = $this->claim($this->person('Lee'), '2026-10-20', 900, 'Glue');
        $this->claims->approve($late, $this->treasurer);
        $this->travelTo('2026-11-30 10:00');
        $this->claims->pay([$late->refresh()], Account::system('bank'), '2026-10-25', false, $this->treasurer);
        $this->travelTo('2026-12-01 03:40');
        Artisan::call('kasmin:accounting:retention');
        $this->assertNotNull($late->refresh()->getAttributes()['iban'], 'paid on 25 October, but recorded on 30 November');
        $this->assertSame('2026-10-25', $late->paid_on?->toDateString());

        Settings::set(Retention::IBAN_DAYS, Retention::NEVER);
        Settings::set(Retention::RECEIPT_YEARS, Retention::NEVER);
        $robin = $this->paid($this->claim($this->person('Robin'), '2027-10-25', 1830, 'Postage'), '2027-10-26');
        $this->travelTo('2060-01-01 03:40');
        Artisan::call('kasmin:accounting:retention');
        $this->assertNotNull($robin->refresh()->getAttributes()['iban']);
        Storage::disk('local')->assertExists((string) $robin->receipt_path);
        $this->assertNotNull(CronTasks::find('kasmin:accounting:retention'), 'a task of the cron job (0.48: CronTasks)');
    }

    public function test_a_shorter_period_needs_the_typed_sentence_with_the_numbers(): void
    {
        $docs = $this->documents();
        Settings::set(Retention::IBAN_DAYS, Retention::NEVER); // the IBAN copies are kept so far
        $this->travelTo('2030-01-02 10:00');
        $this->actingAs($this->treasurer)->withSession(['two_factor_passed' => true]);
        $page = Livewire::test(AccountingSettingsPage::class)
            ->assertFormSet(['retention_receipts' => true, 'retention_ibans' => false])->assertSee('after 7 years')
            ->assertSee('With the saved periods the next nightly run deletes no receipt files and no IBAN copies.');

        // N5: a switch with a value – "change" opens the dialog. Longer or kept for good: nothing more is deleted, no question.
        $page->mountAction('switchValues', ['key' => 'retention_receipts'])->assertActionDataSet([Retention::RECEIPT_YEARS => 7])
            ->setActionData([Retention::RECEIPT_YEARS => 10])->callMountedAction()->assertHasNoActionErrors()->assertNotified(__('switches.saved_on'));
        $this->assertSame(10, Retention::receiptYears());

        // 2 years: the receipts of the period 2026/27 (Kim's and the typed booking) are due – only with the typed sentence.
        $first = '2 receipt files and no IBAN copies will be deleted.';
        $page = Livewire::test(AccountingSettingsPage::class)->mountAction('switchValues', ['key' => 'retention_receipts'])->setActionData([Retention::RECEIPT_YEARS => 2]);
        $page->callMountedAction()->assertHasActionErrors(['retention_confirmation']);
        $page->setActionData(['retention_confirmation' => '2 receipt files will be deleted.'])->callMountedAction()->assertHasActionErrors(['retention_confirmation']);
        $this->assertSame([10, null], [Retention::receiptYears(), Retention::ibanDays()], 'nothing changed');
        $page->setActionData(['retention_confirmation' => $first])->callMountedAction()->assertHasNoActionErrors();
        $this->assertSame([2, null], [Retention::receiptYears(), Retention::ibanDays()]);

        // The IBAN copies switched on with 0 days: the switch opens the dialog, again with the sentence.
        $sentence = '2 receipt files and 2 IBAN copies will be deleted.';
        Livewire::test(AccountingSettingsPage::class)->set('data.retention_ibans', true)->assertActionMounted('switchValues')
            ->setActionData([Retention::IBAN_DAYS => 0])
            ->setActionData(['retention_confirmation' => $sentence])->callMountedAction()->assertHasNoActionErrors();
        $this->assertSame([2, 0], [Retention::receiptYears(), Retention::ibanDays()]);
        $changed = AuditEvent::query()->where('action', 'accounting.retention_changed')->latest('id')->firstOrFail();
        $this->assertEquals(['receipt_files' => 2, 'iban_copies' => 2], $changed->meta['confirmed'] ?? null); // JSON key order differs on MySQL

        // Nothing is deleted before the nightly run.
        Storage::disk('local')->assertExists((string) $docs['kim']->refresh()->receipt_path);
        Artisan::call('kasmin:accounting:retention');
        $this->assertNull($docs['kim']->refresh()->receipt_path);
        $this->assertNotNull($docs['robin']->refresh()->receipt_path);
    }

    /** N7 (230A): "Undo" back to a period that would delete more cannot send the typed sentence – the message says so. */
    public function test_n7_undo_back_to_a_period_that_deletes_more_says_why_and_where_to_confirm(): void
    {
        $this->documents();
        Settings::set(Retention::IBAN_DAYS, Retention::NEVER);
        Settings::set(Retention::RECEIPT_YEARS, '2');
        $this->travelTo('2030-01-02 10:00');
        $this->actingAs($this->treasurer)->withSession(['two_factor_passed' => true]);
        Livewire::test(AccountingSettingsPage::class)->mountAction('switchValues', ['key' => 'retention_receipts'])
            ->setActionData([Retention::RECEIPT_YEARS => 10])->callMountedAction()->assertHasNoActionErrors();
        $this->assertSame(10, Retention::receiptYears());
        $tokens = array_keys((array) session('kasmin.undo', []));
        $message = 'Undo is not possible here: with the earlier period, the nightly run would delete 2 receipt files and no IBAN copies. '
            .'That needs your confirmation – flip the switch by hand and type the sentence the dialog shows.';
        Livewire::test(AccountingSettingsPage::class)->call('undoSwitch', (string) end($tokens))
            ->assertNotified(Notification::make()->title(__('switches.refused'))->body($message)->danger());
        $this->assertSame(10, Retention::receiptYears(), 'nothing more is deleted without the sentence');
    }

    public function test_only_files_in_the_receipt_folders_and_no_file_another_record_still_needs(): void
    {
        $docs = $this->documents();
        // A path outside the folders of receipts is never deleted, whatever a row says.
        Storage::disk('local')->put('backups/kasmin.sql.gz', 'backup');
        DB::table('journal_entries')->where('id', $docs['shop']->id)->update(['receipt_path' => 'backups/kasmin.sql.gz']);
        DB::table('expense_claims')->where('id', $docs['kim']->id)->update(['receipt_path' => 'expense-receipts/../backups/kasmin.sql.gz']);
        // Robin's receipt file is also the receipt of the claim that still waits for a decision.
        $shared = (string) $docs['robin']->receipt_path;
        DB::table('expense_claims')->where('id', $docs['open']->id)->update(['receipt_path' => $shared]);

        $this->travelTo('2036-01-01 03:40');
        $due = app(Retention::class)->receiptsDue(7);
        $this->assertSame([$docs['rejected']->id], $due['claims']->pluck('id')->all());
        $this->assertSame([], $due['entries']->pluck('id')->all());
        Artisan::call('kasmin:accounting:retention');
        Storage::disk('local')->assertExists('backups/kasmin.sql.gz');
        Storage::disk('local')->assertExists($shared);
        $this->assertSame($shared, $docs['robin']->refresh()->receipt_path, 'kept while the open claim needs the file');
        $this->assertNull($docs['rejected']->refresh()->receipt_path);
        $this->assertFalse(Retention::inFolders('/etc/passwd'));
        $this->assertFalse(Retention::inFolders('receipts\\..\\x'));
        $this->assertTrue(Retention::inFolders('receipts/a.pdf'));
    }

    public function test_existing_installations_keep_everything_until_somebody_chooses(): void
    {
        $docs = $this->documents();
        // Before the update: no periods stored, claims and receipt files there.
        DB::table('system_meta')->whereIn('key', [Retention::RECEIPT_YEARS, Retention::IBAN_DAYS])->delete();
        DB::table('expense_claims')->update(['paid_at' => null]);
        (require database_path('migrations/2027_01_30_310400_add_paid_at_to_expense_claims.php'))->up();
        (require database_path('migrations/2027_01_30_310500_keep_receipts_until_the_retention_is_chosen.php'))->up();
        Settings::flush();
        $this->assertSame([null, null], [Retention::receiptYears(), Retention::ibanDays()], 'both kept for good');
        $this->assertNotNull($docs['kim']->refresh()->paid_at, 'the time of the payout booking');
        $notice = SystemNotification::query()->where('key', Retention::CHOOSE)->whereNull('resolved_at')->sole();
        $this->assertStringContainsString('nothing is deleted without your decision', $notice->text('message', 'en'));
        $this->travelTo('2037-06-01 03:40'); // years later, but before 2038: MySQL timestamps end there
        Artisan::call('kasmin:accounting:retention');
        $this->assertNotNull($docs['kim']->refresh()->receipt_path);
        $this->assertNotNull($docs['kim']->getAttributes()['iban']);

        // Choosing the periods on the page resolves the notification.
        $this->actingAs($this->treasurer)->withSession(['two_factor_passed' => true]);
        Livewire::test(AccountingSettingsPage::class)->assertFormSet(['retention_receipts' => false, 'retention_ibans' => false])->call('keepRetention')->assertNotified();
        $this->assertNull(SystemNotification::query()->where('key', Retention::CHOOSE)->whereNull('resolved_at')->first());

        // A new installation (nothing there yet) keeps the defaults.
        DB::table('system_meta')->whereIn('key', [Retention::RECEIPT_YEARS, Retention::IBAN_DAYS])->delete();
        DB::table('expense_claims')->delete();
        DB::table('journal_entries')->update(['receipt_path' => null]);
        (require database_path('migrations/2027_01_30_310500_keep_receipts_until_the_retention_is_chosen.php'))->up();
        Settings::flush();
        $this->assertSame([7, 60], [Retention::receiptYears(), Retention::ibanDays()]);
    }

    /** Q42: the retention periods are changed only in the admin interface; REST and MCP read them and are refused alike. */
    public function test_rest_and_mcp_read_the_periods_and_cannot_change_them(): void
    {
        $this->documents();
        Settings::set(Retention::IBAN_DAYS, Retention::NEVER);
        $this->travelTo('2030-01-02 10:00');
        $admin = Person::factory()->create(['first_name' => 'Ada']);
        $admin->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $ada = self::loginAddress($admin->id, 'ada@example.org');
        Settings::set('ai_processing', 'non_confidential');
        foreach ([false, true] as $ai) {
            $token = ApiToken::issue($ada, 'test', ['settings:write'], $ai)['plain'];
            $this->withToken($token)->getJson('/api/v1/settings')->assertOk()->assertJsonPath('data.retention_receipt_years', 7)->assertJsonPath('data.retention_iban_days', null);
            foreach ([['retention_receipt_years' => 2, 'organisation_name' => 'Changed'], ['retention_iban_days' => 0, 'confirm_iban_copies' => 0], ['retention_receipt_years' => null]] as $change) {
                $refused = $this->withToken($token)->patchJson('/api/v1/settings', $change)->assertStatus(422);
                $this->assertSame(array_values(array_intersect(array_keys($change), ['retention_receipt_years', 'retention_iban_days'])), $refused->json('interface_only'));
                $this->assertStringContainsString('only in the admin interface', (string) $refused->json('message'));
            }
        }
        $this->assertSame([7, null], [Retention::receiptYears(), Retention::ibanDays()]);
        $this->assertNotSame('Changed', Settings::get('organisation_name'), 'nothing of the request is saved');

        // MCP: the same refusal, and get_settings reads the periods.
        $mcp = ApiToken::issue($ada, 'assistant', ['settings:write'], true)['plain'];
        $call = fn (string $tool, array $arguments) => $this->withToken($mcp)->withHeaders(['Accept' => 'application/json, text/event-stream', 'MCP-Protocol-Version' => '2025-06-18'])
            ->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $tool, 'arguments' => $arguments]]);
        $refused = $call('update_settings', ['retention_iban_days' => 0]);
        $this->assertTrue((bool) $refused->json('result.isError'));
        $this->assertStringContainsString('HTTP 422', (string) $refused->json('result.content.0.text'));
        $this->assertStringContainsString('"interface_only":["retention_iban_days"]', (string) $refused->json('result.content.0.text'));
        $this->assertNull(Retention::ibanDays());
        $read = json_decode((string) $call('get_settings', [])->json('result.content.0.text'), true);
        $this->assertArrayHasKey('retention_iban_days', $read['data'] ?? []);
        $this->assertSame([7, null], [$read['data']['retention_receipt_years'] ?? null, $read['data']['retention_iban_days']]);
    }

    /** Q17: MCP describes the IBAN copies as they are deleted now – once the bank statement confirms the payout. */
    public function test_mcp_describes_the_deletion_after_the_bank_statement(): void
    {
        $admin = Person::factory()->create(['first_name' => 'Ada']);
        $admin->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        Settings::set('ai_processing', 'non_confidential');
        $mcp = ApiToken::issue(self::loginAddress($admin->id, 'ada@example.org'), 'assistant', ['settings:write'], true)['plain'];
        $tools = collect((array) $this->withToken($mcp)->withHeaders(['Accept' => 'application/json, text/event-stream', 'MCP-Protocol-Version' => '2025-06-18'])
            ->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])->assertOk()->json('result.tools'));
        $this->assertStringContainsString('bank statement confirms the payout', (string) data_get($tools->firstWhere('name', 'get_settings'), 'description'));
        $this->assertArrayNotHasKey('retention_iban_days', (array) data_get($tools->firstWhere('name', 'update_settings'), 'inputSchema.properties'));
    }
}
