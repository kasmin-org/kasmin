<?php

namespace App\Http\Controllers;

use App\Models\Person;
use App\Support\Mail\Newsletter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

/**
 * The link to unsubscribe in every newsletter (R26): signed, no login. Opening it changes nothing (mail scanners open links);
 * the button does, and the page then confirms it. The one-click unsubscribe of mail programs (RFC 8058) posts to the same
 * address. Every change is a consent with the source mail_link or one_click and is in the audit log.
 */
class NewsletterUnsubscribeController extends Controller
{
    public function show(string $person): View
    {
        $model = $this->person($person);

        return view('newsletter.unsubscribe', ['person' => $model, 'subscribed' => Newsletter::subscribed($model), 'enabled' => Newsletter::enabled(), 'action' => request()->fullUrl()]);
    }

    public function update(Request $request, string $person): RedirectResponse|Response
    {
        $model = $this->person($person);
        if ($request->input('List-Unsubscribe') === 'One-Click') {
            Newsletter::set($model, false, 'one_click');

            return response()->noContent();
        }
        $choice = (string) $request->validate(['choice' => ['required', 'in:off,on']])['choice'];
        // Subscribing again only while there is a newsletter; unsubscribing always.
        if ($choice === 'off' || Newsletter::enabled()) {
            Newsletter::set($model, $choice === 'on', 'mail_link');
        }

        return back()->with('status', __($choice === 'off' ? 'newsletter.unsubscribed' : 'newsletter.subscribed'));
    }

    private function person(string $publicId): Person
    {
        return Person::query()->where('public_id', $publicId)->whereNull('anonymised_at')->firstOrFail();
    }
}
