<?php

namespace Tests\Feature\Import;

use App\Models\Event;
use App\Models\EventRole;
use App\Models\ImportBatch;
use App\Models\Participation;
use App\Models\Person;
use App\Support\Import\PeopleImporter;
use App\Support\Install\Defaults;
use App\Support\People\Guardianships;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * A club comes over in more than one run: a file in parts, the same file again after a correction, a history of
 * memberships. Every run finds the people of the runs before (no second legal guardian without e-mail address, no second
 * membership), and what would stop the import is found by the dry run.
 */
class ImportAgainTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app(Defaults::class)->install('en');
        app()->setLocale('en');
    }

    private static function day(mixed $value): ?string
    {
        return $value instanceof \DateTimeInterface ? $value->format('Y-m-d') : null;
    }

    private function importer(): PeopleImporter
    {
        return app(PeopleImporter::class);
    }

    /**
     * @param  array<string, mixed>  $row
     * @return list<string>
     */
    private function messages(array $row): array
    {
        return $this->importer()->plan([$row], 'old')['rows'][0]['messages'];
    }

    public function test_the_dry_run_finds_what_would_stop_the_import(): void
    {
        $long = str_repeat('x', 121);
        $this->assertContains('first_name is longer than 120 characters', $this->messages(['first_name' => $long, 'last_name' => 'Ash']));
        $this->assertContains('source_id is longer than 191 characters', $this->messages(['source_id' => str_repeat('1', 192), 'first_name' => 'Ann', 'last_name' => 'Ash']));
        $this->assertContains('postal_code may contain only letters, digits, spaces and hyphens', $this->messages(['first_name' => 'Ann', 'last_name' => 'Ash', 'postal_code' => '1010/Vienna']));
        $this->assertStringContainsString('longer than 150', implode(' ', $this->messages(['first_name' => 'Ann', 'last_name' => 'Ash', 'groups' => 'Band, '.str_repeat('g', 151)])));
        $this->assertStringContainsString('gender is none of', implode(' ', $this->messages(['first_name' => 'Ann', 'last_name' => 'Ash', 'gender' => 'maybe'])));
        // The words of a spreadsheet are taken.
        $this->importer()->import([
            ['source_id' => '1', 'first_name' => 'Ann', 'last_name' => 'Ash', 'gender' => 'W', 'notes' => 'Plays the violin'],
            ['source_id' => '2', 'first_name' => 'Ben', 'last_name' => 'Ash', 'gender' => 'männlich'],
            ['source_id' => '3', 'first_name' => 'Cy', 'last_name' => 'Ash', 'gender' => 'd'],
        ], 'old');
        $this->assertSame(['female', 'male', 'diverse'], Person::query()->orderBy('first_name')->pluck('gender')->all());
        $this->assertSame('Plays the violin', Person::query()->where('first_name', 'Ann')->value('notes'));
    }

    public function test_the_dry_run_tells_about_addresses_it_will_not_store(): void
    {
        $rows = [
            ['first_name' => 'Ann', 'last_name' => 'Ash', 'email' => 'home@example.org'],
            ['first_name' => 'Ben', 'last_name' => 'Ash', 'email' => 'home@example.org'],
            ['first_name' => 'Cy', 'last_name' => 'Ash', 'birth_date' => '2016-01-01', 'email' => 'cy@example.org', 'guardian1_first_name' => 'Ann'],
        ];
        $plan = $this->importer()->plan($rows, 'old')['rows'];
        $this->assertSame([], $plan[0]['messages']);
        $this->assertStringContainsString('is the address of row 1 too', implode(' ', $plan[1]['messages']));
        $this->assertStringContainsString('email of a child row is not stored', implode(' ', $plan[2]['messages']));
        $batch = $this->importer()->import($rows, 'old');
        $this->assertStringContainsString('email of a child row is not stored', (string) json_encode($batch->stats['errors'] ?? null));
    }

    public function test_legal_guardians_without_e_mail_are_found_again(): void
    {
        $row = ['source_id' => 'c1', 'first_name' => 'Ann', 'last_name' => 'Ash', 'birth_date' => '2016-01-01', 'guardian1_first_name' => 'Chris'];
        $this->importer()->import([$row], 'old');
        $this->importer()->import([$row], 'old'); // the same file again
        $this->assertSame(1, Person::query()->where('first_name', 'Chris')->count());

        // A file in parts: the sibling in the second part with the same family, or with the same mobile number.
        $this->importer()->import([['source_id' => 'd1', 'first_name' => 'Dan', 'last_name' => 'Day', 'birth_date' => '2015-01-01', 'family' => 'F7', 'guardian1_first_name' => 'Eve']], 'old');
        $this->importer()->import([['source_id' => 'd2', 'first_name' => 'Dot', 'last_name' => 'Day', 'birth_date' => '2017-01-01', 'family' => 'F7', 'guardian1_first_name' => 'Eve']], 'old');
        $this->assertSame(1, Person::query()->where('first_name', 'Eve')->count());
        $this->importer()->import([['source_id' => 'g1', 'first_name' => 'Gus', 'last_name' => 'Gray', 'birth_date' => '2015-01-01', 'guardian1_first_name' => 'Hal', 'guardian1_mobile' => '+43 660 1111111']], 'old');
        $this->importer()->import([['source_id' => 'g2', 'first_name' => 'Gia', 'last_name' => 'Gray', 'birth_date' => '2017-01-01', 'guardian1_first_name' => 'Hal', 'guardian1_mobile' => '+43 660 1111111']], 'old');
        $hal = Person::query()->where('first_name', 'Hal')->sole();
        $this->assertSame(2, $hal->wards()->count());
        // The same name in another family without anything in common stays another person.
        $this->importer()->import([['source_id' => 'h1', 'first_name' => 'Ivy', 'last_name' => 'Gray', 'birth_date' => '2016-01-01', 'guardian1_first_name' => 'Hal']], 'old');
        $this->assertSame(2, Person::query()->where('first_name', 'Hal')->count());
        $this->assertSame('Hal', Guardianships::guardianOf(Person::query()->where('first_name', 'Ivy')->sole())?->first_name);

        // The rollback of the last run takes what it created with it.
        $batch = ImportBatch::query()->where('kind', 'people')->orderByDesc('id')->firstOrFail();
        $this->importer()->rollback($batch);
        $this->assertSame(1, Person::query()->where('first_name', 'Hal')->count());
    }

    public function test_memberships_are_corrected_and_a_history_is_imported_once(): void
    {
        $row = ['source_id' => 'm1', 'first_name' => 'Ann', 'last_name' => 'Ash', 'membership_type' => 'Regular member', 'membership_start' => '2015-01-01'];
        $this->importer()->import([$row], 'old');
        $ann = Person::query()->where('first_name', 'Ann')->sole();
        $days = fn (): array => $ann->memberships()->oldest('starts_on')->get()->map(fn ($m) => [self::day($m->getAttribute('starts_on')), self::day($m->getAttribute('ends_on'))])->all();
        // The day of leaving and a corrected day of joining change the membership; nothing new.
        $this->importer()->import([$row + ['membership_end' => '2020-12-31']], 'old');
        $this->importer()->import([['membership_start' => '2014-06-01'] + $row], 'old');
        $this->assertSame([['2014-06-01', '2020-12-31']], $days());
        // A first day after the end: a membership of its own.
        $this->importer()->import([['membership_start' => '2023-01-01'] + $row], 'old');
        $this->assertSame([['2014-06-01', '2020-12-31'], ['2023-01-01', null]], $days());

        // A history in one cell, twice.
        $history = ['source_id' => 'm2', 'first_name' => 'Ben', 'last_name' => 'Ash', 'memberships' => 'Regular member:01.01.2015:31.12.2018; Honorary member:2021-01-01:'];
        $this->assertSame([], $this->messages($history));
        $this->importer()->import([$history], 'old');
        $this->importer()->import([$history], 'old');
        $ben = Person::query()->where('first_name', 'Ben')->sole();
        $this->assertSame([['Regular member', '2015-01-01', '2018-12-31'], ['Honorary member', '2021-01-01', null]],
            $ben->memberships()->with('type')->oldest('starts_on')->get()->map(fn ($m) => [$m->type?->name, self::day($m->getAttribute('starts_on')), self::day($m->getAttribute('ends_on'))])->all());
        $this->assertSame(0, $ben->memberships()->sum('joining_fee_cents'), 'imported members have joined before');
        $this->assertStringContainsString('every entry needs its first day', implode(' ', $this->messages(['first_name' => 'Cy', 'last_name' => 'Ash', 'memberships' => 'Regular member'])));
        $this->assertStringContainsString('unknown memberships', implode(' ', $this->messages(['first_name' => 'Cy', 'last_name' => 'Ash', 'memberships' => 'Gold:2020-01-01:'])));
    }

    public function test_participations_name_the_event_by_its_id_when_the_title_is_not_enough(): void
    {
        $camp = fn (string $year) => tap(Event::query()->create(['title' => 'Summer camp', 'starts_at' => $year.'-08-01 09:00', 'ends_at' => $year.'-08-08 16:00', 'status' => 'finished']),
            fn (Event $e) => $e->roles()->create(EventRole::template('child') + ['sort' => 1]));
        $first = $camp('2024');
        $second = $camp('2025');
        $this->assertStringContainsString('several events have the title "Summer camp"', implode(' ', $this->messages(['first_name' => 'Ann', 'last_name' => 'Ash', 'participations' => 'Summer camp'])));
        $row = ['first_name' => 'Ann', 'last_name' => 'Ash', 'birth_date' => '2014-01-01', 'participations' => $second->public_id.':Child:attended'];
        $this->assertSame([], $this->messages($row));
        $this->importer()->import([$row], 'old');
        $this->assertSame([$second->id], Participation::query()->pluck('event_id')->all());
        $this->assertNotSame($first->id, $second->id);
    }

    public function test_further_emergency_contacts_come_with_the_right_to_health_data(): void
    {
        $row = ['source_id' => 'e1', 'first_name' => 'Ann', 'last_name' => 'Ash', 'emergency_contacts' => 'Gran Ash:+43 660 2222222:grandmother; Uncle Bo:+43 660 3333333::bo@example.org'];
        $this->assertSame([], $this->messages($row)); // the command line may
        $this->importer()->import([$row], 'old');
        $this->importer()->import([$row], 'old');
        $ann = Person::query()->where('first_name', 'Ann')->sole();
        $this->assertSame([['Gran Ash', 'grandmother', null], ['Uncle Bo', null, 'bo@example.org']],
            $ann->emergencyContacts()->orderBy('sort')->get()->map(fn ($c) => [$c->name, $c->relation, $c->email])->all());
        $this->assertStringContainsString('needs a name and a phone number', implode(' ', $this->messages(['first_name' => 'Ben', 'last_name' => 'Ash', 'emergency_contacts' => 'Gran Ash'])));
    }
}
