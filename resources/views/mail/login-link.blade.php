<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<body style="font-family: system-ui, sans-serif; color: #14501C; background: #f3faf3; padding: 24px;">
<div style="max-width: 480px; margin: 0 auto; background: #fff; border-radius: 12px; padding: 24px;">
    <p>{{ __('auth_link.mail_greeting', ['name' => $name]) }}</p>
    <p>{{ __('auth_link.mail_intro') }}</p>
    <p><a href="{{ $url }}" style="display: inline-block; background: #1DA029; color: #fff; padding: 12px 20px; border-radius: 8px; text-decoration: none; font-weight: 600;">{{ __('auth_link.mail_button') }}</a></p>
    @if ($code !== null)
        <div data-login-code style="margin: 20px 0; padding: 16px; background: #eef7ee; border: 1px solid #cfe8cf; border-radius: 10px; text-align: center;">
            <div style="font-size: 13px; color: #187f22; margin-bottom: 6px;">{{ __('auth_link.mail_code_label') }}</div>
            <div style="font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, 'Liberation Mono', monospace; font-size: 30px; font-weight: 700; letter-spacing: 6px; color: #14501C; user-select: all; -webkit-user-select: all;">{{ $code }}</div>
        </div>
        <p style="font-size: 14px;">{{ __('auth_link.mail_code_where') }}</p>
    @endif
    <p style="font-size: 13px; color: #187f22;">{{ __('auth_link.mail_validity', ['minutes' => $minutes]) }}</p>
</div>
</body>
</html>
