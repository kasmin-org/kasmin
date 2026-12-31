<?php

namespace App\Filament\Resources\PublicForms;

use App\Filament\Resources\PublicForms\Pages\ListPublicForms;
use App\Filament\Support\AreaAccess;
use App\Filament\Support\InArea;
use App\Filament\Support\OptionalEnd;
use App\Filament\Support\Switches\SwitchColumn;
use App\Models\Event;
use App\Models\EventRole;
use App\Models\Form;
use App\Models\MembershipType;
use App\Models\PublicForm;
use App\Models\PublicSubmission;
use App\Support\Events\PublicForms;
use App\Support\Mail\Newsletter;
use App\Support\People\Children;
use App\Support\People\GroupTree;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;

/**
 * Public forms.
 */
class PublicFormResource extends Resource
{
    use AreaAccess;
    use InArea;

    public static function area(): string
    {
        return 'forms';
    }

    protected static ?string $model = PublicForm::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedGlobeAlt;

    public static function getModelLabel(): string
    {
        return __('public.form');
    }

    public static function getPluralModelLabel(): string
    {
        return __('public.forms');
    }

    public static function form(Schema $schema): Schema
    {
        $is = fn (string ...$kinds) => fn ($get) => in_array($get('kind'), $kinds, true);

        return $schema->components([
            // "Active" first, as in the internal forms.
            Checkbox::make('active')->label(__('admin.form.active'))->helperText(fn ($get) => $get('kind') === 'signup' ? __('public.signup_active_hint') : null),
            Select::make('kind')->label(__('public.kind'))->options(__('public.kinds'))->required()->live(),
            TextInput::make('title')->label(__('public.title'))->required()->maxLength(150)->live(onBlur: true)
                // Suggest the address from the title as long as it was not changed by hand.
                ->afterStateUpdated(function ($get, $set, ?string $old, ?string $state) {
                    $slug = (string) $get('slug');
                    if ($slug === '' || PublicForm::slugFrom($slug) === PublicForm::slugFrom($old)) {
                        $set('slug', PublicForm::slugFrom($state));
                    }
                }),
            TextInput::make('slug')->label(__('public.slug'))->required()->maxLength(80)->live(debounce: 400)
                ->dehydrateStateUsing(fn (?string $state) => PublicForm::slugFrom($state))
                ->rule(fn (?PublicForm $record) => function (string $attribute, mixed $value, \Closure $fail) use ($record) {
                    $slug = PublicForm::slugFrom(is_string($value) ? $value : '');
                    if ($slug === '') {
                        $fail(__('public.slug_empty'));
                    } elseif (PublicForm::slugTaken($slug, $record?->id)) {
                        $fail(__('public.slug_taken', ['slug' => $slug]));
                    }
                })
                ->helperText(fn ($get, ?PublicForm $record) => self::addressPreview((string) $get('slug'), $record)),
            Textarea::make('intro')->label(__('public.intro'))->rows(3),
            Select::make('event_id')->searchable()->label(__('admin.event.singular'))->visible($is('event'))->required($is('event'))->live()
                ->options(fn () => Event::query()->where('ends_at', '>=', now())->oldest('starts_at')->pluck('title', 'id')->all()),
            // The roles of the chosen event.
            Select::make('role_key')->label(__('admin.event.role'))->options(fn ($get) => EventRole::optionsOf(filled($get('event_id')) ? (int) $get('event_id') : null))->visible($is('event'))->required($is('event')),
            Select::make('form_id')->searchable()->label(__('public.questions'))->visible($is('application'))
                ->options(fn () => Form::query()->where('kind', 'registration')->get()->mapWithKeys(fn (Form $f) => [$f->id => $f->label()])->all()),
            Select::make('group_id')->searchable()->label(__('public.group'))->helperText(fn ($get) => $get('kind') === 'signup' ? __('public.signup_group_hint') : null)->options(fn () => GroupTree::options(fn (Builder $q) => $q->where('kind', 'manual'))),
            Select::make('membership_type_id')->searchable()->label(__('admin.finance.membership_type'))->visible($is('application'))
                ->options(fn () => MembershipType::query()->orderBy('sort')->orderBy('id')->get()->mapWithKeys(fn (MembershipType $t) => [$t->id => $t->label()])->all()),
            Checkbox::make('needs_approval')->label(__('public.needs_approval'))->default(true)->visible($is('application')),
            OptionalEnd::make(DateTimePicker::make('opens_at')->seconds(false), __('public.opens_on'), __('public.no_opening')),
            // Compared with the opening only while that one is ticked.
            OptionalEnd::make(DateTimePicker::make('closes_at')->seconds(false)
                ->rule(fn (DateTimePicker $component, Get $get): string => OptionalEnd::ticked($get, 'opens_at') ? 'after:'.$component->resolveRelativeStatePath('opens_at') : 'nullable'),
                __('public.closes_on'), __('public.no_closing')),
            // Only while it has an effect (Newsletter::asks); what is stored stays and counts again once both switches are on.
            Checkbox::make('ask_newsletter')->label(__('public.ask_newsletter'))->visible(fn (Get $get): bool => Newsletter::asksOnForms() && $is('event', 'application', 'signup')($get)),
            // The address of the person: it becomes the address of the person.
            Select::make('ask_address')->label(__('public_minors.ask_address'))->helperText(__('public_minors.ask_address_hint'))->visible($is('event', 'application'))
                ->options(['no' => __('public_minors.address.no'), 'optional' => __('public_minors.address.optional'), 'required' => __('public_minors.address.required')])
                ->default('no')->selectablePlaceholder(false),
            // The minimum age: younger people are not taken; their legal guardian registers them in the portal.
            TextInput::make('min_age')->label(__('public.min_age'))->helperText(fn () => __(Children::used() ? 'public.min_age_help' : 'public.min_age_help_adults'))->numeric()->integer()->minValue(0)->maxValue(99)->required()
                ->default(fn () => PublicForms::defaultMinimumAge())->suffix(__('public.years')),
            Checkbox::make('on_start_page')->label(__('public.on_start_page'))->visible(fn ($get) => $get('kind') !== 'signup'),
        ]);
    }

