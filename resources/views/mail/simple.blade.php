<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<body style="font-family: system-ui, sans-serif; color: #14501C; background: #f3faf3; padding: 24px;">
<div style="max-width: 480px; margin: 0 auto; background: #fff; border-radius: 12px; padding: 24px;">
    <p>{{ $text }}</p>
    @if ($url)<p><a href="{{ $url }}" style="display: inline-block; background: #187f22; color: #fff; padding: 12px 20px; border-radius: 8px; text-decoration: none; font-weight: 600;">{{ $button }}</a></p>@endif
    @if (! empty($code))
        <div data-login-code style="margin: 20px 0; padding: 16px; background: #eef7ee; border: 1px solid #cfe8cf; border-radius: 10px; text-align: center;">
            <div style="font-size: 13px; color: #187f22; margin-bottom: 6px;">{{ $codeLabel }}</div>
            <div style="font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, 'Liberation Mono', monospace; font-size: 30px; font-weight: 700; letter-spacing: 6px; color: #14501C; user-select: all; -webkit-user-select: all;">{{ $code }}</div>
        </div>
        <p style="font-size: 14px;">{{ $codeWhere }}</p>
    @endif
    <p style="font-size: 13px; color: #187f22;">{{ $note }}</p>
</div>
</body>
</html>
