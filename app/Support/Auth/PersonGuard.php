<?php

namespace App\Support\Auth;

use Illuminate\Auth\SessionGuard;

/**
 * The session guard of Kasmin. Since 0.34 the person is the login (there is no table of accounts any more), so the
 * session and the cookie of remembered devices have names of their own: sessions and cookies of the versions before,
 * which held the number of an account, are never read as the number of a person – they are simply not logged in.
 */
class PersonGuard extends SessionGuard
{
    public function getName(): string
    {
        return 'login_person_'.$this->name.'_'.sha1(static::class);
    }

    public function getRecallerName(): string
    {
        return 'remember_person_'.$this->name.'_'.sha1(static::class);
    }
}
