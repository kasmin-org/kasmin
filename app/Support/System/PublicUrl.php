<?php

namespace App\Support\System;

use App\Filament\Pages\GlobalSettingsPage;
use App\Filament\Support\SettingsSearch;
use App\Support\Settings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;

/**
 * The public address of the installation (setting public_url, feedback round 02e, item 5): the address in every link of a
 * mail (login, portal, approvals, unsubscribing) and of the cron job. It is required – the installation stores the address
 * it was opened with, confirmed by the person who installs – and it wins over APP_URL (DK02: the database wins over the
 * environment). An installation from before without it gets a proposal (the address an administrator used last, else
 * APP_URL), a red line in the system status and one notification until an administrator confirms it in the global settings.
 */
final class PublicUrl
{
    public const string SETTING = 'public_url';

    /** The address of the last request of an administrator, remembered only while no public address is set. */
    public const string SEEN = 'public_url_seen';

    /** Host names that may use http:// (a computer of its own, development); every other address needs https://. */
    private const string LOCAL = '/^(localhost|127\.\d+\.\d+\.\d+|\[::1\]|[a-z0-9.-]+\.localhost)$/i';

    /** Paths that are never the root of an installation (a copied address of a page, the folder public/). */
    private const string NOT_ROOT = '#/(public|index\.php|install|admin|login|portal|kasmin-setup\.php|system|api)(/.*)?$#i';

    /**
     * The stored public address, or null while none is set. An address stored before 02e that the rules of today refuse (e.g.
     * http://) is still used – the system status shows it red until it is corrected.
     */
    public static function get(): ?string
    {
        $url = self::normalize((string) Settings::get(self::SETTING));

        return $url !== '' ? $url : null;
    }

    public static function missing(): bool
    {
        return self::get() === null;
    }

    /** Without spaces and the slash at the end: https://camp.example.org/ → https://camp.example.org. */
    public static function normalize(string $url): string
    {
        return rtrim(trim($url), '/');
    }

    /**
     * Why an address cannot be the public address, or null. https:// with a host name (http:// only for localhost,
     * 127.x.x.x, [::1] and *.localhost), an optional port and an optional folder; no user, query or fragment, and no path of a
     * page (/admin, /install …) or of the folder public/.
     */
    public static function problem(string $url, ?string $locale = null): ?string
    {
        $url = self::normalize($url);
        $parts = parse_url($url);
        if ($url === '' || $parts === false || ! isset($parts['scheme'], $parts['host']) || ! preg_match('#^https?://#i', $url)
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment']) || str_contains($url, '#')
            || preg_match('/^(\[[0-9a-f:]+\]|[a-z0-9.-]+)$/i', $parts['host']) !== 1 || preg_match('#^[A-Za-z0-9._~/-]*$#', $parts['path'] ?? '') !== 1) {
            return (string) __('system.public_url.invalid', [], $locale);
        }
        if (strtolower($parts['scheme']) !== 'https' && preg_match(self::LOCAL, $parts['host']) !== 1) {
            return (string) __('system.public_url.https', [], $locale);
        }
        if (preg_match(self::NOT_ROOT, $parts['path'] ?? '') === 1) {
            return (string) __('system.public_url.path', [], $locale);
        }

        return null;
    }

    /** The address a request was made with: scheme, host, port (if not the usual one) and the folder of Kasmin. */
    public static function fromRequest(Request $request): string
    {
        return self::normalize($request->getSchemeAndHttpHost().$request->getBaseUrl());
    }

    /**
     * What an installation without a public address is offered: the address an administrator used last, else APP_URL –
     * each only if it would be valid.
     */
    public static function proposal(): ?string
    {
        foreach ([(string) Settings::get(self::SEEN), self::appUrl()] as $candidate) {
            if (trim($candidate) !== '' && self::problem($candidate) === null) {
                return self::normalize($candidate);
            }
        }

        return null;
    }

    /** Where links of mails and the cron job lead: the public address, else (until it is confirmed) the proposal. */
    public static function forLinks(): ?string
    {
        return self::get() ?? self::proposal();
    }

    /**
     * Makes the links of this request lead to the public address – for the web cron job, whose mails would otherwise get the
     * address the cron service called (e.g. an internal one). Pages keep the address they were opened with.
     */
    public static function useForLinks(): void
    {
        $url = self::forLinks();
        if ($url !== null) {
            URL::useOrigin($url);
            URL::forceScheme((string) parse_url($url, PHP_URL_SCHEME)); // the root alone keeps the scheme of the request
        }
    }

    /** APP_URL of the environment (.env), also after the public address replaced it in the configuration (RuntimeSettings). */
    public static function appUrl(): string
    {
        return (string) (config('kasmin.app_url', config('app.url')));
    }

    /** Remembers the address of a request of an administrator for the proposal – only while no public address is set. */
    public static function remember(Request $request): void
    {
        if (! self::missing() || ! $request->isMethod('GET')) {
            return;
        }
        $seen = self::fromRequest($request);
        if (self::problem($seen) === null && Settings::get(self::SEEN) !== $seen) {
            Settings::set(self::SEEN, $seen);
        }
    }

    /** Stores a confirmed public address and forgets the remembered one. */
    public static function confirm(string $url): void
    {
        Settings::set(self::SETTING, self::normalize($url));
        Settings::set(self::SEEN, null);
    }

    /** The field in the global settings (section System), as the search of the settings opens it. */
    public static function settingsUrl(): string
    {
        return GlobalSettingsPage::getUrl().SettingsSearch::fragment((string) __('admin.settings.system'), (string) __('admin.settings.public_url'));
    }

    /**
     * The line of the system status: red while no public address is set (with the proposal), else the address – and APP_URL
     * when it differs (it is then not used).
     *
     * @return array{key: string, label: string, status: string, detail: string, url: string}
     */
    public static function check(): array
    {
        $url = self::get();
        if ($url === null) {
            $proposal = self::proposal();

            return ['key' => 'public_url', 'label' => __('system.public_url.label'), 'status' => 'error', 'url' => self::settingsUrl(),
                'detail' => __('system.public_url.missing').' '.($proposal !== null ? __('system.public_url.proposal', ['url' => $proposal]) : __('system.public_url.no_proposal'))];
        }
        $env = self::normalize(self::appUrl());
        if (($problem = self::problem($url)) !== null) {
            return ['key' => 'public_url', 'label' => __('system.public_url.label'), 'status' => 'error', 'url' => self::settingsUrl(), 'detail' => $url.': '.$problem];
        }

        return ['key' => 'public_url', 'label' => __('system.public_url.label'), 'status' => 'ok', 'url' => self::settingsUrl(),
            'detail' => $env !== '' && $env !== $url ? __('system.public_url.ok_differs', ['url' => $url, 'app_url' => $env]) : __('system.public_url.ok', ['url' => $url])];
    }
}
