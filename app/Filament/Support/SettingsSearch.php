<?php

namespace App\Filament\Support;

use App\Filament\Pages\AccountingSettingsPage;
use App\Filament\Pages\GlobalSettingsPage;
use App\Filament\Pages\InvoiceSettingsPage;
use App\Filament\Pages\NewsletterSettingsPage;
use App\Filament\Pages\OrganisationSettingsPage;
use App\Filament\Pages\PrivacyPage;
use App\Filament\Resources\MailAccounts\MailAccountResource;
use App\Filament\Resources\MailAccounts\Pages\EditMailAccount;
use App\Filament\Resources\MailAccounts\Schemas\MailAccountForm;
use App\Support\Accounting\Accounting;
use App\Support\Accounting\Retention;
use App\Support\Backup\RemoteBackup;
use App\Support\Mail\Letters;
use App\Support\Mail\Newsletter;
use App\Support\People\Children;
use App\Support\System\AutoUpdate;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Hidden;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * The search over all settings pages. The field "Search in the settings" first filters the page
 * that is open; when nothing matches there, it looks in this index: the section headings, field labels, hints and helper
 * texts of every settings page, read from the page schemas – not by rendering the pages. The index is built once per
 * language, version and state of the switches that show or hide settings (a hidden field is not offered) and kept in the cache; the pages a
 * person may not open are left out when it is handed to the browser.
 */
final class SettingsSearch
{
    /**
     * The pages with settings, in the order of the results. Each of them shows the search field (render hook of the admin
     * panel), and each can be the target of a result.
     *
     * @var list<class-string>
     */
    public const array PAGES = [
        GlobalSettingsPage::class, OrganisationSettingsPage::class, MailAccountResource::class, NewsletterSettingsPage::class,
        InvoiceSettingsPage::class, AccountingSettingsPage::class, PrivacyPage::class,
    ];

    /** At most this many results from other pages. */
    public const int MAX_RESULTS = 8;

    /**
     * The whole index of the current language (cached).
     *
     * @return list<array{page: string, section: string, field: string|null, text: string}>
     */
    public static function index(): array
    {
        return Cache::rememberForever(self::cacheKey(), fn () => self::build());
    }

    /** The key of the index in the cache: a new version (an update), another language or another state of the switches builds it again. */
    public static function cacheKey(): string
    {
        // Every switch below which a settings page shows or hides something, and what else decides about it.
        $shown = [Children::used(), Accounting::used(), Accounting::costCenters(), Accounting::expenses(), Accounting::used() && Retention::ibansStored(), Newsletter::enabled(),
            Letters::used(), app(AutoUpdate::class)->enabled(), RemoteBackup::enabled()];

        return 'settings-search:'.config('kasmin.version').':'.app()->getLocale().':'.implode('', array_map(fn (bool $on): string => $on ? '1' : '0', $shown));
    }

    /**
     * The entries a person may open – without the page that is open (it was searched already) – with the title and the
     * address of their page, for the browser.
     *
     * @return list<array{page: string, url: string, section: string, field: string|null, text: string}>
     */
    public static function forBrowser(?string $current): array
    {
        $pages = [];
        foreach (self::PAGES as $class) {
            if ($class !== $current && Areas::allowed($class) && ! Areas::withoutAccounting($class)) {
                $pages[$class] = ['page' => self::title($class), 'url' => $class::getUrl()];
            }
        }
        $entries = [];
        foreach (self::index() as $entry) {
            if (isset($pages[$entry['page']])) {
                $entries[] = [...$pages[$entry['page']], 'section' => $entry['section'], 'field' => $entry['field'], 'text' => $entry['text']];
            }
        }

        return $entries;
    }

    /**
     * What the browser does with the index, here for the tests and the API of the future: the entries that contain every
     * word of the query; a match of the section itself is one result for the section.
     *
     * @param  list<array{page: string, url: string, section: string, field: string|null, text: string}>  $entries
     * @return list<array{page: string, url: string, section: string, field: string|null, text: string}>
     */
    public static function search(array $entries, string $query): array
    {
        $words = array_values(array_filter(preg_split('/\s+/u', mb_strtolower(trim($query))) ?: [], fn ($w) => $w !== ''));
        if ($words === []) {
            return [];
        }
        $found = [];
        foreach ($entries as $entry) {
            if (array_filter($words, fn ($w) => ! str_contains($entry['text'], $w)) === []) {
                $found[] = $entry;
            }
        }

        return array_slice($found, 0, self::MAX_RESULTS);
    }

