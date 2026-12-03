<?php

namespace App\Filament\Pages;

use App\Filament\Support\InArea;
use App\Filament\Support\SettingsPage;
use App\Models\Person;
use App\Models\PublicForm;
use App\Support\Audit\Audit;
use App\Support\Auth\Permissions;
use App\Support\Mail\Newsletter;
use App\Support\Settings;
use BackedEnum;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Support\Icons\Heroicon;
use Illuminate\Validation\ValidationException;

/**
 * The newsletter (R26): switched on for the installation with its sign-up form, and whether other public forms ask for it.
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
        return [Newsletter::FORM];
    }

    protected static function switches(): array
    {
        return [Newsletter::ENABLED, 'newsletter_ask'];
    }

    protected static function section(): string
    {
        return 'newsletter';
    }

    protected function sections(): array
    {
        return [
            Section::make(__('newsletter.settings'))->description(__('newsletter.settings_intro'))->columns(['md' => 2])->schema([
                Toggle::make(Newsletter::ENABLED)->label(__('newsletter.enabled'))->inline(false)->live()->helperText(__('newsletter.enabled_hint')),
                Select::make(Newsletter::FORM)->searchable()->label(__('newsletter.form'))->helperText(__('newsletter.form_hint'))
                    ->options(fn () => PublicForm::query()->where('kind', 'newsletter')->where('active', true)->orderBy('id')->get()->mapWithKeys(fn (PublicForm $f) => [$f->id => $f->titleText()])->all())
                    ->required(fn ($get) => (bool) $get(Newsletter::ENABLED)),
                Toggle::make('newsletter_ask')->label(__('newsletter.ask'))->inline(false)->helperText(__('newsletter.ask_hint')),
                Text::make(fn () => trans_choice('newsletter.subscribers', count(Newsletter::subscribers()), ['count' => count(Newsletter::subscribers())])),
            ]),
        ];
    }

    /** Through Newsletter::configure: switched on only with an active sign-up form, in the audit log. */
    public function save(): void
    {
        $data = $this->form->getState();
        $form = filled($data[Newsletter::FORM] ?? null) ? (int) $data[Newsletter::FORM] : null;
        try {
            Newsletter::configure((bool) ($data[Newsletter::ENABLED] ?? false), $form, 'admin');
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(['data.'.Newsletter::FORM => $e->errors()[Newsletter::FORM] ?? [__('newsletter.form_needed')]]);
        }
        Settings::set('newsletter_ask', ($data['newsletter_ask'] ?? false) ? '1' : '0');
        Audit::record('settings.updated', null, null, ['section' => self::section()]);
        Notification::make()->title(__('admin.settings.saved'))->success()->send();
    }
}
