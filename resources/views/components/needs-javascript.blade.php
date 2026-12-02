@props(['blocking' => false])
{{--
    0.45: the admin interface needs JavaScript (Filament, Livewire). Without it, a blocking notice covers the page instead of
    buttons that do nothing; the portal and the public forms work without JavaScript and only get a hint on the shared login
    page. Inline styles: the notice must look the same in the admin interface and on the plain pages, without their CSS.
--}}
@if ($blocking)
<noscript>
    {{-- visibility, not display: the notice may sit deep inside the page (login) and still be the only thing shown. --}}
    <style>body { overflow: hidden; } body * { visibility: hidden !important; } .kasmin-needs-js, .kasmin-needs-js * { visibility: visible !important; }</style>
    <div class="kasmin-needs-js" role="alert" data-needs-javascript style="position:fixed;inset:0;z-index:2147483647;display:flex;align-items:center;justify-content:center;padding:1.5rem;background:#f6f8f6;color:#14301a;font-family:system-ui,-apple-system,'Segoe UI',sans-serif;">
        <div style="max-width:34rem;background:#fff;border-radius:1rem;padding:2rem;box-shadow:0 1px 3px rgba(0,0,0,.12);border-top:6px solid #b42318;">
            <h1 style="margin:0 0 .75rem;font-size:1.4rem;line-height:1.3;">{{ __('system.javascript.title') }}</h1>
            <p style="margin:0 0 .75rem;line-height:1.5;">{{ __('system.javascript.admin') }}</p>
            <p style="margin:0;line-height:1.5;color:#3d5a43;">{{ __('system.javascript_48.portal') }}</p>
        </div>
    </div>
</noscript>
@else
<noscript><p class="mb-4 rounded-lg bg-summer-500/20 p-3 text-sm" role="note" data-needs-javascript-hint>{{ __('system.javascript.hint') }}</p></noscript>
@endif
