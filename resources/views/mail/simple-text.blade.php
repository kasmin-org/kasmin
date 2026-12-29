@foreach ((array) $text as $line){{ $line }}

@endforeach
@if ($url){{ $url }}

@endif
@if (! empty($code)){{ $codeLabel }}:

    {{ $code }}

{{ $codeWhere }}

@endif
{{ $note }}
