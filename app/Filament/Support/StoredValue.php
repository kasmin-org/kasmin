<?php

namespace App\Filament\Support;

use App\Support\Settings;
use Filament\Forms\Components\Field;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * What is stored for a field at the moment. A rule that came later never complains about it: the value is only refused when somebody changes this
 * very field, and everything else of the same record can still be saved.
 */
final class StoredValue
{
    public static function of(Field $field): ?string
    {
        $value = self::at($field, $field->getName());

        return is_string($value) ? $value : null;
    }

    /** What is stored under a name of the same record ("max_age", "trigger_config.time"), as the model or the settings have it. */
    public static function at(Field $field, string $name): mixed
    {
        $record = $field->getRecord();
        [$attribute, $rest] = [Str::before($name, '.'), str_contains($name, '.') ? Str::after($name, '.') : null];
        if ($record instanceof Model && $record->exists) {
            $value = $record->hasAttribute($attribute) ? $record->getAttribute($attribute) : null;

            return $rest === null ? $value : data_get($value, $rest);
        }

        return $rest === null && $field->getLivewire() instanceof SettingsPage ? Settings::get($name) : null;
    }
}
