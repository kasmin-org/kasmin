<?php

namespace App\Http\Controllers;

use App\Models\Person;
use App\Support\Auth\PortalPerson;
use App\Support\Mail\Notifier;
use App\Support\People\Guardians;
use App\Support\People\Guardianships;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use RuntimeException;

/**
 * Further legal guardians, the paying legal guardian (R2) and own logins of children (RG07, GP22).
 */
class GuardianController extends Controller
{
    public function __construct(private readonly Guardians $guardians) {}

    /** Invites a further legal guardian for some of the own children (RG07; at most max_guardians per child). */
    public function invite(Request $request): RedirectResponse
    {
        $person = $this->person($request);
        $data = $request->validate([
            'first_name' => ['required', 'string', 'max:120'], 'last_name' => ['required', 'string', 'max:120'], 'email' => ['required', 'email', 'max:254'],
            'children' => ['nullable', 'array', 'max:50'], 'children.*' => ['string', 'max:40'],
        ]);
        try {
            $this->guardians->invite($person, ['first_name' => (string) $data['first_name'], 'last_name' => (string) $data['last_name'], 'email' => (string) $data['email']],
                isset($data['children']) ? array_values(array_map('strval', (array) $data['children'])) : null);
        } catch (RuntimeException $e) {
            return back()->withErrors(['email' => $e->getMessage()]);
        }

        return back()->with('status', __('public.invited'));
    }

    /** A legal guardian chooses who of the legal guardians pays for the child (R2). */
    public function payer(Request $request, string $child): RedirectResponse
    {
        $person = $this->person($request);
        $model = $person->wards()->where('public_id', $child)->firstOrFail();
        $payer = $model->guardians()->where('people.public_id', (string) $request->validate(['payer' => ['required', 'string', 'max:40']])['payer'])->firstOrFail();
        try {
            app(Guardianships::class)->setPayer($model, $payer, 'portal');
        } catch (RuntimeException $e) {
            return back()->withErrors(['payer' => $e->getMessage()]);
        }
        app(Notifier::class)->event('profile_updates', __('portal.notify_profile', ['name' => $model->fullName()]), url('/admin/people/'.$model->id));

        return back()->with('status', __('portal.saved'));
    }

    public function show(string $token): View
    {
        $invitation = $this->guardians->find($token);

        if ($invitation === null) {
            return view('public.confirm', ['token' => $token, 'form' => null]);
        }
        // A minor named this legal guardian on a public form (V9): the page says whose and asks for the confirmation.
        $child = ($invitation->data['source'] ?? null) === 'public_form' ? Person::query()->find((int) (($invitation->data['child_ids'] ?? [])[0] ?? 0)) : null;

        return view('public.guardian', ['token' => $token, 'host' => $invitation->invitedBy?->fullName(), 'done' => false, 'child' => $child?->fullName()]);
    }

    public function accept(string $token): View
    {
        $invitation = $this->guardians->find($token);
        if ($invitation === null) {
            return view('public.confirm', ['token' => $token, 'form' => null]);
        }
        try {
            $this->guardians->accept($invitation);
        } catch (RuntimeException $e) {
            // A link of a public form (V9) that cannot be linked says why (e.g. the most legal guardians); others as before.
            return ($invitation->data['source'] ?? null) === 'public_form' && $e->getMessage() !== __('public.invalid')
                ? view('public.guardian', ['token' => $token, 'host' => null, 'done' => false, 'child' => null, 'error' => $e->getMessage()])
                : view('public.confirm', ['token' => $token, 'form' => null]);
        }

        return view('public.guardian', ['token' => $token, 'host' => null, 'done' => true, 'child' => null]);
    }

    public function childLogin(Request $request, string $child): RedirectResponse
    {
        $person = $this->person($request);
        $model = $person->wards()->where('public_id', $child)->firstOrFail();
        $email = (string) $request->validate(['email' => ['required', 'email', 'max:254']])['email'];
        try {
            $this->guardians->createLogin($model, $person, $email);
        } catch (RuntimeException $e) {
            return back()->withErrors(['email' => $e->getMessage()]);
        }

        return back()->with('status', __('portal.login_created'));
    }

    private function person(Request $request): Person
    {
        return PortalPerson::for($request) ?? abort(403);
    }
}
