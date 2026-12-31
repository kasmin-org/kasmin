<?php

namespace App\Filament\Pages;

use App\Filament\Support\InArea;
use App\Filament\Support\SettingsPage;
use App\Filament\Support\Switches\InstantSwitch;
use App\Models\Person;
use App\Models\PublicForm;
use App\Support\Auth\Permissions;
use App\Support\Mail\Newsletter;
use App\Support\Settings;
use BackedEnum;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Text;
use Filament\Support\Icons\Heroicon;

/**
 * The newsletter: switched on for the installation with its sign-up form, and whether other public forms ask for it.
 * Both take effect at once; the sign-up form is the value of the switch (a dialog). The question of the other forms is shown only while the newsletter is on.
 */
class NewsletterSettingsPage extends SettingsPage
{
    use InArea;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedNewspaper;

    protected static ?string $slug = 'settings/newsletter';

    public static function getNavigationLabel(): string
    {
        return __('newsletter.settings');
    }

    public function getTitle(): string
    {
        return __('newsletter.settings');
    }

    public static function canAccess(): bool
    {
        $person = auth()->user();

        return $person instanceof Person && Permissions::allows($person, 'settings', 'edit');
    }

    protected static function keys(): array
    {
        return [];
    }

    protected static function section(): string
    {
        return 'newsletter';
    }

    protected function instantSwitches(): array
    {
        return [
            // A switch with a value – on needs the sign-up form (Newsletter::configure checks it and logs the change).
            Newsletter::ENABLED => InstantSwitch::make(Newsletter::ENABLED, fn () => Newsletter::enabled(), function (bool $on, array $values): void {
                $form = $on ? (filled($values[Newsletter::FORM] ?? null) ? (int) $values[Newsletter::FORM] : null) : Newsletter::form()?->id;
                Newsletter::configure($on, $form, 'admin');
            })->values(
                fn () => [Select::make(Newsletter::FORM)->searchable()->label(__('newsletter.form'))->helperText(__('newsletter.form_hint'))->required()
                    ->options(fn () => PublicForm::query()->where('kind', 'newsletter')->where('active', true)->orderBy('id')->get()->mapWithKeys(fn (PublicForm $f) => [$f->id => $f->titleText()])->all())],
                fn () => [Newsletter::FORM => Newsletter::form()->id ?? PublicForm::query()->where('kind', 'newsletter')->where('active', true)->orderBy('id')->value('id')],
                fn () => ($form = Newsletter::form()) !== null ? __('switches.newsletter.form', ['form' => $form->titleText()]) : null,
                __('switches.newsletter.off'),
            ),
            // Only while the newsletter is on: without it nobody is asked. What is stored stays.
            'newsletter_ask' => InstantSwitch::make('newsletter_ask', fn () => Settings::bool('newsletter_ask'), fn (bool $on) => Settings::setSwitch('newsletter_ask', $on, 'newsletter'))
                ->allowed(fn () => Newsletter::enabled()),
        ];
    }

    protected function sections(): array
    {
        return [
            $this->switchesSection([
                Toggle::make(Newsletter::ENABLED)->label(__('newsletter.enabled'))->helperText(__('newsletter.enabled_hint')),
                Toggle::make('newsletter_ask')->label(__('newsletter.ask'))->helperText(__('newsletter.ask_hint'))->visible(fn () => Newsletter::enabled()),
                Text::make(fn () => trans_choice('newsletter.subscribers', count(Newsletter::subscribers()), ['count' => count(Newsletter::subscribers())])),
            ], __('newsletter.settings'), __('newsletter.settings_intro').' '.__('switches.section_hint')),
        ];
    }
}
