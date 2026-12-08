<?php

namespace Tests\Feature\People;

use App\Models\ContactPoint;
use App\Models\Person;
use App\Models\PublicForm;
use App\Models\SystemNotification;
use App\Support\Install\Defaults;
use App\Support\People\Guardianships;
use App\Support\Settings;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * The upgrade to 0.44 (P38, B1) on an installation of 0.43: children with several legal guardians keep the paying one, the
 * others become emergency contacts of the child (name, phone, e-mail address), their guardianship ends yesterday and their
 * person stays; a system notification lists the children. Public forms get a minimum age.
 */
class OneGuardianMigrationTest extends TestCase
{
    use RefreshDatabase;

    private const string MIGRATION = 'database/migrations/2027_10_10_000100_one_legal_guardian_per_child.php';

    /** The columns and tables of 0.43 that the update changes. */
    private function schemaOf043(): void
    {
        // Without the foreign key here: SQLite would rebuild "people" for it, and inside the transaction of the test the
        // rebuild deletes what refers to people (the update itself runs outside of a transaction, see the migration).
        Schema::table('people', fn (Blueprint $table) => $table->unsignedBigInteger('payer_id')->nullable());
        Schema::table('guardianships', fn (Blueprint $table) => $table->unsignedSmallInteger('emergency_sort')->nullable());
        Schema::table('emergency_contacts', fn (Blueprint $table) => $table->dropColumn('email'));
        // The primary flag of the numbers (up to N3; one number each here: since N3 the database allows one per person).
        if (! Schema::hasColumn('contact_points', 'is_primary')) {
            Schema::table('contact_points', fn (Blueprint $table) => $table->boolean('is_primary')->default(false));
        }
        Schema::table('public_forms', fn (Blueprint $table) => $table->dropColumn('min_age'));
        Schema::create('guardian_invitations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invited_by_id')->nullable()->constrained('people')->nullOnDelete();
            $table->string('token_hash', 64)->unique();
            $table->longText('data')->nullable();
            $table->timestamp('expires_at');
            $table->timestamp('used_at')->nullable();
            $table->timestamps();
        });
        DB::table('system_meta')->updateOrInsert(['key' => 'max_guardians'], ['value' => '3', 'created_at' => now(), 'updated_at' => now()]);
    }

    private function person(string $first, string $born = '1985-01-01', ?string $phone = null, ?string $email = null): Person
    {
        $person = Person::factory()->create(['first_name' => $first, 'last_name' => 'Ash', 'birth_date' => $born]);
        // Unguarded: the model knows its columns from before the old schema of this test (N3 removed is_primary).
        ContactPoint::unguarded(function () use ($person, $phone, $email): void {
            if ($phone !== null) {
                $person->contactPoints()->create(['type' => 'phone', 'value' => $phone, 'is_primary' => true]);
            }
            if ($email !== null) {
                $person->contactPoints()->create(['type' => 'email', 'value' => $email, 'is_primary' => true]);
            }
        });

        return $person;
    }

    /** @param  list<Person>  $guardians */
    private function link(Person $child, array $guardians, ?Person $payer = null): void
    {
        foreach ($guardians as $guardian) {
            DB::table('guardianships')->insert(['guardian_id' => $guardian->id, 'child_id' => $child->id, 'created_at' => now(), 'updated_at' => now()]);
        }
        DB::table('people')->where('id', $child->id)->update(['payer_id' => $payer?->id]);
    }

    public function test_children_keep_the_paying_legal_guardian_and_the_others_become_emergency_contacts(): void
    {
        $this->travelTo('2027-10-15 10:00');
        app(Defaults::class)->install('en');
        $this->schemaOf043();
        Settings::set('default_locale', 'de');
        Settings::set('guardian_until_age', '19');
        $form = DB::table('public_forms')->insertGetId(['slug' => 'camp', 'kind' => 'application', 'title' => json_encode('Camp'), 'active' => true, 'created_at' => now(), 'updated_at' => now()]);

        [$alex, $robin, $pat] = [$this->person('Alex', phone: '+43 1 111', email: 'alex@example.org'), $this->person('Robin', phone: '+43 1 222', email: 'robin@example.org'), $this->person('Pat')];
        [$kim, $sam, $lou, $max] = [$this->person('Kim', '2015-01-01'), $this->person('Sam', '2016-01-01'), $this->person('Lou', '2017-01-01'), $this->person('Max', '2018-01-01')];
        $this->link($kim, [$alex, $robin], payer: $robin);   // Robin pays: Robin stays, Alex becomes a contact
        $this->link($sam, [$alex, $robin, $pat], payer: $pat); // three legal guardians, Pat pays
        $this->link($lou, [$alex, $robin]);      // no payer stored: the one linked first stays
        $this->link($max, [$alex]);                           // one legal guardian: unchanged
        // Kim already had Alex as a contact (same name and phone): only the e-mail address is added, no second entry.
        DB::table('emergency_contacts')->insert(['person_id' => $kim->id, 'name' => 'Alex Ash', 'phone' => '+43 1 111', 'sort' => 3, 'created_at' => now(), 'updated_at' => now()]);
        // An anonymised legal guardian ends too but becomes no contact (there is nobody to call).
        $gone = $this->person('Gone');
        DB::table('people')->where('id', $gone->id)->update(['anonymised_at' => now()]);
        $this->link($max, [$gone]);
        // An ended guardianship of before does not count.
        DB::table('guardianships')->insert(['guardian_id' => $pat->id, 'child_id' => $kim->id, 'ends_on' => '2027-01-01', 'created_at' => now(), 'updated_at' => now()]);

        (require base_path(self::MIGRATION))->up();
        Settings::flush();

        $this->assertSame([$robin->id, $pat->id, $alex->id, $alex->id], array_map(fn (Person $c) => Guardianships::guardianId($c->id), [$kim, $sam, $lou, $max]));
        $this->assertSame(1, DB::table('guardianships')->where('child_id', $sam->id)->whereNull('ends_on')->count(), 'exactly one runs');
        $this->assertSame('2027-10-14', DB::table('guardianships')->where(['child_id' => $kim->id, 'guardian_id' => $alex->id])->value('ends_on'), 'ended yesterday');
        $this->assertSame('2027-01-01', DB::table('guardianships')->where(['child_id' => $kim->id, 'guardian_id' => $pat->id])->value('ends_on'), 'an ended one stays as it was');

        $contacts = fn (Person $child) => DB::table('emergency_contacts')->where('person_id', $child->id)->orderBy('sort')->get(['name', 'relation', 'phone', 'email'])->map(fn ($c) => (array) $c)->all();
        $this->assertSame([['name' => 'Alex Ash', 'relation' => null, 'phone' => '+43 1 111', 'email' => 'alex@example.org']], $contacts($kim), 'the known contact gets the e-mail address');
        $this->assertSame([
            ['name' => 'Alex Ash', 'relation' => 'erziehungsberechtigt', 'phone' => '+43 1 111', 'email' => 'alex@example.org'],
            ['name' => 'Robin Ash', 'relation' => 'erziehungsberechtigt', 'phone' => '+43 1 222', 'email' => 'robin@example.org'],
        ], $contacts($sam), 'the primary phone and e-mail address, in the language of the installation');
        $this->assertSame([['name' => 'Robin Ash', 'relation' => 'erziehungsberechtigt', 'phone' => '+43 1 222', 'email' => 'robin@example.org']], $contacts($lou));
        $this->assertSame([], $contacts($max), 'the anonymised one becomes no contact');
        $this->assertSame(1, DB::table('guardianships')->where('child_id', $max->id)->whereNull('ends_on')->count());
        $this->assertSame(4, Person::query()->whereIn('id', [$alex->id, $robin->id, $pat->id, $gone->id])->count(), 'their own people stay');

        // The report: which children were changed.
        $note = SystemNotification::query()->where('key', 'one_legal_guardian_per_child')->sole();
        $this->assertSame('Eine erziehungsberechtigte Person je Kind: 4 Kinder umgestellt', $note->text('title', 'de'));
        $this->assertStringContainsString('Kim Ash → Robin Ash (Notfallkontakt: Alex Ash)', $note->text('message', 'de'));
        $this->assertStringContainsString('Sam Ash → Pat Ash (emergency contact: Alex Ash, Robin Ash)', $note->text('message', 'en'));
        $this->assertStringContainsString('Lou Ash → Alex Ash', $note->text('message', 'en'));
        // The anonymised one is no contact, so the report does not call it one.
        $this->assertStringContainsString('Max Ash → Alex Ash.', $note->text('message', 'en'));
        $this->assertStringNotContainsString('emergency contact: '.$gone->refresh()->fullName(), $note->text('message', 'en'));
        $this->assertNull($note->resolved_at);

        // Gone: the payer, the order, the invitations, the highest number. Public forms got the age of majority.
        $this->assertFalse(Schema::hasColumn('people', 'payer_id'));
        $this->assertFalse(Schema::hasColumn('guardianships', 'emergency_sort'));
        $this->assertFalse(Schema::hasTable('guardian_invitations'));
        $this->assertNull(DB::table('system_meta')->where('key', 'max_guardians')->value('value'));
        $this->assertSame(19, (int) DB::table('public_forms')->where('id', $form)->value('min_age'));
        $this->assertSame(19, PublicForm::query()->findOrFail($form)->min_age);

        // Once more (an update cut off and run again): nothing changes.
        (require base_path(self::MIGRATION))->up();
        $this->assertSame(1, count($contacts($kim)));
        $this->assertSame(2, count($contacts($sam)));
    }

    /** An installation whose language is only set in its configuration (APP_LOCALE, no stored setting) gets English contacts. */
    public function test_the_relation_is_in_the_language_of_the_configuration_without_a_stored_language(): void
    {
        app(Defaults::class)->install('en');
        $this->schemaOf043();
        DB::table('system_meta')->where('key', 'default_locale')->delete();
        config(['app.locale' => 'en']);
        [$alex, $robin, $kim] = [$this->person('Alex'), $this->person('Robin', phone: '+43 1 222'), $this->person('Kim', '2015-01-01')];
        $this->link($kim, [$alex, $robin], payer: $alex);

        (require base_path(self::MIGRATION))->up();

        $this->assertSame('legal guardian', DB::table('emergency_contacts')->where('person_id', $kim->id)->value('relation'));
    }

    public function test_an_installation_without_several_legal_guardians_gets_no_notification(): void
    {
        app(Defaults::class)->install('en');
        $this->schemaOf043();
        $alex = $this->person('Alex');
        $kim = $this->person('Kim', '2015-01-01');
        $this->link($kim, [$alex], payer: $alex);

        (require base_path(self::MIGRATION))->up();

        $this->assertSame($alex->id, Guardianships::guardianId($kim->id));
        $this->assertSame(0, SystemNotification::query()->where('key', 'one_legal_guardian_per_child')->count());
        $this->assertSame(0, DB::table('emergency_contacts')->count());
    }
}
