<?php

namespace Tests\Feature\Schema;

use App\Mail\LoginLinkMail;
use App\Models\EmailChange;
use App\Models\Person;
use App\Models\Role;
use App\Support\Auth\Logins;
use App\Support\Install\Defaults;
use App\Support\Schema\SchemaGuard;
use App\Support\Schema\SchemaStatus;
use App\Support\System\UpgradeReport;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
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

    /** The contact points as before N3: several per person, with purposes and a primary one. */
    private function schemaBeforeN3(): void
    {
        Schema::table('contact_points', function (Blueprint $table) {
            $table->index('person_id', 'contact_points_person_before_n3'); // MariaDB/MySQL: the foreign key needs an index of its own
            $table->dropUnique(['person_id', 'type']);
            $table->json('purposes')->nullable();
            $table->boolean('is_primary')->default(false);
        });
        UpgradeReport::pull();
    }

    public function test_the_update_keeps_one_address_and_one_number_and_loses_nothing(): void
    {
        $this->schemaBeforeN3();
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
        $report = UpgradeReport::pull();
        $this->assertSame('Every person now has exactly one e-mail address and one mobile number: 4 further addresses and numbers of 2 people were removed. They are in the notes of each person and in the audit log (person.contacts_reduced).', $report[0]);
        $this->assertCount(2, $report, 'and the address of Lee that opens a login now (test_review_n3_…)');

        // The database allows one of each per person; running it again changes nothing.
        $this->migrate();
        $this->assertSame([], UpgradeReport::pull());
        $this->expectException(UniqueConstraintViolationException::class);
        DB::table('contact_points')->insert(['person_id' => $kim->id, 'type' => 'email', 'value' => 'second@example.org', 'created_at' => now(), 'updated_at' => now()]);
    }

    /**
     * Review N3: every address is a login after the update. One that was not meant for the login before (information, or one
     * whose login the administration had taken away) opens it for the first time – the report names these people.
     */
    public function test_review_n3_the_report_names_the_people_whose_address_opens_a_login_for_the_first_time(): void
    {
        $this->schemaBeforeN3();
        $kim = Person::factory()->create(['first_name' => 'Kim', 'last_name' => 'Ash']);
        $this->oldPoint($kim, 'email', 'kim@example.org', ['login', 'information'], primary: true);
        $lee = Person::factory()->create(['first_name' => 'Lee', 'last_name' => 'Ash']);
        $this->oldPoint($lee, 'email', 'lee@example.org', ['information'], primary: true);
        $noa = Person::factory()->create(['first_name' => 'Noa', 'last_name' => 'Fir']);
        $this->oldPoint($noa, 'email', 'noa@example.org', []);

        $this->upgrade();

        $this->assertTrue(Logins::find('lee@example.org')?->is($lee), 'the address of Lee is a login now');
        $report = UpgradeReport::pull();
        $this->assertCount(1, $report);
        $this->assertStringContainsString('2 people can log in from now on with an address that was not meant for the login', $report[0]);
        $this->assertStringContainsString('Lee Ash (#'.$lee->id.'), Noa Fir (#'.$noa->id.')', $report[0]);
        $this->assertStringNotContainsString('Kim', $report[0]);
    }

    /**
     * Review N3: while the update is pending (new files, the database still with purposes), the administrator logs in to
     * press the upgrade button. The address may also be the information address of another person (entered earlier):
     * only the address with "login" counts, as before – otherwise the login went to that person and nobody could upgrade.
     */
    public function test_review_n3_while_the_update_is_pending_the_login_address_decides(): void
    {
        Mail::fake();
        $this->schemaBeforeN3();
        $lee = Person::factory()->create(['first_name' => 'Lee', 'last_name' => 'Ash']);
        $this->oldPoint($lee, 'email', 'ada@example.org', ['information'], primary: true);
        $ada = Person::factory()->create(['first_name' => 'Ada', 'last_name' => 'Admin', 'birth_date' => '1980-01-01']);
        $ada->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $this->oldPoint($ada, 'email', 'ada@example.org', ['login'], primary: true, confirmed: true);
        DB::table('migrations')->where('migration', self::NAME)->delete();
        $this->assertSame(SchemaStatus::UpgradeRequired, app(SchemaGuard::class)->status(fresh: true));

        $this->assertTrue(Logins::find('ada@example.org')?->is($ada));
        $this->assertFalse(Logins::allows($lee), 'an information address opens no login yet');
        $this->post('/login', ['email' => 'ada@example.org'])->assertRedirect('/login/code');
        Mail::assertSent(LoginLinkMail::class, fn (LoginLinkMail $mail) => $mail->hasTo('ada@example.org'));
        $this->upgrade();
        $this->assertSame($ada->id, Logins::find('ada@example.org')->id, 'after the update, too');
    }

    /** As an update does: the migration runs in a batch of its own (the rollback after the test undoes only that). */
    private function upgrade(): void
    {
        DB::table('migrations')->where('migration', self::NAME)->delete();
        $this->assertSame(0, Artisan::call('migrate', ['--force' => true]));
    }
}
