<?php

namespace Tests\Feature\People;

use App\Models\Event;
use App\Models\Form;
use App\Models\Person;
use App\Support\Install\Defaults;
use App\Support\People\Guardianships;
use App\Support\Settings;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * The upgrade to 0.34 (R2) converts the families of an existing installation once: links stay, the invoice recipient
 * pays, the address goes to the members, the further emergency contacts to the invoice recipient; then families are gone.
 * The upgrade to 0.44 (P38) then keeps the paying legal guardian of each child; the others become emergency contacts.
 */
class FamiliesMigrationTest extends TestCase
{
    use RefreshDatabase;

    private const string MIGRATION = 'database/migrations/2027_04_10_000100_replace_families_by_guardianships.php';

    private const string ONE_GUARDIAN = 'database/migrations/2027_10_10_000100_one_legal_guardian_per_child.php';

    /** The tables and columns of 0.33, as an existing installation has them. */
    private function oldSchema(): void
    {
        // The paying legal guardian (0.34–0.43), so that the update of 0.34 does not add it with a foreign key: SQLite would
        // rebuild "people" for it, and inside the transaction of the test that deletes what refers to people.
        if (! Schema::hasColumn('people', 'payer_id')) {
            Schema::table('people', fn (Blueprint $table) => $table->unsignedBigInteger('payer_id')->nullable());
        }
        // The primary flag of the numbers (up to N3): the update of 0.44 orders by it. SQLite takes an unknown column in quotes for a
        // text and went on; MariaDB and MySQL refuse the query, and Alex was no emergency contact.
        if (! Schema::hasColumn('contact_points', 'is_primary')) {
            Schema::table('contact_points', fn (Blueprint $table) => $table->boolean('is_primary')->default(false));
        }
        // Gone since 0.44 (P38): the invitations of further legal guardians (minimal, as far as the update uses them).
        if (! Schema::hasTable('guardian_invitations')) {
            Schema::create('guardian_invitations', function (Blueprint $table) {
                $table->id();
                $table->foreignId('invited_by_id')->nullable()->constrained('people')->nullOnDelete();
                $table->string('token_hash', 64)->unique();
                $table->longText('data')->nullable();
                $table->timestamp('expires_at');
                $table->timestamp('used_at')->nullable();
                $table->timestamps();
            });
        }
        Schema::create('households', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->string('name');
            $table->string('street')->nullable();
            $table->string('postal_code', 16)->nullable();
            $table->string('city')->nullable();
            $table->string('country', 2)->default('AT');
            $table->string('locale', 5)->default('de');
            $table->foreignId('invoice_recipient_id')->nullable()->constrained('people')->nullOnDelete();
            $table->timestamps();
        });
        Schema::create('household_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('household_id')->constrained()->cascadeOnDelete();
            $table->foreignId('person_id')->constrained('people')->cascadeOnDelete();
            $table->string('role', 16);
            $table->timestamps();
        });
        Schema::create('household_emergency_contacts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('household_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('relation')->nullable();
            $table->string('phone');
            $table->string('note')->nullable();
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();
        });
        foreach (['invoices', 'payments', 'refunds', 'outgoing_mails', 'incoming_mails', 'guardian_invitations', 'registration_answers'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->foreignId('household_id')->nullable()->constrained()->nullOnDelete();
            });
        }
        Schema::table('registration_answers', function (Blueprint $table) {
            $table->unique(['event_id', 'household_id', 'form_id']);
        });
    }

    public function test_existing_families_are_converted_once(): void
    {
        app(Defaults::class)->install('en');
        $this->oldSchema();
        $alex = Person::factory()->create(['first_name' => 'Alex', 'birth_date' => '1985-01-01']);
        $robin = Person::factory()->create(['first_name' => 'Robin', 'birth_date' => '1986-01-01', 'street' => 'Own street 9', 'city' => 'Graz']);
        $kim = Person::factory()->create(['first_name' => 'Kim', 'birth_date' => '2015-01-01']);
        $sam = Person::factory()->create(['first_name' => 'Sam', 'birth_date' => '2016-01-01']);
        $id = DB::table('households')->insertGetId(['public_id' => '01JXAMPLE0000000000000001', 'name' => 'Ash', 'street' => 'Lane 1', 'postal_code' => '1010', 'city' => 'Vienna', 'country' => 'AT',
            'invoice_recipient_id' => $robin->id, 'created_at' => now(), 'updated_at' => now()]);
        foreach ([[$alex, 'guardian'], [$robin, 'guardian'], [$kim, 'child'], [$sam, 'child']] as [$person, $role]) {
            DB::table('household_members')->insert(['household_id' => $id, 'person_id' => $person->id, 'role' => $role, 'created_at' => now(), 'updated_at' => now()]);
        }
        $kim->guardians()->attach($alex->id); // Sam has no link yet: the family made it
        DB::table('household_emergency_contacts')->insert(['household_id' => $id, 'name' => 'Grandma', 'relation' => 'grandmother', 'phone' => '+43 2', 'sort' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $credit = DB::table('payments')->insertGetId(['amount_cents' => 2000, 'paid_on' => '2027-01-02', 'method' => 'bank', 'match' => 'credit', 'household_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        $event = Event::query()->create(['title' => 'Camp', 'starts_at' => '2027-07-01', 'ends_at' => '2027-07-08', 'status' => 'open']);
        DB::table('participations')->insert(['event_id' => $event->id, 'person_id' => $sam->id, 'role_key' => 'child', 'status' => 'registered', 'registered_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        $form = Form::query()->create(['key' => 'questions', 'kind' => 'registration', 'name' => 'Questions', 'version' => 1]);
        DB::table('registration_answers')->insert(['event_id' => $event->id, 'form_id' => $form->id, 'household_id' => $id, 'form_version' => 1, 'values' => '{"cake":"yes"}', 'created_at' => now(), 'updated_at' => now()]);
        $template = DB::table('mail_template_contents')->first();
        $this->assertNotNull($template);
        DB::table('mail_template_contents')->where('id', $template->id)->update(['subject' => 'Hello {{ family.name }}']);
        Settings::set('max_guardians', '5');

        (require base_path(self::MIGRATION))->up();
        Settings::flush();

        // Links: the legal guardians of the family are the legal guardians of its children; the invoice recipient pays.
        $running = fn (Person $child) => DB::table('guardianships')->where('child_id', $child->id)->whereNull('ends_on')->orderBy('id')->pluck('guardian_id')->map(fn ($id) => (int) $id)->all();
        $this->assertSame([$alex->id, $robin->id], $running($kim));
        $this->assertSame([$alex->id, $robin->id], $running($sam));
        $this->assertSame([$robin->id, $robin->id], array_map(fn (Person $p) => (int) DB::table('people')->where('id', $p->id)->value('payer_id'), [$kim, $sam]));
        $kim->refresh();
        // The address goes to every member without one; an own address stays.
        $this->assertSame(['Lane 1', '1010', 'Vienna', 'AT'], [$kim->street, $kim->postal_code, $kim->city, $kim->country]);
        $this->assertSame('Lane 1', $alex->refresh()->street);
        $this->assertSame(['Own street 9', 'Graz'], [$robin->refresh()->street, $robin->city]);
        // The further emergency contacts go to the invoice recipient; they apply to its children.
        $this->assertSame(['Grandma'], $robin->emergencyContacts()->pluck('name')->all());
        $this->assertSame(0, $alex->emergencyContacts()->count());
        // The credit belongs to the paying person; the family answer to the child that takes part.
        $this->assertSame($robin->id, (int) DB::table('payments')->where('id', $credit)->value('payer_id'));
        $this->assertSame($sam->id, (int) DB::table('registration_answers')->where('form_id', $form->id)->value('person_id'));
        // At most three legal guardians per child from now on; the family placeholder is replaced.
        $this->assertSame('3', Settings::get('max_guardians'));
        $this->assertSame('Hello {{ recipient.last_name }}', DB::table('mail_template_contents')->where('id', $template->id)->value('subject'));
        // Families are gone.
        foreach (['households', 'household_members', 'household_emergency_contacts'] as $table) {
            $this->assertFalse(Schema::hasTable($table), $table);
        }
        foreach (['invoices', 'payments', 'refunds', 'outgoing_mails', 'incoming_mails', 'guardian_invitations', 'registration_answers'] as $table) {
            $this->assertFalse(Schema::hasColumn($table, 'household_id'), $table);
        }

        // Once more (e.g. after a broken upgrade): nothing happens.
        (require base_path(self::MIGRATION))->up();
        $this->assertSame(1, $robin->emergencyContacts()->count());

        // 0.44 (P38): the paying legal guardian stays, Alex becomes an emergency contact of both children; Alex stays a person.
        (require base_path(self::ONE_GUARDIAN))->up();
        Settings::flush();
        $this->assertSame([$robin->id, $robin->id], [Guardianships::guardianId($kim->id), Guardianships::guardianId($sam->id)]);
        $this->assertSame(['Alex '.$alex->last_name], $kim->emergencyContacts()->pluck('name')->all());
        $this->assertSame(['Alex '.$alex->last_name], $sam->emergencyContacts()->pluck('name')->all());
        $this->assertNotNull(Person::query()->find($alex->id));
        $this->assertNull(Settings::get('max_guardians'));
        $this->assertFalse(Schema::hasColumn('people', 'payer_id'));
        $this->assertFalse(Schema::hasTable('guardian_invitations'));
    }

    public function test_long_family_addresses_old_refunds_and_waiting_plans_survive_the_update(): void
    {
        app(Defaults::class)->install('en');
        $this->oldSchema();
        $alex = Person::factory()->create(['first_name' => 'Alex', 'birth_date' => '1985-01-01']);
        $kim = Person::factory()->create(['first_name' => 'Kim', 'birth_date' => '2015-01-01']);
        $id = DB::table('households')->insertGetId(['public_id' => '01JXAMPLE0000000000000002', 'name' => 'Ash', 'street' => str_repeat('Long street ', 20), 'postal_code' => '1010',
            'city' => str_repeat('City', 40), 'country' => 'at', 'invoice_recipient_id' => $alex->id, 'created_at' => now(), 'updated_at' => now()]);
        foreach ([[$alex, 'guardian'], [$kim, 'child']] as [$person, $role]) {
            DB::table('household_members')->insert(['household_id' => $id, 'person_id' => $person->id, 'role' => $role, 'created_at' => now(), 'updated_at' => now()]);
        }
        // 0.33 stored the refund of a family's credit with the family only.
        $refund = DB::table('refunds')->insertGetId(['household_id' => $id, 'amount_cents' => 1500, 'reason' => 'Credit', 'status' => 'proposed', 'created_at' => now(), 'updated_at' => now()]);
        // A request for approval of 0.33 with a plan by families.
        $automation = DB::table('automations')->where('key', 'membership_invoices')->value('id');
        $run = DB::table('automation_runs')->insertGetId(['automation_id' => $automation, 'trigger' => 'manual', 'plan' => json_encode([['key' => 'group:'.$id, 'label' => 'Ash']]),
            'status' => 'pending_approval', 'expires_at' => now()->addDays(3), 'created_at' => now(), 'updated_at' => now()]);

        (require base_path(self::MIGRATION))->up();

        // MariaDB/MySQL refuse values longer than the columns of the person (and the update would lose the address).
        $this->assertSame(200, mb_strlen((string) $kim->refresh()->street));
        $this->assertSame(120, mb_strlen((string) $kim->city));
        $this->assertSame('AT', $kim->country);
        $this->assertSame($alex->id, (int) DB::table('refunds')->where('id', $refund)->value('payer_id'), 'the refund keeps a person');
        $this->assertSame('expired', DB::table('automation_runs')->where('id', $run)->value('status'), 'would report "already invoiced" and invoice nobody');
    }

    public function test_a_new_installation_has_no_families(): void
    {
        $this->assertFalse(Schema::hasTable('households'));
        $this->assertTrue(Schema::hasTable('emergency_contacts'));
        $this->assertTrue(Schema::hasColumns('people', ['street', 'postal_code', 'city', 'country']));
        $this->assertFalse(Schema::hasColumn('people', 'payer_id'), 'the legal guardian pays (0.44)');
        $this->assertTrue(Schema::hasColumn('payments', 'payer_id'));
        $this->assertTrue(Schema::hasColumn('emergency_contacts', 'email'));
        $this->assertFalse(Schema::hasTable('guardian_invitations'));
    }
}
