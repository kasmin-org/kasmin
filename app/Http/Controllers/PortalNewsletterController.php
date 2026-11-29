<?php

namespace App\Http\Controllers;

use App\Support\Auth\PortalPerson;
use App\Support\Mail\Newsletter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * The newsletter switch in the portal profile (R26): every person with a login subscribes and unsubscribes itself. The address
 * of the login is confirmed, so no further confirmation mail is needed. Saved as consent with the source portal.
 */
class PortalNewsletterController extends Controller
{
    public function update(Request $request): RedirectResponse
    {
        $person = PortalPerson::for($request) ?? abort(403);
        $on = $request->boolean('subscribed');
        abort_if($on && ! Newsletter::enabled(), 403);
        Newsletter::set($person, $on, 'portal');

        return back()->with('status', __($on ? 'newsletter.subscribed' : 'newsletter.unsubscribed'));
    }
}
