<?php

namespace App\Http\Controllers;

use App\Models\ContactPoint;
use App\Models\Person;
use App\Support\Audit\Audit;
use App\Support\Auth\LoginLinks;
use App\Support\Auth\PortalPerson;
use App\Support\Auth\Sessions;
use App\Support\Countries;
use App\Support\Input\EmailWithDomain;
use App\Support\Mail\Notifier;
use App\Support\People\Addresses;
use App\Support\People\ContactDetails;
use App\Support\People\CoreFields;
use App\Support\Privacy\DataExport;
use App\Support\Privacy\Privacy;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Own contact data and address, and the copy of one's own data.
 */
class PortalProfileController extends Controller
{
    public function __construct(private readonly Addresses $addresses) {}

    public function edit(Request $request): View
    {
        $person = $this->person($request);

        return view('portal.profile.edit', [
            'person' => $person, 'email' => $person->contactPoints()->where('type', 'email')->first(),
            'sessions' => PortalPerson::previewing($request) || ! $request->user() instanceof Person ? [] : Sessions::of($request->user(), $request),
            'deletionRequested' => $this->privacy()->requestedOn($person),
        ]);
    }

    public function logoutOthers(Request $request): RedirectResponse
    {
        abort_unless($request->user() instanceof Person && ! PortalPerson::previewing($request), 403);
        $ended = Sessions::logoutOthers($request->user(), $request);

        return back()->with('status', trans_choice('portal.sessions_ended', $ended, ['count' => $ended]));
    }

    /** Ends the links in all older mails of the person. */
    public function revokeLinks(Request $request): RedirectResponse
    {
        abort_unless($request->user() instanceof Person && ! PortalPerson::previewing($request), 403);
        $count = app(LoginLinks::class)->revokeMailLinks($request->user());

        return back()->with('status', trans_choice('portal.mail_links_ended', $count, ['count' => $count]));
    }

    /** The one mobile number; empty removes it. */
    public function saveMobile(Request $request): RedirectResponse
    {
        $person = $this->person($request);
        abort_unless(CoreFields::shownInPortal('mobile'), 404); // Hidden in the portal, it is not changed there
        $request->validate(['mobile' => [...(CoreFields::required('mobile') ? ['required'] : []), ...ContactDetails::mobileRules($person->mobile)]], attributes: ['mobile' => CoreFields::label('mobile')]);
        $person->fill(['mobile' => $request->string('mobile')->toString()])->save();
        app(Notifier::class)->event('profile_updates', __('portal.notify_profile', ['name' => $person->fullName()]), url('/admin/people/'.$person->id));

        return back()->with('status', __('portal.saved'));
    }

    public function changeEmail(Request $request): RedirectResponse
    {
        $person = $this->person($request);
        $data = $request->validate(['email' => ['required', 'email', new EmailWithDomain, 'max:254']], ['email.email' => __('public.email_invalid')], ['email' => CoreFields::label('email')]);
        $this->addresses->request($person, (string) $data['email']);

        return back()->with('status', __('portal.email_sent'));
    }

    /** The own address: it goes on the invoices the person pays. */
    public function saveAddress(Request $request): RedirectResponse
    {
        $person = $this->person($request);
        $person->forceFill(self::address($request))->save();
        app(Notifier::class)->event('profile_updates', __('portal.notify_profile', ['name' => $person->fullName()]), url('/admin/people/'.$person->id));

        return back()->with('status', __('portal.saved'));
    }

    /**
     * The fields of an address as entered in the portal. Only when the portal shows the address (else 404), required
     * as set on the page of the fields; the country only when the portal shows it (else it stays as it is).
     *
     * @return array{street: string|null, postal_code: string|null, city: string|null, country?: string|null}
     */
    public static function address(Request $request): array
    {
        abort_unless(CoreFields::shownInPortal('address'), 404);
        $need = CoreFields::required('address') ? 'required' : 'nullable';
        $country = CoreFields::shownInPortal('country');
        $data = $request->validate([
            'street' => [$need, 'string', 'max:200'], 'postal_code' => [$need, 'string', 'max:16', 'regex:/^[A-Za-z0-9 -]+$/'],
            'city' => [$need, 'string', 'max:120'],
        ] + ($country ? ['country' => [CoreFields::required('country') ? 'required' : 'nullable', 'string', Countries::rule()]] : []), ['postal_code.regex' => __('check.postal_code')],
            ['street' => __('admin.person.street'), 'postal_code' => __('admin.person.postal_code'), 'city' => __('admin.person.city'), 'country' => CoreFields::label('country')]);
        $value = fn (string $key): ?string => isset($data[$key]) && trim((string) $data[$key]) !== '' ? trim((string) $data[$key]) : null;

        return ['street' => $value('street'), 'postal_code' => $value('postal_code'), 'city' => $value('city')] + ($country ? ['country' => Countries::normalise($value('country'))] : []);
    }

    public function export(Request $request): Response
    {
        $person = $this->person($request);
        Audit::record('privacy.data_exported', $person, null, ['source' => 'portal']);

        return response()->json(app(DataExport::class)->for($person), 200, [
            'Content-Disposition' => 'attachment; filename="kasmin-data.json"', 'Cache-Control' => 'private, no-store',
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /**
     * Asks for the deletion of the own data (also in the portal, not only by the link in a mail). A task for the
     * administrators, as by mail; asked once until it is done.
     */
    public function requestDeletion(Request $request): RedirectResponse
    {
        abort_unless($request->user() instanceof Person && ! PortalPerson::previewing($request), 403);
        $person = $this->person($request);
        $request->validate(['confirm' => ['accepted']]);
        if ($this->privacy()->requestedOn($person) === null) {
            $this->privacy()->requestDeletion($person, 'portal');
        }

        return back()->with('status', __('portal.deletion_requested'));
    }

    private function privacy(): Privacy
    {
        return app(Privacy::class);
    }

    public function confirmation(string $token): View
    {
        $change = $this->addresses->find($token);
        if ($change === null) {
            return view('public.confirm-simple', ['title' => __('public.invalid_title'), 'action' => null, 'text' => __('public.invalid')]);
        }
        // What exactly is confirmed: which address goes, which one comes.
        $old = $change->contact_point_id !== null ? ContactPoint::query()->whereKey($change->contact_point_id)->value('value') : null;

        return view('public.confirm-simple', ['title' => __('portal.confirm_address'), 'action' => route('address.confirm.store', $token), 'text' => null,
            'intro' => __($old !== null ? 'portal.address_replace' : 'portal.address_add', ['old' => (string) $old, 'new' => $change->email])]);
    }

    public function confirm(string $token): View
    {
        $change = $this->addresses->find($token);
        if ($change === null) {
            return view('public.confirm-simple', ['title' => __('public.invalid_title'), 'action' => null, 'text' => __('public.invalid')]);
        }
        $this->addresses->confirm($change);

        return view('public.confirm-simple', ['title' => __('portal.confirm_address'), 'action' => null, 'text' => __('portal.address_confirmed')]);
    }

    private function person(Request $request): Person
    {
        return PortalPerson::for($request) ?? abort(403);
    }
}
