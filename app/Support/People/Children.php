<?php

namespace App\Support\People;

use App\Support\Audit\Audit;
use App\Support\Install\Defaults;
use App\Support\Install\MailTemplateDefaults;
use App\Support\Language;
use App\Support\LocalTime;
use App\Support\Settings;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Global switch "Use children and legal guardians" (0.34; on by default). Off, Kasmin is a plain club management:
 * no legal guardians and no children in the portal, no sibling discount, no settings and automations for children; lists
 * show the contact data of the person itself. It can be switched off only while no person has a running legal guardian
 * (data is never deleted); switching it on is always possible.
 */
final class Children
{
    public const string SETTING = 'use_children';

    /** A guardianship ends at 18 for everybody: the age of majority in Austria, Germany and Switzerland. */
    public const int ADULT_AGE = 18;

    public static function used(): bool
    {
        return Settings::bool(self::SETTING);
    }

    /**
     * A text that mentions children or legal guardians, or its variant without them ("…_without_children") while they are not used
     * (as Letters::text()).
     *
     * @param  array<string, int|string>  $with
     */
    public static function text(string $key, array $with = []): string
    {
        return (string) __(self::variant($key), $with);
    }

    /** The same for a text with a number in it. */
    public static function choice(string $key, int $count): string
    {
        return trans_choice(self::variant($key), $count, ['count' => $count]);
    }

    private static function variant(string $key): string
    {
        return ! self::used() && trans()->has($key.'_without_children') ? $key.'_without_children' : $key;
    }

    /** Running links child ↔ legal guardian. */
    public static function links(): int
    {
        return DB::table('guardianships')->where(fn ($q) => $q->whereNull('ends_on')->orWhereDate('ends_on', '>=', LocalTime::today()->toDateString()))->count();
    }

    /** Why the switch cannot be turned off now, or null. */
    public static function whyStays(): ?string
    {
        $links = self::links();

        return $links > 0 ? trans_choice('people.children_switch.has_links', $links, ['count' => $links]) : null;
    }

    /** Switches it, checked as whyStays(), with the old and the new value in the audit log. */
    public static function set(bool $on, string $section): void
    {
        $before = self::used();
        if ($before && ! $on && ($why = self::whyStays()) !== null) {
            throw new RuntimeException($why);
        }
        Settings::set(self::SETTING, $on ? '1' : '0');
        if ($before !== $on) {
            Audit::record('settings.use_children_changed', null, [self::SETTING => ['old' => $before, 'new' => $on]], ['section' => $section]);
        }
        if ($on) {
            Defaults::inLanguage(Language::current(), fn (): int => app(MailTemplateDefaults::class)->install(only: MailTemplateDefaults::GUARDIANS));
        }
    }

    /** Stops what needs children and legal guardians while the switch is off. */
    public static function ensureUsed(): void
    {
        if (! self::used()) {
            throw new RuntimeException((string) __('people.children_switch.off'));
        }
    }
}
