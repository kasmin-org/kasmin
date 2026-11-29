<?php

namespace App\Support\Auth;

use App\Models\Person;
use App\Support\Schema\SchemaGuard;
use App\Support\Schema\SchemaStatus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The login while the upgrade to 0.34 is pending. The files of the new version are installed, but the database still has
 * the accounts of the versions before (table "users", login links with "user_id"). Administrators log in to press the
 * upgrade button (no command line needed), so the login has to work with the old tables until the upgrade has run:
 * links and codes are stored for the old account of the person, nothing is written to the new columns of the person,
 * and nobody is remembered. Everything else waits for the upgrade (EnsureSchemaIsCompatible).
 *
 * Can be removed once no installation older than 0.34 is upgraded any more.
 */
final class LegacyLogins
{
    public static function active(): bool
    {
        return app(SchemaGuard::class)->status() === SchemaStatus::UpgradeRequired
            && Schema::hasTable('login_tokens') && ! Schema::hasColumn('login_tokens', 'person_id') && Schema::hasTable('users');
    }

    /** The old account of a person (users.id), or null. */
    public static function accountOf(Person $person): ?int
    {
        $id = DB::table('users')->where('person_id', $person->id)->value('id');

        return is_numeric($id) ? (int) $id : null;
    }

    /** The person of an old account, or null. */
    public static function personOf(?int $accountId): ?Person
    {
        $id = $accountId !== null ? DB::table('users')->where('id', $accountId)->value('person_id') : null;

        return is_numeric($id) ? Person::query()->find((int) $id) : null;
    }

    /** The person whose old account has this address, or null. */
    public static function personWithAddress(string $email): ?int
    {
        $id = DB::table('users')->where('email', $email)->value('person_id');

        return is_numeric($id) ? (int) $id : null;
    }
}
