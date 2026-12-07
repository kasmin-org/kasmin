<?php

namespace App\Support\Install;

use App\Models\Automation;

/**
 * Standard texts, automations and event types that a migration brings along. They are installed after all migrations:
 * the models belong to the newest database, so in between a column may still be missing.
 */
class AfterMigrations
{
    /** @var array<class-string<MailTemplateDefaults|AutomationDefaults|EventTemplateDefaults|FormDefaults>, true> */
    private static array $requested = [];

    /** @var list<string> */
    private static array $automations = [];

    /** @param  class-string<MailTemplateDefaults|AutomationDefaults|EventTemplateDefaults|FormDefaults>  ...$defaults */
    public static function request(string ...$defaults): void
    {
        foreach ($defaults as $class) {
            self::$requested[$class] = true;
        }
    }

    /** @var list<string> */
    private static array $switchedOff = [];

    /** Single automations for every installation, also without defaults. */
    public static function automations(string ...$keys): void
    {
        array_push(self::$automations, ...array_values($keys));
    }

    /**
     * Single automations that an existing installation gets switched off, whatever the standard says (package 17b, 151B: a new
     * installation gets them as the standard says).
     */
    public static function switchedOff(string ...$keys): void
    {
        array_push(self::$automations, ...array_values($keys));
        array_push(self::$switchedOff, ...array_values($keys));
    }

    public static function run(): void
    {
        [$requested, $automations, $off] = [array_keys(self::$requested), self::$automations, self::$switchedOff];
        [self::$requested, self::$automations, self::$switchedOff] = [[], [], []];
        // Before anything is created here: what was chosen at the installation.
        $locale = Defaults::wanted();
        foreach ($automations as $key) {
            $definition = AutomationDefaults::definitions()[$key];
            Automation::query()->firstOrCreate(['key' => $key], (in_array($key, $off, true) ? ['active' => false] : []) + $definition + ['is_standard' => true, 'active' => false]);
        }
        // Only where the standard content was chosen at the installation.
        foreach ($locale === null ? [] : $requested as $class) {
            $class === EventTemplateDefaults::class ? app($class)->install((string) $locale) : app($class)->install();
        }
    }
}
