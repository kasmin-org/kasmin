{{-- 02g: a warning of the proxy setting (ProxyMonitor), on every page of the admin interface for administrators until it is fixed. --}}
@foreach ($warnings as $warning)
    <div role="status" style="margin:1rem;padding:.75rem 1rem;border-radius:.5rem;background:#fff2b3;color:#222">
        <strong>{{ $warning->text('title') }}</strong> – {{ $warning->text('message') }}
        <a href="{{ $url }}" style="text-decoration:underline;font-weight:600">{{ __('proxy.warning_link') }}</a>
    </div>
@endforeach
