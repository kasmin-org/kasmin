<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Auth\LoginController;
use App\Support\People\SignUps;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The link of the mail that confirms a sign-up (RG01–RG03). Signing up itself is a public form of the kind "signup" (B16):
 * name and e-mail, then this link; the answer is the same whether or not the address already exists, people who are known
 * simply receive a login link.
 */
class PublicRegistrationController extends Controller
{
    public function __construct(private readonly SignUps $signUps) {}

    public function confirmation(string $token): View
    {
        $signUp = $this->signUps->find($token);
        if ($signUp !== null && ! $this->signUps->stillOpen($signUp)) {
            return view('public.no-sign-up');
        }

        return $signUp === null
            ? view('public.confirm-simple', ['title' => __('public.invalid_title'), 'action' => null, 'text' => __('public.invalid')])
            : view('public.confirm-simple', ['title' => __('portal.register_title'), 'action' => route('register.confirm.store', $token), 'text' => null]);
    }

    /**
     * Confirms the address and logs the new person in (02b): the button on the page of the link is the click a login link
     * needs too. Somebody else logged in in this browser: confirmed anyway, then the choice of a link elsewhere.
     */
    public function confirm(Request $request, string $token, LoginController $login): View|RedirectResponse
    {
        $signUp = $this->signUps->find($token);
        if ($signUp === null || ! $this->signUps->stillOpen($signUp)) {
            return $this->confirmation($token);
        }

        $issued = $this->signUps->confirm($signUp);
        $request->session()->forget(SignUps::SESSION_KEY);

        return $issued !== null ? $login->confirmed($request, $issued, 'sign_up_link') : to_route('login');
    }
}
