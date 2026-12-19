{{-- N11 (29): the own login address is not confirmed yet – on every page of the administration until a login mail was opened there. --}}
<div role="status" data-unconfirmed-address style="margin:1rem;padding:.75rem 1rem;border-radius:.5rem;background:#fff2b3;color:#222">
    <form method="post" action="{{ route('login.confirm_address') }}">
        @csrf
        <strong>{{ __('auth_link.unconfirmed_title') }}</strong> – {{ __('auth_link.unconfirmed_text', ['address' => $address]) }}
        <button type="submit" style="text-decoration:underline;font-weight:600">{{ __('auth_link.unconfirmed_send') }}</button>
        @if ($mailAccounts !== null)
            · <a href="{{ $mailAccounts }}" style="text-decoration:underline;font-weight:600">{{ __('auth_link.unconfirmed_mail_accounts') }}</a>
        @endif
    </form>
</div>
