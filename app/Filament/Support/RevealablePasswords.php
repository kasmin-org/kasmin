<?php

namespace App\Filament\Support;

use Filament\Forms\Components\TextInput;

/**
 * A password field with the eye starts with an empty text, never with "nothing" (null). The stored password is not sent to
 * the browser, so the field arrives there without a value, and the browser turns that into an empty text (Filament binds
 * these fields with "wire:model.fill"). The server still held null: the floating "Save" and the question before leaving the
 * page took the difference for a change somebody had made. An empty field is not saved (dehydrated only when filled).
 */
final class RevealablePasswords
{
    public static function configure(): void
    {
        TextInput::configureUsing(fn (TextInput $input) => $input->afterStateHydrated(static function (TextInput $component, mixed $state): void {
            if ($state === null && $component->isPasswordRevealable()) {
                $component->state('');
            }
        }));
    }
}
