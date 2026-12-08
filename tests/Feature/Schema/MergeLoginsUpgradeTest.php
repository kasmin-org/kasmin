<?php

namespace Tests\Feature\Schema;

use App\Mail\LoginLinkMail;
use App\Models\ApiToken;
use App\Models\Invoice;
use App\Models\Person;
use App\Models\Role;
use App\Support\Auth\LegacyLogins;
use App\Support\Auth\Logins;
use App\Support\Install\Defaults;
use App\Support\Schema\SchemaGuard;
use App\Support\Schema\SchemaStatus;
use Illuminate\Database\Console\Migrations\FreshCommand;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use PragmaRX\Google2FA\Google2FA;
use Tests\Support\SnapshotFreshCommand;
use Tests\TestCase;

/**
 * The upgrade to 0.34 that merges the logins into the people (R26): an installation of the versions before has the table
 * "users". The files of 0.34 are installed over it; an administrator logs in with the old tables, presses the button,
 * and stays logged in. Every reference moves to the person of the login – even when the numbers of logins and people
 * are crossed.
 */
class MergeLoginsUpgradeTest extends TestCase
{
    // Not in a transaction: SQLite cannot switch off the checks of foreign keys within one, and rebuilding a table would
    // delete what refers to it (the migration itself runs without a transaction for this reason).
    use DatabaseMigrations;

    private const string MIGRATION = '2027_05_10_100000_merge_logins_into_people';

    private Person $ada;

    /** The upgrade starts from the schema the real migrations build, not from the snapshot of it. */
    protected function useSchemaSnapshot(): bool
    {
        return false;
    }

    private Person $gil;

    private string $secret;

    protected function setUp(): void
    {
        parent::setUp();
        app()->setLocale('en');
        app(Defaults::class)->install('en');
        Storage::fake('local');
        config(['kasmin.second_factor' => false]);

        $this->contactPointsOf033();
        $this->ada = Person::factory()->create(['first_name' => 'Ada', 'last_name' => 'Admin', 'birth_date' => '1980-01-01']);
        $this->point($this->ada, 'admin@example.org', ['login', 'information']);
        $this->ada->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $this->gil = Person::factory()->create(['first_name' => 'Gil', 'last_name' => 'Guardian', 'birth_date' => '1985-01-01']);
        $this->point($this->gil, 'gil@example.org', ['information']);
        $this->secret = (new Google2FA)->generateSecretKey(32);
        $this->oldDatabase();
        // Before 0.34 nothing stopped a second person from having "login" on the same address (e.g. a family address).
        $hal = Person::factory()->create(['first_name' => 'Hal', 'last_name' => 'Family', 'birth_date' => '1984-01-01']);
        DB::table('contact_points')->insert(['person_id' => $hal->id, 'type' => 'email', 'value' => 'admin@example.org', 'purposes' => json_encode(['login', 'information']),
            'is_primary' => true, 'verified_at' => now()->subYear(), 'created_at' => now(), 'updated_at' => now()]);
    }

    /**
     * The contact points as up to 0.33 (and until N3): several per person, with purposes and a primary one; the upgrade then
     * also runs N3, which keeps one address per person.
     */
    private function contactPointsOf033(): void
    {
        Schema::table('contact_points', function (Blueprint $table) {
            $table->index('person_id', 'contact_points_person_before_n3'); // MariaDB/MySQL: the foreign key needs an index of its own
            $table->dropUnique(['person_id', 'type']);
            $table->json('purposes')->nullable();
            $table->boolean('is_primary')->default(false);
        });
        Schema::table('people', fn (Blueprint $table) => $table->dropColumn('notes'));
        DB::table('migrations')->where('migration', '2028_04_10_000200_one_email_and_one_mobile_per_person')->delete();
    }

    /** @param  list<string>  $purposes */
    private function point(Person $person, string $email, array $purposes): void
    {
        DB::table('contact_points')->insert(['person_id' => $person->id, 'type' => 'email', 'value' => $email, 'purposes' => json_encode($purposes), 'is_primary' => true, 'created_at' => now(), 'updated_at' => now()]);
    }