    /**
     * The class whose search field is shown on a page with these render hook scopes, or null.
     *
     * @param  array<int, string>  $scopes
     */
    public static function pageOf(array $scopes): ?string
    {
        foreach ($scopes as $scope) {
            if (in_array($scope, self::PAGES, true)) {
                return $scope;
            }
        }

        return null;
    }

    /** The fragment of a link that opens the page at the section and highlights the field (read by the search field). */
    public static function fragment(string $section, ?string $field = null): string
    {
        return '#'.http_build_query(array_filter(['in' => $section, 'find' => $field], fn ($v) => $v !== null && $v !== ''), '', '&', PHP_QUERY_RFC3986);
    }

    /** @return list<array{page: string, section: string, field: string|null, text: string}> */
    private static function build(): array
    {
        $entries = [];
        foreach (self::PAGES as $class) {
            try {
                foreach (self::sections($class) as $section) {
                    $entries = [...$entries, ...self::entries($class, $section)];
                }
            } catch (Throwable $e) {
                report($e); // a page that cannot be read leaves only itself out
            }
        }

        return $entries;
    }

    /** @return list<Component> the sections of a page, read from its schema */
    private static function sections(string $class): array
    {
        if ($class === PrivacyPage::class) {
            // A page of its own (Blade, no form): its two sections, by their headings.
            return [Section::make(__('privacy.requests'))->description(__('privacy.requests_hint')), Section::make(__('privacy.retention'))];
        }
        if ($class === MailAccountResource::class) {
            $schema = MailAccountForm::configure(Schema::make(app(EditMailAccount::class)));
        } else {
            /** @var SettingsPage $page */
            $page = app($class);
            $schema = $page->form(Schema::make($page));
        }

        return array_values(array_filter($schema->getComponents(withHidden: true), fn ($c) => $c instanceof Component));
    }

    /** @return list<array{page: string, section: string, field: string|null, text: string}> */
    private static function entries(string $class, Component $section): array
    {
        $heading = $section instanceof Section ? self::text(fn () => $section->getHeading()) : '';
        if ($heading === '') {
            return [];
        }
        $entries = [['page' => $class, 'section' => $heading, 'field' => null,
            'text' => mb_strtolower(trim($heading.' '.self::text(fn () => $section->getDescription())))]];
        $seen = [];
        foreach (self::fields($section) as $field) {
            $label = self::text(fn () => $field->getLabel());
            // One entry for a check box and the value beside it, which have the same label (OptionalEnd).
            if ($label === '' || $field instanceof Hidden || isset($seen[$label])) {
                continue;
            }
            $seen[$label] = true;
            $hints = [self::text(fn () => $field->getHintIconTooltip()), self::helper($field)];
            $entries[] = ['page' => $class, 'section' => $heading, 'field' => $label, 'text' => mb_strtolower(trim($label.' '.implode(' ', $hints)))];
        }

        return $entries;
    }

    /** @return list<Field> the fields within a section, also within groups and grids */
    private static function fields(Component $component): array
    {
        $fields = [];
        try {
            $children = $component->getChildComponents();
        } catch (Throwable) {
            return [];
        }
        foreach ($children as $child) {
            if ($child instanceof Field) {
                $fields[] = $child;
            } elseif ($child instanceof Component && ! $child instanceof Section) {
                $fields = [...$fields, ...self::fields($child)];
            }
        }

        return $fields;
    }

    /** The helper text below a field, if it does not need the state of the form. */
    private static function helper(Field $field): string
    {
        try {
            $schema = $field->getChildSchema(Field::BELOW_CONTENT_SCHEMA_KEY);
            $texts = [];
            foreach ($schema?->getComponents(withHidden: true) ?? [] as $component) {
                if ($component instanceof Text) {
                    $texts[] = self::text(fn () => $component->getContent());
                }
            }

            return implode(' ', $texts);
        } catch (Throwable) {
            return '';
        }
    }

    /** A text of the schema as plain text; a text that needs the state of the form is left out. */
    private static function text(\Closure $get): string
    {
        try {
            $value = $get();
        } catch (Throwable) {
            return '';
        }
        $value = $value instanceof Htmlable ? strip_tags($value->toHtml()) : (is_string($value) ? $value : '');

        return trim((string) preg_replace('/\s+/u', ' ', html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8')));
    }

    private static function title(string $class): string
    {
        return (string) $class::getNavigationLabel();
    }
}
