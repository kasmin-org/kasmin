<?php

namespace App\Filament\Support;

use Filament\Pages\Concerns\HasUnsavedDataChangesAlert;
use Filament\Resources\Pages\CreateRecord;
use Filament\Resources\Pages\EditRecord;

/**
 * N7 (229, supplement): which pages get the floating "Save" (filament/floating-save.blade.php) – every page whose form is
 * saved with "Save" and that knows what is saved (the hash of Filament's warning about unsaved changes): creating and
 * editing a record, and the settings pages (SettingsPage, sections with "Save"). Not the lists, whose dialogs have their
 * own buttons, and not the switches, which take effect at once (N5).
 */
final class FloatingSave
{
    /** @param  array<mixed>  $scopes  the classes of the page (render hook scopes) */
    public static function on(array $scopes): bool
    {
        foreach ($scopes as $scope) {
            if (! is_string($scope) || ! class_exists($scope)) {
                continue;
            }
            if (is_subclass_of($scope, EditRecord::class) || is_subclass_of($scope, CreateRecord::class)
                || in_array(HasUnsavedDataChangesAlert::class, class_uses_recursive($scope), true)) {
                return true;
            }
        }

        return false;
    }
}
