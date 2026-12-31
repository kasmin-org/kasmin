<?php

namespace App\Filament\Support;

use App\Support\Settings;
use Filament\Forms\Components\Field;
use Illuminate\Database\Eloquent\Model;

/**
 * What is stored for a field at the moment. A rule that came later never complains about it: the value is only refused when somebody changes this
 * very field, and everything else of the same record can still be saved.
 */
final class StoredValue
{
    public static function of(Field $field): ?string
    {
        $name = $field->getName();
        $record = $field->getRecord();
        $value = match (true) {
            $record instanceof Model && $record->exists => $record->hasAttribute($name) ? $record->getAttribute($name) : null,
            $field->getLivewire() instanceof SettingsPage && ! str_contains($name, '.') => Settings::get($name),
            default => null,
        };

        return is_string($value) ? $value : null;
    }
}
