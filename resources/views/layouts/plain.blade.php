<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>@yield('title') – Kasmin</title>
    <link rel="icon" href="/favicon.ico" sizes="48x48">
    <link rel="icon" href="/favicon.svg" type="image/svg+xml">
    <link rel="apple-touch-icon" href="/apple-touch-icon.png">
    <link rel="manifest" href="/site.webmanifest">
    @vite(['resources/css/app.css'])
</head>
{{-- The installer sets a neutral background and frame (sections body_class, card); the other pages keep their colours. --}}
<body class="min-h-screen @yield('body_class', 'bg-kasmin-page text-kasmin-text') antialiased">
@if (\App\Support\Auth\PortalPerson::previewing(request()))
    <div class="bg-summer-500 px-4 py-2 text-center text-sm font-semibold text-kasmin-text" role="status">
        {{ __('portal.preview_banner', ['name' => \App\Support\Auth\PortalPerson::for(request())?->fullName()]) }}
        <form method="post" action="{{ route('portal.view-as.end') }}" class="inline">@csrf<button class="ml-2 underline">{{ __('portal.preview_end') }}</button></form>
    </div>
@endif
@if (($upgradePending ?? false) && ! request()->routeIs('system.upgrade*'))
    <div class="bg-summer-500 px-4 py-3 text-center text-sm font-semibold text-kasmin-text" role="status" data-upgrade-banner>{{ __('system.upgrade.banner') }}</div>
@endif
{{-- The installer is as wide as the set-up script kasmin-setup.php (section width: a card of 42rem). --}}
<main class="mx-auto w-full @yield('width', 'max-w-xl') px-4 py-8 sm:py-12">
    {{-- Help link of the portal pages (like the admin pages): the page of the portal handbook of the installed version. --}}
    @php($helpUrl = \App\Support\System\Docs::forPortalRoute(request()->route()?->getName()))
    @unless (request()->boolean('embed'))
        {{-- The name of the organisation in the head of the portal and the public forms, so it is clear whose page it is;
             not during the installation and the upgrade, where there may be no database yet. --}}
        @php($organisation = request()->routeIs('install*', 'system.*') ? '' : trim(\App\Support\Mail\Placeholders::organisationName()))
        {{-- The logo of the organisation next to its name (decorative beside the name; its alt text is the name
             when no name is shown). --}}
        @php($publicLogo = request()->routeIs('install*', 'system.*') ? null : \App\Support\Organisation\Logo::url())
        @php($named = $organisation !== '' && $organisation !== 'Kasmin')
        {{-- On a phone the help link moves below the name instead of overlapping it. --}}
        <div class="mb-6 flex flex-wrap items-center justify-between gap-x-4 gap-y-1 sm:flex-nowrap">
            <div class="flex min-w-0 items-center gap-3">
                <img src="/brand/kasmin-logo-horizontal.svg" alt="Kasmin" class="shrink-0 {{ $named || $publicLogo ? 'h-8' : 'h-10' }}">
                @if ($named || $publicLogo)
                    <div class="flex min-w-0 items-center gap-2 border-l border-kasmin-line pl-3">
                        @if ($publicLogo)<img src="{{ $publicLogo }}" alt="{{ $named ? '' : $organisation }}" class="h-10 w-auto max-w-32 shrink-0 object-contain" data-public-logo>@endif
                        @if ($named)<p class="min-w-0 break-words font-semibold leading-tight text-kasmin-text hyphens-auto" data-organisation-name>{{ $organisation }}</p>@endif
                    </div>
                @endif
            </div>
            @if ($helpUrl)
                <a href="{{ $helpUrl }}" target="_blank" rel="noopener" data-help-link title="{{ __('admin.help.title') }}" class="inline-flex min-h-11 shrink-0 items-center gap-1 text-sm text-kasmin-link underline">
                    <span aria-hidden="true" class="inline-flex h-5 w-5 items-center justify-center rounded-full border border-current text-xs font-bold no-underline">?</span>{{ __('admin.help.link') }}</a>
            @endif
        </div>
    @endunless
    <div class="rounded-2xl bg-white p-5 shadow-sm ring-1 @yield('card', 'ring-kasmin-line') sm:p-8">
        @error('preview')<div class="mb-4 rounded-lg bg-summer-500/20 p-3 text-sm" role="alert">{{ $message }}</div>@enderror
        @yield('content')
    </div>
</main>
{{-- Every field of these pages is checked when it is left. --}}
<x-field-texts :texts="\App\Support\Input\FieldTexts::forPages()" script="resources/js/field-check.js" />
</body>
</html>
