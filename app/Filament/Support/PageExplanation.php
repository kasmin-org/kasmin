<?php

namespace App\Filament\Support;

use App\Filament\Pages\Dashboard;
use App\Filament\Resources\Events\Pages\EventListsPage;
use App\Support\Mail\Letters;
use App\Support\People\Children;
use Filament\Resources\Pages\Page as ResourcePage;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Str;

/**
 * 02h: every page of the navigation explains itself. Under the heading of its list page (a resource) or of the page
 * itself (a page of its own) stands what it is for, in one to three sentences with two examples from different areas,
 * next to the link "Help for this page". The texts are in lang/<locale>/admin.php under "explanations", by the name of
 * the class without "Resource" or "Page" in snake case (EventSeriesResource → event_series, StatisticsPage →
 * statistics). Pages to create, edit or view a record show none: their heading says what they are.
 */
final class PageExplanation
{
    /** Pages outside the navigation that explain themselves too, also the lists as a tab of an event. */
    public const array EXTRA = [Dashboard::class, EventListsPage::class];

    /** The key of a page or resource in admin.explanations. */
    public static function key(string $class): string
    {
        return Str::snake((string) preg_replace('/(Resource|Page)$/', '', class_basename($class)));
    }

    /**
     * Every page and resource that has to explain itself: the navigation (Areas) and the dashboard.
     *
     * @return list<class-string>
     */
    public static function classes(): array
    {
        return [...array_keys(Areas::ITEMS), ...self::EXTRA];
    }

    /**
     * The explanation for the page with these render hook scopes (its class first, then its resource), or null.
     *
     * @param  array<int, string>  $scopes
     */
    public static function forScopes(array $scopes): ?string
    {
        $page = $scopes[0] ?? null;
        if (! is_string($page) || ! class_exists($page)) {
            return null;
        }
        $class = $page;
        if (is_subclass_of($page, ResourcePage::class) && ! in_array($page, self::EXTRA, true)) {
            $resource = $page::getResource();
            $index = $resource::getPages()['index'] ?? null;
            if ($index === null || $index->getPage() !== $page) {
                return null;
            }
            $class = $resource;
        }

        return in_array($class, self::classes(), true) ? self::text($class) : null;
    }

    /** The explanation of a page or resource in the language shown, or null if there is none. */
    public static function text(string $class, ?string $locale = null): ?string
    {
        $key = 'admin.explanations.'.self::key($class);
        foreach (['_without_letters' => Letters::used(), '_without_children' => Children::used()] as $variant => $used) {
            if (! $used && Lang::has($key.$variant, $locale, false)) {
                $key .= $variant;
            }
        }

        return Lang::has($key, $locale, false) ? (string) __($key, [], $locale) : null;
    }
}
