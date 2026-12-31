<?php

namespace App\Http\Controllers;

use App\Models\Person;
use App\Support\Auth\PortalPerson;
use App\Support\Input\EmailWithDomain;
use App\Support\Mail\Direct\DirectDeliveryFailed;
use App\Support\People\Guardians;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use RuntimeException;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

/**
 * Own logins of children, given by their legal guardian in the portal. Since 0.44 a child has exactly one
 * legal guardian: there are no invitations of further legal guardians and no choice of who pays.
 */
class GuardianController extends Controller
{
    public function __construct(private readonly Guardians $guardians) {}

    public function childLogin(Request $request, string $child): RedirectResponse
    {
        $person = $this->person($request);
        $model = $person->wards()->where('public_id', $child)->firstOrFail();
        $email = (string) $request->validate(['email' => ['required', 'email', new EmailWithDomain, 'max:254']], ['email.email' => __('public.email_invalid')], ['email' => __('auth_link.email')])['email'];
        try {
            $this->guardians->createLogin($model, $person, $email);
        } catch (TransportExceptionInterface $e) {
            report($e);

            return back()->withInput()->withErrors(['email' => $e instanceof DirectDeliveryFailed ? $e->sentenceForVisitors() : __('auth_link.unconfirmed_failed', ['address' => $email])]);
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
