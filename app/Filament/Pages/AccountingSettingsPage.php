<?php

namespace App\Filament\Pages;

use App\Filament\Support\InArea;
use App\Filament\Support\SettingsPage;
use App\Models\User;
use App\Support\Accounting\FourEyes;
use App\Support\Auth\Permissions;
use BackedEnum;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Support\Icons\Heroicon;

/**
 * Settings of the accounting (R7, R34): the four-eyes principle of expense claims. For the finance roles (Finance –
 * edit), like the invoice settings; the switches "use cost centres" and "use funds" stay in the global settings.
 */
class AccountingSettingsPage extends SettingsPage
{
    use InArea;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedAdjustmentsHorizontal;

    protected static ?string $slug = 'settings/accounting';

    public static function getNavigationLabel(): string
    {
        return __('accounting.settings.page');
    }

    public function getTitle(): string
    {
        return __('accounting.settings.page');
    }

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && Permissions::allows($user, 'finance', 'edit');
    }

    protected static function keys(): array
    {
        return [];
    }

    protected static function switches(): array
    {
        return [FourEyes::SETTING];
    }

    protected static function section(): string
    {
        return 'accounting';
    }

    protected function sections(): array
    {
        return [
            Section::make(__('accounting.expenses.settings.section'))->schema([
                Toggle::make(FourEyes::SETTING)->label(__('accounting.expenses.settings.four_eyes'))
                    ->hintIcon('heroicon-m-question-mark-circle', __('accounting.expenses.settings.four_eyes_hint'))
                    ->helperText(function () {
                        $approvers = FourEyes::approvers();

                        return trans_choice('accounting.four_eyes.approvers', $approvers->count(), ['count' => $approvers->count(),
                            'names' => $approvers->map(fn (User $user) => $user->person?->fullName() ?? $user->email)->implode(', ')]);
                    })
                    // Only with two people who can approve (R34); a principle that is on already stays on (a notification says why).
                    ->rule(fn () => function (string $attribute, mixed $value, \Closure $fail) {
                        if ($value && ! FourEyes::on() && ($why = FourEyes::whyNot()) !== null) {
                            $fail($why);
                        }
                    }),
            ]),
        ];
    }

    protected function saved(array $data): void
    {
        FourEyes::check();
    }
}
