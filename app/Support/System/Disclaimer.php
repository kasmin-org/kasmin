<?php

namespace App\Support\System;

use App\Support\Audit\Audit;
use App\Support\LocalTime;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * The disclaimer (N4): the AGPL-3.0 already excludes warranty and liability as far as the law allows (sections 15 and
 * 16); Kasmin says it once more, plainly and visibly – in the README, in the documentation of the installation, in the
 * web installer (confirmed before installing) and on the system page (About Kasmin). Who confirmed it, when and where
 * is stored with the installation (system_meta), with the version of the text: a new text would be confirmed again.
 */
class Disclaimer
{
    /** Version of the text; raised when the text changes in substance. */
    public const VERSION = 1;

    public const KEY = 'disclaimer_accepted';

    /** Where it was confirmed. */
    public const VIA = ['web', 'cli', 'admin', 'setup'];

    public static function text(?string $locale = null): string
    {
        return (string) __('system.disclaimer.text', [], $locale);
    }

    /** Stores the confirmation (and writes it into the audit log). */
    public function accept(string $via, string $name): void
    {
        $value = ['version' => self::VERSION, 'at' => now()->toIso8601String(), 'name' => mb_substr(trim($name), 0, 200), 'via' => in_array($via, self::VIA, true) ? $via : 'admin'];
        DB::table('system_meta')->updateOrInsert(['key' => self::KEY], ['value' => (string) json_encode($value), 'created_at' => now(), 'updated_at' => now()]);
        Audit::record('system.disclaimer_accepted', null, null, ['version' => self::VERSION, 'via' => $value['via']]);
    }

    /**
     * The confirmation of the current text, or null.
     *
     * @return array{at: Carbon, name: string, via: string}|null
     *
     * @phpstan-impure
     */
    public function accepted(): ?array
    {
        try {
            $value = json_decode((string) DB::table('system_meta')->where('key', self::KEY)->value('value'), true);
        } catch (Throwable) {
            return null;
        }
        if (! is_array($value) || (int) ($value['version'] ?? 0) !== self::VERSION || ! is_string($value['at'] ?? null)) {
            return null;
        }

        return ['at' => LocalTime::fromDatabase($value['at']) ?? now(), 'name' => (string) ($value['name'] ?? ''), 'via' => (string) ($value['via'] ?? 'admin')];
    }
}