    /** The full address the form gets, while typing, with a button to copy it. */
    public static function addressPreview(string $typed, ?PublicForm $record): HtmlString
    {
        $slug = PublicForm::slugFrom($typed);
        if ($slug === '') {
            return new HtmlString(e(__('public.slug_hint')));
        }
        $url = route('public.form', $slug);
        $moved = $record !== null && $record->exists && $record->slug !== $slug ? '<br>'.e(__('public.slug_moved', ['old' => route('public.form', $record->slug)])) : '';
        $except = $record !== null && $record->exists ? $record->id : null;
        $forwarding = PublicForm::query()->when($except !== null, fn ($query) => $query->whereKeyNot($except))->whereJsonContains('old_slugs', $slug)->first();
        if ($forwarding !== null) {
            $moved .= '<br>'.e(__('public.slug_takes_forward', ['title' => $forwarding->titleText()]));
        }

        return new HtmlString(e(__('public.slug_preview')).' <code class="break-all font-semibold">'.e($url).'</code>'
            .' <button type="button" class="ms-1 underline" x-data="{ copied: false }" x-on:click="navigator.clipboard.writeText('.e((string) json_encode($url)).'); copied = true; setTimeout(() => copied = false, 2000)"'
            .' x-text="copied ? '.e((string) json_encode(__('public.copied'))).' : '.e((string) json_encode(__('public.copy'))).'">'.e(__('public.copy')).'</button>'.$moved);
    }

    /** The question before a public form with open submissions (link not confirmed yet, waiting for approval) is switched off. */
    public static function switchOffQuestion(PublicForm $form): ?string
    {
        $open = PublicSubmission::query()->where('public_form_id', $form->id)
            ->where(fn ($q) => $q->where('status', 'pending')->orWhere(fn ($u) => $u->where('status', 'unconfirmed')->where('expires_at', '>', now())))->count();

        return $open > 0 ? trans_choice('switches.public_form.text', $open, ['count' => $open, 'name' => $form->titleText()]) : null;
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('title')->label(__('public.title'))->state(fn (PublicForm $record) => $record->titleText())->description(fn (PublicForm $record) => $record->url()),
            TextColumn::make('kind')->label(__('public.kind'))->formatStateUsing(fn (string $state) => __('public.kinds.'.$state))->badge(),
            TextColumn::make('min_age')->label(__('public.min_age'))->formatStateUsing(fn ($state) => (int) $state > 0 ? __('public.from_age', ['age' => (int) $state]) : __('public.everybody')),
            // One click; switching off a form with open submissions (unconfirmed links, waiting for approval) asks first.
            SwitchColumn::make('active', __('admin.form.active'), self::class, fn (PublicForm $record) => $record->titleText(), fn (PublicForm $record) => self::switchOffQuestion($record)),
        ])->recordActions([
            Action::make('open')->label(__('public.open_page'))->icon('heroicon-o-arrow-top-right-on-square')->url(fn (PublicForm $record) => route('public.form', $record->slug), true)->visible(fn (PublicForm $record) => $record->active),
            EditAction::make(),
        ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListPublicForms::route('/')];
    }
}
