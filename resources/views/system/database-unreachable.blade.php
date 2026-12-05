<!DOCTYPE html>
{{-- 26B: the database does not answer. The language of the installation is stored in the database, so the page speaks both. --}}
@php($locales = app()->getLocale() === 'de' ? ['de', 'en'] : ['en', 'de'])
<html lang="{{ $locales[0] }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <meta http-equiv="refresh" content="60">
    <title>Kasmin – {{ __('system.schema.title.unreachable', [], $locales[0]) }}</title>
    <link rel="icon" href="/favicon.svg" type="image/svg+xml">
    <style>
        body { font-family: system-ui, sans-serif; margin: 0; padding: 2rem 1rem; color: #14501C; background: #f6faf6; }
        main { max-width: 36rem; margin: 0 auto; background: #fff; border-radius: 1rem; padding: 1.5rem; box-shadow: 0 1px 4px rgba(0,0,0,.08); }
        img { height: 2.5rem; }
        section + section { border-top: 1px solid #dcefdc; margin-top: 1.5rem; padding-top: .5rem; }
    </style>
</head>
<body>
<main>
    <img src="/brand/kasmin-logo-horizontal.svg" alt="Kasmin">
    @foreach ($locales as $locale)
        <section lang="{{ $locale }}" data-database-unreachable>
            <h1>{{ __('system.schema.title.unreachable', [], $locale) }}</h1>
            <p>{{ __('system.schema.text.unreachable', [], $locale) }}</p>
        </section>
    @endforeach
</main>
</body>
</html>
