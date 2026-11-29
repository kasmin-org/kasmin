<?php

namespace App\Support\Auth;

use App\Models\Person;
use Illuminate\Http\Request;

/**
 * The person whose portal is shown: the logged-in person, or – for administrators in the read-only preview
 * "view as legal guardian" (AD25) – the chosen person.
 */
class PortalPerson
{
    public const SESSION_KEY = 'portal_view_as';

    public static function for(Request $request): ?Person
    {
        $person = $request->user();
        if (! $person instanceof Person) {
            return null;
        }
        $viewAs = $request->session()->get(self::SESSION_KEY);
        if ($viewAs !== null && self::mayPreview($person)) {
            return Person::query()->find((int) $viewAs);
        }

        return $person;
    }

    /** Only the administrator role: the preview shows everything the family sees, including safety sheets. */
    public static function mayPreview(Person $person): bool
    {
        return $person->isAdministrator();
    }

    public static function previewing(Request $request): bool
    {
        $person = $request->user();

        return $request->hasSession() && $request->session()->has(self::SESSION_KEY) && $person instanceof Person && self::mayPreview($person);
    }
}
