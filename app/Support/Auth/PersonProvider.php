<?php

namespace App\Support\Auth;

use App\Models\Person;
use Illuminate\Auth\EloquentUserProvider;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * Finds the logged-in person for every request (session or remembered device). Only people who may log in now are
 * found (Logins): a person who is locked, anonymised, has no login address any more or is too young is no longer
 * logged in at the next request, whatever the session driver (database, files, Redis). Kasmin has no passwords:
 * logins only come from its one-time links and codes, never from credentials. And there is no remember token of a person:
 * every remembered device has a secret of its own (RememberedDevices, PersonGuard).
 */
class PersonProvider extends EloquentUserProvider
{
    public function retrieveById($identifier): ?Person
    {
        if (! is_numeric($identifier)) {
            return null;
        }

        return Logins::scope(Person::query())->whereKey((int) $identifier)->first();
    }

    public function retrieveByToken($identifier, #[\SensitiveParameter] $token): ?Person
    {
        return null;
    }

    public function updateRememberToken(Authenticatable $user, #[\SensitiveParameter] $token): void {}

    /** @param  array<string, mixed>  $credentials */
    public function retrieveByCredentials(#[\SensitiveParameter] array $credentials): null
    {
        return null;
    }

    /** @param  array<string, mixed>  $credentials */
    public function validateCredentials(Authenticatable $user, #[\SensitiveParameter] array $credentials): bool
    {
        return false;
    }

    /** @param  array<string, mixed>  $credentials */
    public function rehashPasswordIfRequired(Authenticatable $user, #[\SensitiveParameter] array $credentials, bool $force = false): void {}
}
