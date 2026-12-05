<?php

namespace Tests\Feature\Accounting;

use App\Filament\Pages\NotificationsPage;
use App\Livewire\NotificationBell;
use App\Models\Account;
use App\Models\NotificationEvent;
use App\Models\Person;
use App\Models\Role;
use App\Support\Accounting\BankReconciliation;
use App\Support\Accounting\Periods;
use App\Support\Finance\BankImportNotice;
use App\Support\Finance\Payments;
use App\Support\Install\Defaults;
use App\Support\Mail\Notifier;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Package 05 (review 0.43, G7): a bank import that stops at the time limit of the server leaves an entry at the bell of who
 * uploaded it – "Bank import of … incomplete, N rows missing" – that stays until the same file has been imported completely,
 * by anyone. Only the number is stored, no bank data.
 */
class BankImportBellTest extends TestCase
{
    use RefreshDatabase;

    private const array MAPPING = ['date' => 0, 'amount' => 1, 'reference' => 2, 'name' => 3, 'iban' => 4, 'skip_rows' => 1, 'delimiter' => ';', 'date_format' => 'd.m.Y'];

    private Person $admin;

    /** @var list<string> */
    private array $files = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2027-07-15 10:00'));
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        $this->withoutMiddleware(AuthenticateSession::class);
        Settings::set('use_accounting', '1');
        app(Periods::class)->create('2027', '2027-01-01', '2027-12-31');
        $this->admin = $this->administrator('Ada');
    }

    protected function tearDown(): void
    {
        foreach ($this->files as $file) {
            @unlink($file);
        }
        parent::tearDown();
    }

    private function administrator(string $name): Person
    {
        $person = Person::factory()->create(['first_name' => $name, 'last_name' => 'Admin', 'locale' => 'en']);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);

        return self::loginAddress($person->id, strtolower($name).'@example.org');
    }

    /** A statement of $rows lines with an amount: incoming donations and outgoing fees. */
    private function statement(int $rows, string $reference = 'Donation'): string
    {
        $lines = array_map(fn (int $i) => sprintf('%02d.07.2027;%s%d,00;%s %d;Friend %d;AT61 1904 3002 3457 3201', $i % 9 + 1, $i % 4 === 0 ? '-' : '', 10 + $i, $reference, $i, $i), range(1, $rows));
        $path = (string) tempnam(sys_get_temp_dir(), 'statement');
        file_put_contents($path, "Date;Amount;Reference;Name;IBAN\n".implode("\n", $lines)."\n");

        return $this->files[] = $path;
    }

    /**
     * One upload by $person with no time left: one row per upload.
     *
     * @return array{imported: int, matched: int, suggested: int, duplicates: int, outgoing: int, outgoing_matched: int, remaining: int}
     */
    private function upload(Person $person, string $path, ?string $account = null, ?float $seconds = 0.0): array
    {
        Auth::setUser($person);

        return app(Payments::class)->import($path, 'statement.csv', self::MAPPING, $account, $seconds);
    }

    public function test_an_incomplete_import_stays_at_the_bell_until_the_file_is_done(): void
    {
        $file = $this->statement(4);
        $this->assertSame(3, $this->upload($this->admin, $file)['remaining']);
        $entry = NotificationEvent::query()->sole();
        $this->assertSame([$this->admin->id, BankImportNotice::TOPIC, 'Bank import of 15/07/2027 incomplete, 3 rows missing – import the same file again'],
            [$entry->person_id, $entry->topic, $entry->summary]);
        $this->assertNotNull($entry->url);
        $this->assertStringStartsWith('bank_import:', (string) $entry->ref);
        // Only the number: no line of the statement, no IBAN, no amount, no file name.
        $stored = json_encode(NotificationEvent::query()->get()->toArray());
        foreach (['Donation', 'Friend', 'AT61', '3201', '11,00', 'statement'] as $bankData) {
            $this->assertStringNotContainsString($bankData, (string) $stored);
        }
        $this->actingAs($this->admin)->withSession(['two_factor_passed' => true]);
        Livewire::test(NotificationBell::class)->assertSee('Bank import of 15/07/2027 incomplete, 3 rows missing');

        // The next day another person goes on with the same file: the number changes, the date stays that of the first upload,
        // and that person has the entry as well.
        $this->travel(1)->days();
        $treasurer = $this->administrator('Toni');
        $this->assertSame(2, $this->upload($treasurer, $file)['remaining']);
        $entries = NotificationEvent::query()->orderBy('id')->get();
        $this->assertSame([$this->admin->id, $treasurer->id], $entries->pluck('person_id')->all());
        $this->assertSame(['Bank import of 15/07/2027 incomplete, 2 rows missing – import the same file again'], $entries->pluck('summary')->unique()->values()->all());
        $this->assertSame(1, $this->upload($this->admin, $file)['remaining']);
        $this->assertSame(2, NotificationEvent::query()->count(), 'one entry per person, updated');
        $this->assertSame('Bank import of 15/07/2027 incomplete, 1 row missing – import the same file again', NotificationEvent::query()->value('summary'));

        // Done: gone for everybody.
        $this->assertSame(0, $this->upload($treasurer, $file)['remaining']);
        $this->assertSame(0, NotificationEvent::query()->count());
    }

    public function test_only_the_same_file_of_the_same_account_completes_it(): void
    {
        $long = $this->statement(3);
        $this->upload($this->admin, $long);
        $this->assertSame(1, NotificationEvent::query()->count());
        // Another file, done at once: the entry of the first stays.
        $this->assertSame(0, $this->upload($this->admin, $this->statement(2, 'Gift'), null, null)['remaining']);
        $this->assertSame(1, NotificationEvent::query()->count());
        // The same file as the statement of another bank account is another import with an entry of its own.
        $savings = Account::query()->create(['number' => '2810', 'name' => 'Savings', 'type' => 'asset', 'money' => 'bank', 'active' => true]);
        $this->upload($this->admin, $long, BankReconciliation::importName($savings));
        $this->assertSame(2, NotificationEvent::query()->count());
        // An import that is complete at once leaves nothing.
        $this->assertSame(0, $this->upload($this->admin, $long, null, null)['remaining']);
        $this->assertSame(1, NotificationEvent::query()->count(), 'the file of the savings account is still open');
    }

    public function test_the_entry_in_german(): void
    {
        app()->setLocale('de');
        $this->upload($this->admin, $this->statement(2));
        $this->assertSame('Bankimport vom 15.07.2027 unvollständig, 1 Zeile fehlt – dieselbe Datei noch einmal importieren', NotificationEvent::query()->value('summary'));
    }

    public function test_an_import_without_a_person_keeps_the_entries_up_to_date_only(): void
    {
        $file = $this->statement(3);
        $this->upload($this->admin, $file);
        Auth::forgetUser();
        $this->assertSame(1, app(Payments::class)->import($file, 'statement.csv', self::MAPPING, null, 0.0)['remaining']);
        $this->assertSame([$this->admin->id], NotificationEvent::query()->pluck('person_id')->all());
        $this->assertStringContainsString('1 row missing', (string) NotificationEvent::query()->value('summary'));
    }

    public function test_a_changed_number_makes_the_entry_unread_again(): void
    {
        // 16B (package 12c): Ada saw "3 rows missing"; the next upload leaves 2 – news, so the bell counts it again.
        $file = $this->statement(4);
        $this->upload($this->admin, $file);
        $this->actingAs($this->admin)->withSession(['two_factor_passed' => true]);
        Livewire::test(NotificationBell::class)->call('markRead');
        $this->assertNotNull(NotificationEvent::query()->sole()->read_at);

        $this->travel(1)->hours();
        $this->upload($this->admin, $file);
        $entry = NotificationEvent::query()->sole();
        $this->assertNull($entry->read_at);
        $this->assertStringContainsString('2 rows missing', $entry->summary);
        $this->actingAs($this->admin);
        Livewire::test(NotificationBell::class)->assertSee('Notifications, 1 new');

        // The same number again (e.g. a summary written again unchanged) keeps it read.
        Livewire::test(NotificationBell::class)->call('markRead');
        app(BankImportNotice::class)->record((string) $entry->ref, 2, $this->admin);
        $this->assertNotNull(NotificationEvent::query()->sole()->read_at);
    }

    public function test_done_removes_the_own_entry_only(): void
    {
        // 65B (package 12c): the bank's export was made again (another file) and imported completely – the first file will never
        // be done, so Ada removes its entry with "Done". Toni's entry of the same file stays; nobody removes another's entry.
        $file = $this->statement(4);
        $this->upload($this->admin, $file);
        $treasurer = $this->administrator('Toni');
        $this->upload($treasurer, $file);
        [$ada, $toni] = NotificationEvent::query()->orderBy('id')->get()->all();
        $other = app(Notifier::class)->personal($this->admin, 'letters_pdf', 'Your letters PDF is ready');

        $this->actingAs($this->admin)->withSession(['two_factor_passed' => true]);
        Livewire::test(NotificationBell::class)->assertSeeHtml('Done: remove the entry')
            ->call('dismiss', $toni->id)->call('dismiss', $other->id); // not its own, or not of a bank import: nothing happens
        $this->assertSame(3, NotificationEvent::query()->count());
        Livewire::test(NotificationBell::class)->call('dismiss', $ada->id)->call('dismiss', $ada->id) // a double click
            ->assertDontSee('Bank import of')->assertSee('Your letters PDF is ready')->assertDontSeeHtml('Done: remove the entry');
        $this->assertSame([$toni->id, $other->id], NotificationEvent::query()->orderBy('id')->pluck('id')->all());

        // The same on the page of the notifications.
        $this->actingAs($treasurer);
        Livewire::test(NotificationsPage::class)->assertSeeHtml('Done: remove the entry')->call('dismiss', $toni->id)->assertDontSee('Bank import of');
        $this->assertSame([$other->id], NotificationEvent::query()->pluck('id')->all());

        // A later upload of the same file that stays incomplete brings the entry back for who uploads.
        $this->upload($this->admin, $file);
        $this->assertSame([$this->admin->id], NotificationEvent::query()->where('topic', BankImportNotice::TOPIC)->pluck('person_id')->all());
    }
}
