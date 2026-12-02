{{ $text }}

@if ($url){{ $url }}

@endif
@if (! empty($code))
{{ $codeLabel }}:

    {{ $code }}

{{ $codeWhere }}

@endif
{{ $note }}