    /** The tables of the logins as up to 0.33: login 1 belongs to Gil (person 2), login 2 to Ada (person 1), login 3 to nobody. */
    private function oldDatabase(): void
    {
        $this->assertSame([1, 2], [$this->ada->id, $this->gil->id]);
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->foreignId('person_id')->nullable()->unique()->constrained('people')->nullOnDelete();
            $table->string('name');
            $table->string('email')->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->rememberToken();
            $table->text('two_factor_secret')->nullable();
            $table->timestamp('two_factor_confirmed_at')->nullable();
            $table->timestamp('last_login_at')->nullable();
            $table->timestamps();
        });
        Schema::create('password_reset_tokens', fn (Blueprint $t) => $t->string('email')->primary());
        DB::table('users')->insert([
            ['id' => 1, 'person_id' => 2, 'name' => 'Gil', 'email' => 'gil.login@example.org', 'password' => 'x', 'two_factor_secret' => null, 'two_factor_confirmed_at' => null, 'last_login_at' => '2026-10-01 10:00:00'],
            ['id' => 2, 'person_id' => 1, 'name' => 'Ada', 'email' => 'admin@example.org', 'password' => 'x', 'two_factor_secret' => encrypt($this->secret, false), 'two_factor_confirmed_at' => '2026-09-01 10:00:00', 'last_login_at' => '2026-11-01 10:00:00'],
            ['id' => 3, 'person_id' => null, 'name' => 'Nobody', 'email' => 'nobody@example.org', 'password' => 'x', 'two_factor_secret' => null, 'two_factor_confirmed_at' => null, 'last_login_at' => null],
        ]);

        // Tables that belonged to a login …
        Schema::drop('login_tokens');
        Schema::create('login_tokens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('token_hash', 64)->unique();
            $table->string('code_hash', 64)->nullable();
            $table->string('purpose', 32);
            $table->string('scope', 16)->default('full');
            $table->timestamp('expires_at');
            $table->timestamp('used_at')->nullable();
            $table->unsignedSmallInteger('failed_attempts')->default(0);
            $table->string('created_ip', 45)->nullable();
            $table->unsignedBigInteger('event_id')->nullable();
            $table->timestamps();
        });
        foreach (['api_tokens', 'notification_subscriptions', 'saved_views'] as $table) {
            Schema::table($table, fn (Blueprint $t) => $t->dropForeign(['person_id']));
            Schema::table($table, fn (Blueprint $t) => $t->renameColumn('person_id', 'user_id'));
            Schema::table($table, fn (Blueprint $t) => $t->foreign('user_id')->references('id')->on('users')->cascadeOnDelete());
        }
        Schema::rename('system_notification_person', 'system_notification_user');
        Schema::table('system_notification_user', fn (Blueprint $t) => $t->dropForeign(['person_id']));
        Schema::table('system_notification_user', fn (Blueprint $t) => $t->renameColumn('person_id', 'user_id'));
        // … and columns that named the login who did something.
        foreach (['invoices' => 'created_by_id', 'periods' => 'closed_by_id'] as $table => $column) {
            Schema::table($table, fn (Blueprint $t) => $t->dropForeign([$column]));
            Schema::table($table, fn (Blueprint $t) => $t->foreign($column)->references('id')->on('users')->nullOnDelete());
        }
        // The person had no fields of the login.
        Schema::table('people', function (Blueprint $t) {
            $t->dropForeign(['login_locked_by_id']);
            $t->dropForeign(['early_login_allowed_by_id']);
        });
        Schema::table('people', fn (Blueprint $t) => $t->dropColumn(['remember_token', 'two_factor_secret', 'two_factor_confirmed_at', 'last_login_at', 'login_locked_at', 'login_locked_reason', 'login_locked_by_id', 'early_login_allowed_at', 'early_login_allowed_by_id']));

        // Data of the logins.
        foreach ([1 => 'by Gil', 2 => 'by Ada', 3 => 'by nobody'] as $login => $note) {
            DB::table('invoices')->insert(['type' => 'invoice', 'status' => 'draft', 'number' => null, 'payer_id' => $this->gil->id, 'payer_name' => $note, 'currency' => 'EUR', 'total_cents' => 100, 'created_by_id' => $login, 'created_at' => now(), 'updated_at' => now()]);
        }
        DB::table('api_tokens')->insert(['user_id' => 2, 'name' => 'sync', 'token_hash' => hash('sha256', 'kas_old'), 'prefix' => 'kas_old', 'scopes' => json_encode(['people:read']), 'mcp' => false, 'created_at' => now(), 'updated_at' => now()]);
        // Crossed numbers and a unique index: login 1 (→ person 2) and login 2 (→ person 1) have the same topic.
        foreach ([[1, 'registrations'], [2, 'registrations'], [3, 'payments']] as [$login, $topic]) {
            DB::table('notification_subscriptions')->insert(['user_id' => $login, 'topic' => $topic, 'frequency' => 'daily', 'created_at' => now(), 'updated_at' => now()]);
        }
        DB::table('audit_events')->insert([
            ['occurred_at' => now(), 'actor_type' => 'user', 'actor_id' => 1, 'action' => 'test.by_gil', 'subject_type' => null, 'subject_id' => null, 'meta' => null],
            ['occurred_at' => now(), 'actor_type' => 'user', 'actor_id' => 3, 'action' => 'test.by_nobody', 'subject_type' => null, 'subject_id' => null, 'meta' => null],
            ['occurred_at' => now(), 'actor_type' => 'system', 'actor_id' => null, 'action' => 'login.token_issued', 'subject_type' => 'App\\Models\\User', 'subject_id' => 2, 'meta' => null],
            ['occurred_at' => now(), 'actor_type' => 'api', 'actor_id' => 1, 'action' => 'test.api', 'subject_type' => null, 'subject_id' => null, 'meta' => json_encode(['on_behalf_of' => 2])],
        ]);
        DB::table('system_meta')->updateOrInsert(['key' => 'app_key_saved'], ['value' => json_encode(['at' => now()->toIso8601String(), 'user_id' => 2, 'name' => 'Ada', 'how' => 'file'])]);

        DB::table('migrations')->where('migration', self::MIGRATION)->delete();
        $this->assertSame(SchemaStatus::UpgradeRequired, app(SchemaGuard::class)->status(fresh: true));
        $this->assertTrue(LegacyLogins::active());
    }

    public function test_an_administrator_logs_in_with_the_old_tables_upgrades_and_stays_logged_in(): void
    {
        Mail::fake();
        $this->post('/login', ['email' => 'gil@example.org'])->assertRedirect('/login/code');
        $this->post('/login', ['email' => 'gil.login@example.org'])->assertRedirect('/login/code');
        Mail::assertNothingSent(); // only administrators while the upgrade is pending
        $this->post('/login', ['email' => 'admin@example.org'])->assertRedirect('/login/code');
        $code = null;
        Mail::assertSent(LoginLinkMail::class, function (LoginLinkMail $mail) use (&$code) {
            $code = $mail->code;

            return true;
        });
        $this->assertSame([2], DB::table('login_tokens')->pluck('user_id')->map(fn ($id) => (int) $id)->all(), 'stored for the old login of Ada');

        $this->post('/login/code', ['email' => 'admin@example.org', 'code' => $code])->assertRedirect('/system/upgrade');
        $this->assertAuthenticatedAs($this->ada->refresh());
        $this->get('/system/upgrade')->assertOk()->assertSee('Upgrade now');
        $this->post('/system/upgrade')->assertOk()->assertSee('Everybody can log in again');
        $this->assertSame(SchemaStatus::Ok, app(SchemaGuard::class)->status(fresh: true));
        $this->assertFalse(LegacyLogins::active());

        // The session of the administrator is still valid after the upgrade (CI: /admin answers 200).
        Auth::forgetGuards();
        $this->get('/admin')->assertOk();
        $this->assertAuthenticatedAs($this->ada->refresh());
    }

    public function test_an_address_that_is_already_the_confirmed_login_needs_no_change(): void
    {
        // Installations of 0.33 have "login" on the address of the administrator, often confirmed already: nothing to update.
        DB::table('contact_points')->where('person_id', $this->ada->id)->where('value', 'admin@example.org')->update(['verified_at' => now()->subMonth()]);
        $this->assertNotInstanceOf(SnapshotFreshCommand::class, app(FreshCommand::class), 'real migrations, no snapshot');

        $this->artisan('migrate', ['--force' => true])->assertExitCode(0); // @phpstan-ignore method.nonObject

        $this->assertFalse(Schema::hasTable('users'));
        $this->assertTrue($this->ada->fresh()?->mayLogIn());
        $this->assertSame($this->ada->id, Logins::find('admin@example.org')?->id);
    }

    public function test_every_reference_moves_to_the_person_of_the_login(): void
    {
        // A first try was cut off after the invoices were raised: the migration continues there.
        Schema::table('invoices', fn (Blueprint $t) => $t->dropForeign(['created_by_id']));
        DB::table('invoices')->whereNotNull('created_by_id')->increment('created_by_id', 1_000_000_000_000);
        DB::table('system_meta')->insert(['key' => 'merge_logins_progress', 'value' => json_encode(['invoices.created_by_id' => 'raised'])]);

        $this->artisan('migrate', ['--force' => true])->assertExitCode(0); // @phpstan-ignore method.nonObject

        $this->assertFalse(Schema::hasTable('users'));
        $this->assertFalse(Schema::hasTable('password_reset_tokens'));
        $this->assertTrue(Schema::hasTable('system_notification_person'));
        $ada = $this->ada->fresh();
        $gil = $this->gil->fresh();
        $this->assertNotNull($ada);
        $this->assertNotNull($gil);

        // The second factor and the last login moved to the person; the old address is a login address.
        $this->assertSame($this->secret, $ada->two_factor_secret);
        $this->assertNotNull($ada->two_factor_confirmed_at);
        $this->assertSame('2026-11-01 10:00:00', $ada->last_login_at?->format('Y-m-d H:i:s'));
        $this->assertTrue($ada->mayLogIn());
        $this->assertSame('gil.login@example.org', $gil->loginEmail(), 'the address of the old login became a login address of Gil');
        $this->assertNotNull($gil->contactPoints()->where('value', 'gil.login@example.org')->value('verified_at'), 'Gil logged in with it before');
        $this->assertTrue($gil->mayLogIn());
        $this->assertNotNull($ada->contactPoints()->where('value', 'admin@example.org')->value('verified_at'), 'Ada logged in with it too');

        // Crossed numbers: login 1 is Gil (person 2), login 2 is Ada (person 1), login 3 nobody.
        $this->assertSame([$gil->id, $ada->id, null], Invoice::query()->orderBy('id')->pluck('created_by_id')->map(fn ($id) => $id !== null ? (int) $id : null)->all());
        $this->assertSame([$ada->id], ApiToken::query()->pluck('person_id')->map(fn ($id) => (int) $id)->all());
        $this->assertEqualsCanonicalizing([[$gil->id, 'registrations'], [$ada->id, 'registrations']], DB::table('notification_subscriptions')->get()->map(fn ($r) => [(int) $r->person_id, $r->topic])->all(), 'the subscription of the login without person goes');
        // The address stays the login of the person of the old account; the second person had it without "login" after 0.34
        // and no longer has it since N3 (one person per address): it is in the notes of that person.
        $this->assertSame($ada->id, Logins::find('admin@example.org')?->id);
        $this->assertSame([$ada->id], DB::table('contact_points')->where('value', 'admin@example.org')->pluck('person_id')->map(fn ($id) => is_numeric($id) ? (int) $id : 0)->all());
        $this->assertStringContainsString('admin@example.org', (string) DB::table('people')->where('first_name', 'Hal')->value('notes'));
        $this->assertStringContainsString('gil@example.org', (string) $gil->notes, 'Gil keeps the address of the login, the other one is in the notes');
        $this->assertFalse(Schema::hasColumn('contact_points', 'purposes'));
        $this->assertNull(DB::table('system_meta')->where('key', 'merge_logins_progress')->value('value'), 'nothing left to continue');
        $audit = DB::table('audit_events')->whereIn('action', ['test.by_gil', 'test.by_nobody', 'login.token_issued', 'test.api'])->orderBy('id')->get()->all();
        $this->assertCount(4, $audit);
        $this->assertSame(['person', $gil->id], [$audit[0]->actor_type, (int) $audit[0]->actor_id]);
        $this->assertSame(['person', null], [$audit[1]->actor_type, $audit[1]->actor_id]);
        $this->assertSame([Person::class, $ada->id], [$audit[2]->subject_type, (int) $audit[2]->subject_id]);
        $this->assertSame($ada->id, json_decode((string) $audit[3]->meta, true)['on_behalf_of'] ?? null);
        $this->assertSame(0, DB::table('audit_events')->where('actor_type', 'user')->count());
        $marker = json_decode((string) DB::table('system_meta')->where('key', 'app_key_saved')->value('value'), true);
        $this->assertSame($ada->id, $marker['person_id'] ?? null);

        // References point to people now: deleting a person empties them (a login had them before).
        foreach (['invoices' => 'created_by_id', 'periods' => 'closed_by_id', 'api_tokens' => 'person_id', 'login_tokens' => 'person_id', 'notification_subscriptions' => 'person_id', 'saved_views' => 'person_id', 'system_notification_person' => 'person_id'] as $table => $column) {
            $keys = collect(Schema::getForeignKeys($table))->filter(fn (array $k) => $k['columns'] === [$column])->pluck('foreign_table')->all();
            $this->assertSame([DB::getTablePrefix().'people'], $keys, "{$table}.{$column}");
        }
        $this->assertTrue(Schema::hasColumn('login_tokens', 'sent_to'));

        // Running it again changes nothing.
        DB::table('migrations')->where('migration', self::MIGRATION)->delete();
        $this->artisan('migrate', ['--force' => true])->assertExitCode(0); // @phpstan-ignore method.nonObject
        $this->assertSame([$gil->id, $ada->id, null], Invoice::query()->orderBy('id')->pluck('created_by_id')->map(fn ($id) => $id !== null ? (int) $id : null)->all());
        $this->assertSame($ada->id, json_decode((string) DB::table('audit_events')->where('action', 'test.api')->value('meta'), true)['on_behalf_of'] ?? null);
        $this->assertSame(['person', $gil->id], [DB::table('audit_events')->where('action', 'test.by_gil')->value('actor_type'), (int) DB::table('audit_events')->where('action', 'test.by_gil')->value('actor_id')]);
    }
}
