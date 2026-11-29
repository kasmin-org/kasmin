<?php

namespace App\Http\Controllers;

use App\Models\Person;
use App\Support\Auth\PortalPerson;
use App\Support\Calendar\CalendarLinks;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * The personal calendar feed in the portal (V14): make the secret link (shown once; a new one ends the old one) or revoke it.
 * Only the person itself, never in the preview of the administration.
 */
class PortalCalendarController extends Controller
{
    public function __construct(private readonly CalendarLinks $links) {}

    public function store(Request $request): RedirectResponse
    {
        $person = $this->person($request);

        return back()->with('calendar_link', $this->links->create($person))->with('status', __('calendar.portal.created'));
    }

    public function revoke(Request $request): RedirectResponse
    {
        $this->links->revoke($this->person($request));

        return back()->with('status', __('calendar.portal.revoked'));
    }

    private function person(Request $request): Person
    {
        $person = $request->user();
        abort_unless($person instanceof Person && ! PortalPerson::previewing($request), 403);

        return $person;
    }
}
