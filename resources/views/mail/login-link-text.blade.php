{{ __('auth_link.mail_greeting', ['name' => $name]) }}

{{ __('auth_link.mail_intro') }}

{{ $url }}
@if ($code !== null)

{{ __('auth_link.mail_code_label') }}:

    {{ $code }}

{{ __('auth_link.mail_code_where') }}
@endif

{{ __('auth_link.mail_validity', ['minutes' => $minutes]) }}
