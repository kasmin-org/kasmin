<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 0.34 (R26 "Login and person merged", V17): the person is the login. The fields of the login move to "people", everything
 * that pointed to a login (users.id) points to the person, and the table "users" goes away – with the leftovers of
 * Laravel that Kasmin never used (passwords, password resets, verified at).
 *
 * Existing installations keep their history as far as possible: every reference is moved to the person of the login
 * (a login without a person had no rights and nothing of its own; its references become empty, its tokens and settings go).
 * The address of every login stays a login address of its person, so everybody – administrators first – logs in as before.
 * Sessions of the versions before are not valid any more (PersonGuard); the one of the administrator who runs the upgrade
 * in the browser stays.
 *
 * Every table and column is checked before it is changed (also references of later changes are found), so the migration
 * runs on every installation of the versions before and on a new one.
 */
return new class extends Migration
{
    /**
     * Not in one transaction: SQLite rebuilds a table to add a foreign key, and inside a transaction it cannot switch off
     * the checks of the foreign keys – rebuilding "people" would delete the contact data, roles … of everybody. MySQL and
     * MariaDB commit every change of the schema anyway.
     */
    public $withinTransaction = false;

    /** Tables whose rows belong to a login: their user_id becomes person_id, deleted with the person. */
    private const OWNED = [
        'api_tokens', 'automation_approval_tokens', 'automation_approvals', 'login_tokens', 'notification_subscriptions',
        'saved_views', 'system_notification_user',
    ];

    /** Columns that name the login who did something: they keep their name and point to the person (empty when it is deleted). */
    private const BY = [
        'advances' => ['created_by_id'], 'automation_runs' => ['decided_by_id'], 'bank_imports' => ['created_by_id'],
        'expense_claims' => ['submitted_by_id', 'decided_by_id'], 'fixed_assets' => ['created_by_id'], 'import_batches' => ['created_by_id'],
        'invoices' => ['created_by_id'], 'journal_entries' => ['created_by_id'], 'mail_template_versions' => ['changed_by_id'],
        'mailings' => ['created_by_id'], 'outgoing_mails' => ['created_by_id'], 'outgoing_payments' => ['matched_by_id'],
        'payments' => ['created_by_id'], 'periods' => ['closed_by_id'], 'public_submissions' => ['decided_by_id'],
        'refunds' => ['decided_by_id'], 'supplier_invoices' => ['created_by_id'], 'supplier_payments' => ['created_by_id'],
        'transfer_batches' => ['created_by_id'],
    ];

    public function up(): void
    {
        $this->addLoginFieldsToPeople();
        $logins = Schema::hasTable('users') ? DB::table('users')->orderBy('id')->get() : collect();
        /** @var array<int, int|null> $map login => person */
        $map = [];
        foreach ($logins as $login) {
            $map[(int) ($login->id ?? 0)] = is_numeric($login->person_id ?? null) ? (int) $login->person_id : null;
        }

        foreach ($logins as $login) {
            $this->keepLogin($login);
        }
        foreach (self::OWNED as $table) {
            $this->moveOwned($table, $map);
        }
        foreach (self::BY as $table => $columns) {
            foreach ($columns as $column) {
                $this->moveBy($table, $column, $map);
            }
        }
        $this->moveRemaining($map);
        $this->moveLoginTokenAddress();
        // Only while the logins are still there: once they are gone, numbers in the log are numbers of people already.
        if (Schema::hasTable('users')) {
            $this->moveAuditLog($map);
            $this->moveKeyBackupMarker($map);
            // Sessions keep Laravel's column "user_id", which now holds the person. Sessions of the versions before are no
            // longer logged in (PersonGuard); emptying the column keeps them out of the list of devices of a person.
            if (Schema::hasTable('sessions') && Schema::hasColumn('sessions', 'user_id')) {
                DB::table('sessions')->update(['user_id' => null]);
            }
        }

        // Who read or got a system notification: the person.
        if (Schema::hasTable('system_notification_user') && ! Schema::hasTable('system_notification_person')) {
            Schema::rename('system_notification_user', 'system_notification_person');
        }

        Schema::dropIfExists('password_reset_tokens');
        Schema::dropIfExists('users');
    }

    private function addLoginFieldsToPeople(): void
    {
        $columns = [
            'remember_token' => fn (Blueprint $t) => $t->rememberToken(),
            'two_factor_secret' => fn (Blueprint $t) => $t->text('two_factor_secret')->nullable(),
            'two_factor_confirmed_at' => fn (Blueprint $t) => $t->timestamp('two_factor_confirmed_at')->nullable(),
            'last_login_at' => fn (Blueprint $t) => $t->timestamp('last_login_at')->nullable(),
            'login_locked_at' => fn (Blueprint $t) => $t->timestamp('login_locked_at')->nullable(),
            'login_locked_reason' => fn (Blueprint $t) => $t->string('login_locked_reason', 500)->nullable(),
            'login_locked_by_id' => fn (Blueprint $t) => $t->foreignId('login_locked_by_id')->nullable()->constrained('people')->nullOnDelete(),
            'early_login_allowed_at' => fn (Blueprint $t) => $t->timestamp('early_login_allowed_at')->nullable(),
            'early_login_allowed_by_id' => fn (Blueprint $t) => $t->foreignId('early_login_allowed_by_id')->nullable()->constrained('people')->nullOnDelete(),
        ];
        foreach ($columns as $name => $add) {
            if (! Schema::hasColumn('people', $name)) {
                Schema::table('people', fn (Blueprint $table) => $add($table));
            }
        }
    }

    /** The second factor and the last login go to the person; the address stays its login address. */
    private function keepLogin(object $login): void
    {
        $personId = is_numeric($login->person_id ?? null) ? (int) $login->person_id : null;
        if ($personId === null || ! DB::table('people')->where('id', $personId)->exists()) {
            return;
        }
        $fields = array_filter([
            'two_factor_secret' => $login->two_factor_secret ?? null, // encrypted with the same key
            'two_factor_confirmed_at' => $login->two_factor_confirmed_at ?? null,
            'last_login_at' => $login->last_login_at ?? null,
        ], fn ($value) => $value !== null);
        if ($fields !== []) {
            DB::table('people')->where('id', $personId)->whereNull('two_factor_secret')->whereNull('last_login_at')->update($fields);
        }

        $email = mb_strtolower(trim((string) ($login->email ?? '')));
        if ($email === '' || ! str_contains($email, '@')) {
            return;
        }
        // Somebody who logged in with the address has proved it.
        $confirmed = $login->last_login_at ?? null;
        $point = DB::table('contact_points')->where('person_id', $personId)->where('type', 'email')->where('value', $email)->first();
        if ($point === null) {
            DB::table('contact_points')->insert([
                'person_id' => $personId, 'type' => 'email', 'value' => $email, 'purposes' => json_encode(['login']),
                'is_primary' => ! DB::table('contact_points')->where('person_id', $personId)->where('type', 'email')->exists(),
                'verified_at' => $confirmed, 'created_at' => now(), 'updated_at' => now(),
            ]);

            return;
        }
        $purposes = json_decode((string) ($point->purposes ?? '[]'), true);
        $purposes = is_array($purposes) ? array_values(array_filter($purposes, 'is_string')) : [];
        DB::table('contact_points')->where('id', $point->id)->update(array_filter([
            'purposes' => in_array('login', $purposes, true) ? null : json_encode([...$purposes, 'login']),
            'verified_at' => $point->verified_at === null ? $confirmed : null,
        ], fn ($value) => $value !== null));
    }

    /** @param  array<int, int|null>  $map */
    private function moveOwned(string $table, array $map): void
    {
        if (! Schema::hasTable($table) || ! Schema::hasColumn($table, 'user_id')) {
            return;
        }
        if ($this->hasForeignKey($table, 'user_id')) {
            Schema::table($table, fn (Blueprint $t) => $t->dropForeign(['user_id']));
        }
        $rows = $this->rowsPerLogin($table, 'user_id', array_keys($map));
        DB::table($table)->whereNotIn('user_id', array_keys(array_filter($map)))->delete();
        foreach ($rows as $loginId => $ids) {
            if (($map[$loginId] ?? null) !== null) {
                $this->update($table, $ids, ['user_id' => $map[$loginId]]);
            }
        }
        Schema::table($table, fn (Blueprint $t) => $t->renameColumn('user_id', 'person_id'));
        Schema::table($table, fn (Blueprint $t) => $t->foreign('person_id')->references('id')->on('people')->cascadeOnDelete());
    }

    /** @param  array<int, int|null>  $map */
    private function moveBy(string $table, string $column, array $map): void
    {
        if (! Schema::hasTable($table) || ! Schema::hasColumn($table, $column) || ! $this->hasForeignKey($table, $column, 'users')) {
            return;
        }
        Schema::table($table, fn (Blueprint $t) => $t->dropForeign([$column]));
        $rows = $this->rowsPerLogin($table, $column, array_keys($map));
        DB::table($table)->whereNotNull($column)->whereNotIn($column, array_keys(array_filter($map)))->update([$column => null]);
        foreach ($rows as $loginId => $ids) {
            $this->update($table, $ids, [$column => $map[$loginId] ?? null]);
        }
        Schema::table($table, fn (Blueprint $t) => $t->foreign($column)->references('id')->on('people')->nullOnDelete());
    }

    /** The address a login mail went to (Logins::confirmAddress). */
    private function moveLoginTokenAddress(): void
    {
        if (Schema::hasTable('login_tokens') && ! Schema::hasColumn('login_tokens', 'sent_to')) {
            Schema::table('login_tokens', fn (Blueprint $t) => $t->string('sent_to', 254)->nullable()->after('scope'));
        }
    }

    /**
     * Entries of a login become entries of its person: as actor ("user" → "person"), as subject and as the login an API
     * token acted for. The log is append-only for the application; this is the one-time move of its references.
     *
     * @param  array<int, int|null>  $map
     */
    private function moveAuditLog(array $map): void
    {
        if (! Schema::hasTable('audit_events')) {
            return;
        }
        foreach ($map as $loginId => $personId) {
            DB::table('audit_events')->where('actor_type', 'user')->where('actor_id', $loginId)->update(['actor_type' => 'person', 'actor_id' => $personId]);
            DB::table('audit_events')->where('subject_type', 'App\\Models\\User')->where('subject_id', $loginId)
                ->update($personId !== null ? ['subject_type' => 'App\\Models\\Person', 'subject_id' => $personId] : ['subject_type' => null, 'subject_id' => null]);
        }
        DB::table('audit_events')->where('actor_type', 'user')->update(['actor_type' => 'person', 'actor_id' => null]);
        DB::table('audit_events')->where('subject_type', 'App\\Models\\User')->update(['subject_type' => null, 'subject_id' => null]);
        // Read in PHP: comparing JSON columns with LIKE differs between the databases.
        DB::table('audit_events')->whereIn('actor_type', ['api', 'mcp'])->whereNotNull('meta')->orderBy('id')
            ->chunkById(500, function ($rows) use ($map): void {
                foreach ($rows as $row) {
                    $meta = json_decode((string) $row->meta, true);
                    if (is_array($meta) && array_key_exists('on_behalf_of', $meta)) {
                        $meta['on_behalf_of'] = is_numeric($meta['on_behalf_of']) ? ($map[(int) $meta['on_behalf_of']] ?? null) : null;
                        DB::table('audit_events')->where('id', $row->id)->update(['meta' => json_encode($meta)]);
                    }
                }
            });
    }

    /**
     * The note "key saved by …" (S1) names the person now.
     *
     * @param  array<int, int|null>  $map
     */
    private function moveKeyBackupMarker(array $map): void
    {
        $row = Schema::hasTable('system_meta') ? DB::table('system_meta')->where('key', 'app_key_saved')->first() : null;
        $value = $row !== null ? json_decode((string) $row->value, true) : null;
        if (is_array($value) && array_key_exists('user_id', $value)) {
            $value['person_id'] = is_numeric($value['user_id']) ? ($map[(int) $value['user_id']] ?? null) : null;
            unset($value['user_id']);
            DB::table('system_meta')->where('key', 'app_key_saved')->update(['value' => json_encode($value)]);
        }
    }

    /**
     * References to logins in tables this migration does not know (e.g. of a later change): moved like the others, so
     * that the table of the logins can go.
     *
     * @param  array<int, int|null>  $map
     */
    private function moveRemaining(array $map): void
    {
        foreach (Schema::getTableListing(Schema::getCurrentSchemaListing(), schemaQualified: false) as $table) {
            foreach (Schema::getForeignKeys($table) as $key) {
                if ($key['foreign_table'] !== 'users' || count($key['columns']) !== 1) {
                    continue;
                }
                $column = $key['columns'][0];
                $nullable = collect(Schema::getColumns($table))->firstWhere('name', $column)['nullable'] ?? false;
                if ($column === 'user_id' && ! $nullable) {
                    $this->moveOwned($table, $map);
                } elseif ($nullable) {
                    $this->moveBy($table, $column, $map);
                }
            }
        }
    }

    /**
     * Ids of the rows of every login, read before anything is changed: a person can have the number of another login.
     *
     * @param  list<int>  $logins
     * @return array<int, list<int>>
     */
    private function rowsPerLogin(string $table, string $column, array $logins): array
    {
        $rows = [];
        foreach ($logins as $loginId) {
            $rows[$loginId] = array_values(DB::table($table)->where($column, $loginId)->pluck('id')->map(fn ($id) => (int) $id)->all());
        }

        return $rows;
    }

    /**
     * @param  list<int>  $ids
     * @param  array<string, int|null>  $values
     */
    private function update(string $table, array $ids, array $values): void
    {
        foreach (array_chunk($ids, 500) as $chunk) {
            DB::table($table)->whereIn('id', $chunk)->update($values);
        }
    }

    private function hasForeignKey(string $table, string $column, ?string $to = null): bool
    {
        foreach (Schema::getForeignKeys($table) as $key) {
            if ($key['columns'] === [$column] && ($to === null || $key['foreign_table'] === $to || str_ends_with((string) $key['foreign_table'], '.'.$to))) {
                return true;
            }
        }

        return false;
    }
};
