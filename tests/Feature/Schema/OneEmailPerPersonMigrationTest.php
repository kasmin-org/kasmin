<?php

namespace Tests\Feature\Schema;

use App\Models\EmailChange;
use App\Models\Person;
use App\Support\Auth\Logins;
use App\Support\Install\Defaults;
use App\Support\System\UpgradeReport;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * N3 (200B): the update keeps one e-mail address and one mobile number per person and loses nothing – the others go into the
 * notes of the person and the audit log. A database of its own per test: the test changes the schema back to the one before N3
 * (MariaDB and MySQL commit at every change of the schema, a transaction would not undo it).
 */
class OneEmailPerPersonMigrationTest extends TestCase
{
    use DatabaseMigrations;

    private const string NAME = '2028_04_10_000200_one_email_and_one_mobile_per_person';

    protected function setUp(): void
    {
        parent::setUp();
        app(Defaults::class)->install('en');
        app()->setLocale('en');
    }

    private function migrate(): void
    {
        $migration = require database_path('migrations/'.self::NAME.'.php');
        $this->assertTrue(is_object($migration) && method_exists($migration, 'up'));
        $migration->up();
    }

    /**
     * @param  list<string>  $purposes
     */
    private function oldPoint(Person $person, string $type, string $value, array $purposes = [], bool $primary = false, bool $confirmed = false): int
    {
        return DB::table('contact_points')->insertGetId(['person_id' => $person->id, 'type' => $type, 'value' => $value, 'purposes' => json_encode($purposes),
            'is_primary' => $primary, 'verified_at' => $confirmed ? now()->subMonth() : null, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_the_update_keeps_one_address_and_one_number_and_loses_nothing(): void
    {
        // The contact points as before N3: several per person, with purposes and a primary one.
        Schema::table('contact_points', function (Blueprint $table) {
            $table->index('person_id', 'contact_points_person_before_n3'); // MariaDB/MySQL: the foreign key needs an index of its own
            $table->dropUnique(['person_id', 'type']);
            $table->json('purposes')->nullable();
            $table->boolean('is_primary')->default(false);
        });
        UpgradeReport::pull();
        $kim = Person::factory()->create(['first_name' => 'Kim', 'last_name' => 'Ash']);
        $this->oldPoint($kim, 'email', 'kim.info@example.org', ['information'], primary: true);
        $login = $this->oldPoint($kim, 'email', 'kim@example.org', ['login', 'information'], confirmed: true);
        $other = $this->oldPoint($kim, 'email', 'kim.invoices@example.org', ['invoices']);
        $this->oldPoint($kim, 'phone', '+43 1 1', ['emergency']);
        $this->oldPoint($kim, 'phone', '+43 660 2', ['information'], primary: true);
        // Without a login address: the primary one stays – unless another person keeps it (a family address).
        $lee = Person::factory()->create(['first_name' => 'Lee', 'last_name' => 'Ash']);
        $this->oldPoint($lee, 'email', 'kim@example.org', ['information'], primary: true);
        $this->oldPoint($lee, 'email', 'lee@example.org', ['information']);
        $sam = Person::factory()->create(['first_name' => 'Sam', 'last_name' => 'Oak']);
        $this->oldPoint($sam, 'email', 'sam@example.org', ['login'], primary: true);
        // A pending change of a removed address now replaces the one address.
        $change = EmailChange::query()->create(['person_id' => $kim->id, 'contact_point_id' => $other, 'token_hash' => str_repeat('a', 64), 'email' => 'kim.new@example.org', 'expires_at' => now()->addDay()]);

        // As an update does: the migration runs again in a batch of its own (the rollback after the test undoes only that).
        DB::table('migrations')->where('migration', self::NAME)->delete();
        $this->assertSame(0, Artisan::call('migrate', ['--force' => true]));

        $this->assertFalse(Schema::hasColumn('contact_points', 'purposes'));
        $this->assertFalse(Schema::hasColumn('contact_points', 'is_primary'));
        $kim->refresh();
        $this->assertSame(['kim@example.org', '+43 660 2'], [$kim->email, $kim->mobile]);
        $this->assertNotNull($kim->contactPoints()->where('type', 'email')->value('verified_at'), 'the login stays confirmed');
        $this->assertTrue(Logins::find('kim@example.org')?->is($kim));
        $this->assertStringContainsString('kim.info@example.org (Information)', (string) $kim->notes);
        $this->assertStringContainsString('kim.invoices@example.org (Invoices)', (string) $kim->notes);
        $this->assertStringContainsString('+43 1 1 (Emergency)', (string) $kim->notes);
        $this->assertSame(['lee@example.org', null], [$lee->refresh()->email, $lee->mobile], 'the shared address stays with the person who logs in with it');
        $this->assertStringContainsString('kim@example.org', (string) $lee->notes);
        $this->assertSame('sam@example.org', $sam->refresh()->email);
        $this->assertNull($sam->notes, 'nothing removed, no note');
        $this->assertSame($login, $change->refresh()->contact_point_id);

        $audit = DB::table('audit_events')->where('action', 'person.contacts_reduced')->where('subject_id', $kim->id)->sole();
        $this->assertSame('people', $audit->category);
        $removed = json_decode(is_string($audit->changes) ? $audit->changes : '', true);
        $this->assertIsArray($removed);
        $this->assertEqualsCanonicalizing(['kim.info@example.org', 'kim.invoices@example.org', '+43 1 1'], array_column((array) $removed['removed'], 'value'));
        $this->assertSame(['Every person now has exactly one e-mail address and one mobile number: 4 further addresses and numbers of 2 people were removed. They are in the notes of each person and in the audit log (person.contacts_reduced).'], UpgradeReport::pull());

        // The database allows one of each per person; running it again changes nothing.
        $this->migrate();
        $this->assertSame([], UpgradeReport::pull());
        $this->expectException(UniqueConstraintViolationException::class);
        DB::table('contact_points')->insert(['person_id' => $kim->id, 'type' => 'email', 'value' => 'second@example.org', 'created_at' => now(), 'updated_at' => now()]);
    }
}
