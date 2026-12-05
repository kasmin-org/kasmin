<?php

namespace Tests\Feature\Schema;

use App\Models\Event;
use App\Models\MembershipType;
use App\Models\Participation;
use App\Models\Person;
use App\Support\Install\Defaults;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Guest invitations removed (review 0.44, PA05): an installation of an older version loses the table of the invitations, the
 * setting "guests per registration", the switch "guests register in this role" and the link of a guest to the inviting
 * registration – and nothing else.
 */
class RemoveGuestInvitationsMigrationTest extends TestCase
{
    // Not in a transaction: the migration rebuilds "participations" on SQLite, as it does on a real installation.
    use DatabaseMigrations;

    private const string MIGRATION = '2028_01_10_000200_remove_guest_invitations';

    protected function setUp(): void
    {
        parent::setUp();
        app(Defaults::class)->install('en');
        app()->setLocale('en');
    }

    public function test_the_migration_drops_the_invitations_on_an_existing_installation(): void
    {
        // The schema of a version with guest invitations.
        Schema::table('events', fn (Blueprint $table) => $table->unsignedTinyInteger('max_guests')->default(0));
        Schema::table('event_roles', fn (Blueprint $table) => $table->boolean('for_guests')->default(false));
        Schema::table('participations', fn (Blueprint $table) => $table->foreignId('guest_of_id')->nullable()->constrained('participations')->nullOnDelete());
        Schema::create('guest_invitations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('participation_id')->constrained()->cascadeOnDelete();
            $table->string('email', 254)->nullable();
            $table->string('token_hash', 64)->unique();
            $table->timestamp('expires_at');
            $table->timestamp('used_at')->nullable();
            $table->timestamps();
        });
        $event = Event::query()->create(['title' => 'Alumni', 'starts_at' => '2027-07-01 09:00', 'ends_at' => '2027-07-03 16:00', 'status' => 'open']);
        DB::table('events')->where('id', $event->id)->update(['max_guests' => 2]);
        $event->roles()->create(['name' => 'Members', 'registered_by' => 'self']);
        $event->roles()->create(['name' => 'Guests', 'registered_by' => 'self']);
        DB::table('event_roles')->where('role_key', 'guests')->update(['for_guests' => true]);
        $host = Participation::query()->create(['event_id' => $event->id, 'person_id' => Person::factory()->create()->id, 'role_key' => 'members', 'status' => 'registered', 'registered_at' => now()]);
        $guest = Participation::query()->create(['event_id' => $event->id, 'person_id' => Person::factory()->create()->id, 'role_key' => 'guests', 'status' => 'registered', 'registered_at' => now()]);
        DB::table('participations')->where('id', $guest->id)->update(['guest_of_id' => $host->id]);
        DB::table('guest_invitations')->insert(['participation_id' => $host->id, 'email' => 'friend@example.org', 'token_hash' => str_repeat('a', 64), 'expires_at' => '2027-07-01 09:00']);
        // A row that refers to a registration: the rebuild of "participations" on SQLite must not take it along.
        $type = MembershipType::query()->create(['name' => 'Event member', 'validity' => 'event']);
        $membership = $guest->person?->memberships()->create(['membership_type_id' => $type->id, 'starts_on' => '2027-07-01', 'participation_id' => $guest->id]);

        DB::table('migrations')->where('migration', self::MIGRATION)->delete();
        $this->assertSame(0, Artisan::call('migrate', ['--force' => true]));

        $this->assertFalse(Schema::hasTable('guest_invitations'));
        $this->assertFalse(Schema::hasColumn('events', 'max_guests'));
        $this->assertFalse(Schema::hasColumn('event_roles', 'for_guests'));
        $this->assertFalse(Schema::hasColumn('participations', 'guest_of_id'));
        $this->assertSame(2, Participation::query()->count(), 'the registrations of the guests stay');
        $this->assertSame(['members', 'guests'], $event->roles()->pluck('role_key')->all());
        $this->assertSame($guest->id, DB::table('memberships')->where('id', $membership?->id)->value('participation_id'));

        // Again, and on a fresh installation: nothing left to do.
        (require database_path('migrations/'.self::MIGRATION.'.php'))->up();
        $this->assertFalse(Schema::hasTable('guest_invitations'));
    }
}
