<?php

namespace App\Filament\Resources\Events\Schemas;

use App\Filament\Support\AccountingFields;
use App\Filament\Support\FormFunction;
use App\Filament\Support\Money;
use App\Filament\Support\MoreFunctions;
use App\Filament\Support\OrganiserField;
use App\Models\Event;
use App\Models\EventDocument;
use App\Models\EventInstallment;
use App\Models\EventRole;
use App\Models\EventTemplate;
use App\Models\Form;
use App\Models\Invoice;
use App\Models\MembershipType;
use App\Models\Participation;
use App\Support\Auth\Permissions;
use App\Support\Events\Cancellation;
use App\Support\Events\EventTemplates;
use App\Support\Finance\Currency;
use App\Support\People\Children;
use App\Support\People\GroupTree;
use App\Support\Records\Records;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Pages\CreateRecord;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Fieldset;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\HtmlString;

class EventForm
{
    public static function configure(Schema $schema): Schema
    {
        // G8: the form in tabs – general, roles and places, prices and instalments; the registrations have their own page (G26). N11 (S3): each tab shows
        // what every event needs, rare functions come with a button (MoreFunctions). The open tab stays in the address (?tab=…), Filament opens the
        // tab of the first error. The key of a tab is never the name of a list in it: the buttons of the list would not be found.
        $edit = fn (?Event $record): bool => self::mayEdit($record);
        $prices = fn (?Event $record): bool => self::mayEdit($record) || Permissions::current('finance', 'edit');

        return $schema->components([
            Tabs::make(__('admin.event.singular'))->key('event-tabs', isInheritable: false)->columnSpanFull()->persistTabInQueryString()->tabs([
                Tab::make(__('admin.event.tabs.general'))->key('tab-general', isInheritable: false)->icon('heroicon-o-information-circle')->schema([
                    Section::make()->disabled(fn (?Event $record) => ! self::mayEdit($record))->columnSpanFull()->columns(['md' => 2])->schema(self::general()),
                    // G8: what is needed rarely, collapsed – the title, dates and registration stay at the top.
                    Section::make(__('admin.event.more_details'))->disabled(fn (?Event $record) => ! self::mayEdit($record))->collapsible()->collapsed()->columnSpanFull()->columns(['md' => 2])
                        ->description(__('admin.event.more_details_hint'))->schema(self::details()),
                    ...MoreFunctions::make('general_functions', [
                        new FormFunction('bus', __('events.bus.title'), [
                            TextInput::make('bus_seats')->label(__('events.bus.seats'))->numeric()->integer()->required()->minValue(1)->maxValue(1000)->helperText(__('events.bus.seats_hint')),
                        ], ['bus_seats' => null]),
                    ], $edit),
                ]),
                Tab::make(__('admin.event.tabs.roles'))->key('tab-roles', isInheritable: false)->icon('heroicon-o-user-group')->schema([
                    Section::make()->disabled(fn (?Event $record) => ! self::mayEdit($record))->columnSpanFull()->description(__('participant_roles.roles_hint'))->schema([self::roles()]),
                ]),
                Tab::make(__('admin.event.tabs.prices'))->key('tab-prices', isInheritable: false)->icon('heroicon-o-banknotes')->schema([
                    Section::make()->disabled(fn (?Event $record) => ! $prices($record))->columnSpanFull()->columns(['md' => 2])->schema(self::plan()),
                    ...MoreFunctions::make('price_functions', [
                        new FormFunction('sibling_discount', __('admin.finance.sibling_mode'), [
                            Select::make('sibling_mode')->label(__('admin.finance.sibling_kind'))->options(__('finance.sibling_mode'))->required()->live(),
                            Money::input('sibling_amount_cents', __('admin.finance.sibling_amount'))->helperText(__('admin.finance.sibling_amount_hint')),
                            TextInput::make('sibling_cap_position')->label(__('admin.finance.sibling_cap'))->numeric()->minValue(2)
                                ->hintIcon('heroicon-m-question-mark-circle', tooltip: __('admin.finance.sibling_cap_hint'))->visible(fn (Get $get) => $get('sibling_mode') === 'staggered'),
                            TextInput::make('sibling_min_children')->label(__('admin.finance.sibling_min'))->numeric()->minValue(2)->dehydrateStateUsing(fn (mixed $state) => max(2, (int) self::number($state)))
                                ->visible(fn (Get $get) => $get('sibling_mode') === 'all'),
                        ], ['sibling_mode' => 'none', 'sibling_amount_cents' => 0, 'sibling_cap_position' => null, 'sibling_min_children' => 2], ['sibling_mode' => 'staggered', 'sibling_min_children' => 2],
                            available: fn (): bool => Children::used(), filled: fn (callable $get): bool => ! in_array($get('sibling_mode'), [null, 'none'], true)),
                        self::memberDiscount(),
                        self::eventMembership(),
                        new FormFunction('cancellation', __('admin.finance.cancellation'), [
                            Money::input('cancellation_fee_cents', __('admin.finance.cancellation_fee'))->helperText(__('admin.finance.cancellation_fee_hint')),
                            Textarea::make('cancellation_text')->label(__('admin.finance.cancellation_text'))->rows(3)->helperText(__('admin.finance.cancellation_text_hint')),
                        ], ['cancellation_fee_cents' => 0, 'cancellation_text' => null]),
                    ], $prices),
                ]),
            ]),
        ]);
    }

    /** @return list<Component> what every event needs */
    private static function general(): array
    {
        return [
            // N4: "Template (optional)" prefills the new event; roles, prices, payment plan and documents are copied
            // when it is created (EventTemplates::fill(), CreateEvent).
            Select::make('template')->label(__('admin.event.template_optional'))->placeholder(__('admin.event.placeholders.template'))->searchable()->columnSpanFull()->dehydrated(false)->live()
                ->options(fn () => EventTemplate::query()->orderBy('title')->pluck('title', 'id')->all())
                ->visible(fn (?Event $record) => $record === null)->helperText(__('admin.event.template_optional_hint'))
                ->afterStateUpdated(fn (Get $get, Set $set, $livewire) => EventTemplates::fill($get, $set, $livewire instanceof CreateRecord ? (array) $livewire->data : [], withValues: true)),
            TextInput::make('title')->label(__('admin.event.title'))->required()->maxLength(200)->columnSpanFull(),
            Select::make('event_series_id')->searchable()->preload()->label(__('admin.event.series'))->placeholder(__('admin.event.placeholders.series'))->relationship('series', 'name')->createOptionForm([
                TextInput::make('name')->label(__('admin.form.name'))->required()->maxLength(200),
            ]),
            // 45B: "Cancelled" only with the action "Cancel the event", which tells the people registered; 88B: back from it only
            // with the action "Take place after all" (audit entry) – a cancelled event shows only "Cancelled" here.
            Select::make('status')->label(__('admin.event.status'))->default('draft')->required()
                ->options(fn (?Event $record) => $record?->status === 'cancelled'
                    ? collect(__('events.event_status'))->only('cancelled')->all()
                    : collect(__('events.event_status'))->except('cancelled')->all())
                ->rule(fn (?Event $record) => function (string $attribute, mixed $value, Closure $fail) use ($record): void {
                    if (Cancellation::statusRefused($record, $value)) {
                        $fail($record?->status === 'cancelled' ? __('events.reinstate_only_by_action') : __('events.cancel_only_by_action'));
                    }
                })
                // G36: one short sentence; the message of the check names the action in full.
                ->helperText(fn (?Event $record) => $record === null ? null : ($record->status === 'cancelled' ? __('admin.event.status_hint_cancelled') : __('admin.event.status_hint'))),
            DateTimePicker::make('starts_at')->label(__('admin.event.starts_at'))->required()->seconds(false)
                ->live(onBlur: true)->afterStateUpdated(function (DateTimePicker $component, ?string $state, mixed $oldRaw, Get $get, Set $set, ?Event $record): void {
                    if ($record === null) {
                        EventTemplates::fill($get, $set, [], withValues: false);
                    }
                    // 41: at once what saving does (Event::closeWithStart()) – the registration closes at the start until another time is entered.
                    if (! self::isTemplate($component) && in_array(self::typed($component, 'registration_closes_at'), [null, '', $oldRaw], true)) {
                        $set('registration_closes_at', $state);
                    }
                }),
            DateTimePicker::make('ends_at')->label(__('admin.event.ends_at'))->required()->seconds(false)->afterOrEqual('starts_at'),
            TextInput::make('location')->label(__('admin.event.location'))->maxLength(200)->columnSpanFull(),
            DateTimePicker::make('registration_opens_at')->label(__('admin.event.opens_at'))->seconds(false)->helperText(__('admin.event.opens_hint')),
            DateTimePicker::make('registration_closes_at')->label(__('admin.event.closes_at'))->seconds(false)->after('registration_opens_at')
                ->live(onBlur: true)->afterStateUpdated(fn (DateTimePicker $component, mixed $rawState, Get $get, Set $set) => blank($rawState) && ! self::isTemplate($component) ? $set('registration_closes_at', $get('starts_at')) : null)
                ->helperText(fn (?string $state, Get $get) => view('filament.events.closes-hint', ['late' => $state !== null && filled($get('starts_at')) && $state > $get('starts_at')])),
            Textarea::make('description')->label(__('admin.event.description'))->rows(3)->autosize()->columnSpanFull(),
            Checkbox::make('public_page')->label(__('admin.event.public_page'))->columnSpanFull()
                ->helperText(fn (?Event $record) => $record !== null && ! $record->is_template && $record->public_page ? new HtmlString('<span style="overflow-wrap:anywhere">'.e(route('public.event', $record->public_id)).'</span>') : __('admin.event.public_page_hint')),
        ];
    }

    /** @return list<Component> "More details": what only some events need */
    private static function details(): array
    {
        return [
            TextInput::make('address')->label(__('admin.event.address'))->maxLength(250),
            TextInput::make('map_url')->label(__('admin.event.map'))->url()->startsWith(['https://'])->maxLength(500),
            TextInput::make('contact_name')->label(__('admin.event.contact'))->maxLength(150),
            TextInput::make('contact_email')->label(__('lists.email'))->email()->maxLength(254),
            TextInput::make('contact_phone')->label(__('lists.phone'))->maxLength(40),
            OrganiserField::make(),
            DateTimePicker::make('announce_at')->label(__('admin.event.announce_at'))->seconds(false)->helperText(__('admin.event.announce_hint')),
            DatePicker::make('answers_until')->label(__('admin.event.answers_until'))->helperText(__('admin.event.answers_until_hint')),
            DatePicker::make('age_reference_date')->label(__('admin.event.age_reference'))->helperText(__('admin.event.age_reference_hint')),
            // S17: only where a form with health data is asked for (what it checks: Forms::periodOver()), or where it is filled in.
            TextInput::make('forms_confirm_days')->label(__('admin.event.forms_confirm_days'))->numeric()->minValue(1)->maxValue(365)->helperText(__('admin.event.forms_confirm_hint'))
                ->visible(fn (mixed $state) => filled($state) || self::healthDataAsked()),
            Checkbox::make('registration_binding')->label(__('admin.event.binding'))->default(true)->helperText(__('admin.event.binding_hint'))->columnSpanFull(),
            FileUpload::make('image_path')->label(__('admin.event.image'))->image()->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])->maxSize(5120)->disk('local')->directory(Event::IMAGE_DIRECTORY)->visibility('private')->columnSpanFull(),
            Repeater::make('documents')->relationship()->hidden(fn (Get $get) => filled($get('template')))->label(__('admin.event.documents'))->columnSpanFull()->columns(['md' => 3])->orderColumn('sort')->defaultItems(0)->addActionLabel(__('admin.event.add_document'))
                ->schema([
                    TextInput::make('title')->label(__('admin.event.title'))->required()->maxLength(150),
                    Select::make('visibility')->label(__('admin.event.visibility'))->options(__('admin.event.visibilities'))->default('participants')->required(),
                    FileUpload::make('path')->label(__('admin.finance.file'))->required()->acceptedFileTypes(['application/pdf', 'image/jpeg', 'image/png'])->maxSize(10240)->disk('local')->directory(EventDocument::DIRECTORY)->visibility('private'),
                ]),
        ];
    }

    private static function roles(): Repeater
    {
        return Repeater::make('roles')->relationship()->hidden(fn (Get $get) => filled($get('template')))->label(__('admin.event.roles'))->hiddenLabel()->columns(['md' => 2])->orderColumn('sort')->defaultItems(0)->addActionLabel(__('admin.event.add_role'))
            ->itemLabel(fn (array $state) => self::roleSummary($state))->truncateItemLabel(false)->collapsible()
            // G8: a saved role is collapsed with its summary ("Child · 20 places · 8–13 years · 420.00 €"); a new one is open.
            ->collapsed(fn (?Schema $item): bool => self::saved($item))
            // A role with registrations stays: they refer to it.
            ->deleteAction(fn (Action $action) => $action->hidden(fn (array $arguments, Repeater $component, ?Event $record): bool => in_array(self::row($component, $arguments)['role_key'] ?? null, self::rolesInUse($record), true)))
            ->schema([
                // Templates (V4): they fill in name, kind and who registers.
                Select::make('template')->label(__('participant_roles.template'))->placeholder(__('admin.event.placeholders.role_template'))->options(fn () => EventRole::offeredTemplates())->dehydrated(false)->live()->columnSpanFull()
                    ->visible(fn (Get $get) => blank($get('id')))->hintIcon('heroicon-m-question-mark-circle', tooltip: __('participant_roles.template_hint'))
                    ->afterStateUpdated(function (?string $state, Get $get, Set $set): void {
                        $template = EventRole::TEMPLATES[(string) $state] ?? null;
                        if ($template === null) {
                            return;
                        }
                        $set('name', EventRole::templateName((string) $state));
                        $set('kind', $template['kind']);
                        $set('registered_by', $template['registered_by']);
                        $set('role_key', self::newRoleKey((string) EventRole::templateName((string) $state), $get));
                    }),
                Hidden::make('id')->dehydrated(false),
                Hidden::make('role_key'),
                TextInput::make('name')->label(__('admin.form.name'))->required()->maxLength(100)->live(onBlur: true)
                    ->rule(static fn (Field $component) => self::uniqueInRepeater($component, 'name', __('participant_roles.name_taken')))
                    ->afterStateUpdated(function (?string $state, Get $get, Set $set): void {
                        if (blank($get('id')) && filled($state)) {
                            $set('role_key', self::newRoleKey($state, $get)); // a new role only: the key of a saved one stays
                        }
                    }),
                Select::make('kind')->label(__('participant_roles.kind'))->options(__('participant_roles.kinds'))->default('participant')->required()->live()
                    ->hintIcon('heroicon-m-question-mark-circle', tooltip: __('participant_roles.kind_hint'))
                    // Who registers goes with the kind, unless something else was chosen.
                    ->afterStateUpdated(fn (?string $state, ?string $old, Get $get, Set $set) => $get('registered_by') === EventRole::usuallyRegisteredBy((string) $old) ? $set('registered_by', EventRole::usuallyRegisteredBy((string) $state)) : null),
                TextInput::make('capacity')->label(__('admin.event.capacity'))->numeric()->minValue(0)->placeholder(__('admin.event.unlimited')),
                Money::input('price_cents', __('admin.finance.price')),
                TextInput::make('min_age')->label(__('admin.event.min_age'))->numeric()->minValue(0)->maxValue(120),
                TextInput::make('max_age')->label(__('admin.event.max_age'))->numeric()->minValue(0)->maxValue(120),
                // Without children and legal guardians (V6) nobody registers for somebody else.
                Select::make('registered_by')->label(__('admin.event.registered_by'))->required()
                    ->options(fn () => Children::used() ? __('admin.event.registered_by_options') : collect(__('admin.event.registered_by_options'))->except('guardian')->all())
                    ->default(fn () => EventRole::usuallyRegisteredBy('participant')),
                Select::make('registration_form_id')->searchable()->label(__('admin.event.registration_form'))->placeholder(__('admin.event.placeholders.form'))->options(fn () => Form::query()->where('kind', 'registration')->get()->mapWithKeys(fn (Form $f) => [$f->id => $f->label()])->all()),
                Checkbox::make('waitlist_first')->label(__('events.waitlist_first'))->helperText(__('events.waitlist_first_hint')),
                TextInput::make('reserve_places')->label(__('admin.event.reserve_places'))->numeric()->minValue(0)->default(0)->dehydrateStateUsing(fn (mixed $state) => (int) self::number($state))
                    ->hintIcon('heroicon-m-question-mark-circle', tooltip: __('admin.event.reserve_hint')),
                // Entered with the prices (memberDiscount(), eventMembership()), stored with the role.
                Money::asCents(Hidden::make('member_discount_cents')),
                Hidden::make('member_discount_percent')->dehydrateStateUsing(fn (mixed $state) => (int) self::number($state)),
                Hidden::make('event_membership_type_id')->dehydrateStateUsing(fn (mixed $state) => self::number($state) > 0 ? (int) self::number($state) : null),
                Money::asCents(Hidden::make('event_membership_fee_cents')),
            ]);
    }

    /** @return list<Component> the payment plan, and prices by age or date */
    private static function plan(): array
    {
        return [
            Repeater::make('installments')->relationship()->hidden(fn (Get $get) => filled($get('template')))->label(__('admin.finance.installments'))->columnSpanFull()->columns(['md' => 2, 'xl' => 4])
                ->orderColumn('sort')->addActionLabel(__('admin.finance.add_installment'))->defaultItems(0)
                ->itemLabel(fn (array $state) => self::installmentSummary($state))->truncateItemLabel(false)->collapsible()->collapsed(fn (?Schema $item): bool => self::saved($item))
                // An instalment that was invoiced stays: its invoices refer to it.
                ->deleteAction(fn (Action $action) => $action->hidden(fn (array $arguments, Repeater $component, ?Event $record): bool => in_array((int) self::number(self::row($component, $arguments)['id'] ?? null), self::invoiced($record), true)))
                ->schema([
                    Hidden::make('id')->dehydrated(false),
                    TextInput::make('label')->label(__('admin.form.name'))->required()->maxLength(200)->rule(static fn (Field $component) => self::uniqueInRepeater($component, 'label', __('admin.finance.installment_name_taken'))),
                    // The fee of a yearly membership only where there are such membership types.
                    Select::make('kind')->label(__('admin.finance.installment_kind'))->default('fixed')->required()->live()
                        ->options(fn (?string $state) => collect(__('finance.installment_kind'))->except($state === 'member' || self::yearlyTypes() !== [] ? [] : ['member'])->all()),
                    Money::input('amount_cents', __('admin.finance.amount'))->visible(fn (Get $get) => $get('kind') === 'fixed'),
                    DatePicker::make('due_date')->label(__('admin.finance.due_date'))
                        ->hintIcon('heroicon-m-question-mark-circle', tooltip: __('admin.finance.due_date_hint')),
                    TextInput::make('due_days')->label(__('admin.finance.due_days'))->numeric()->minValue(0),
                    Select::make('membership_type_id')->searchable()->label(__('admin.finance.membership_type'))->options(fn () => self::yearlyTypes())
                        ->visible(fn (Get $get) => $get('kind') === 'member')->required(fn (Get $get) => $get('kind') === 'member'),
                    Checkbox::make('refundable')->label(__('admin.finance.refundable'))->inline(false)->live(),
                    TextInput::make('refund_until_days')->label(__('admin.finance.refund_until_days'))->numeric()->minValue(0)->visible(fn (Get $get) => (bool) $get('refundable'))
                        ->hintIcon('heroicon-m-question-mark-circle', tooltip: __('admin.finance.refund_until_hint')),
                    Checkbox::make('confirms_place')->label(__('admin.finance.confirms_place'))->inline(false),
                    Select::make('paid_add_group_id')->searchable()->label(__('admin.finance.paid_add_group'))->placeholder(__('admin.event.placeholders.group'))->options(fn () => GroupTree::options(fn (Builder $q) => $q->where('kind', 'manual')->whereDoesntHave('roleAssignments'))), // never a group with roles (V17)
                    Select::make('paid_remove_group_id')->searchable()->label(__('admin.finance.paid_remove_group'))->placeholder(__('admin.event.placeholders.group'))->options(fn () => GroupTree::options(fn (Builder $q) => $q->where('kind', 'manual'))),
                    Checkbox::make('discounts_apply')->label(__('admin.finance.discounts_apply'))->default(true)->inline(false)
                        ->hintIcon('heroicon-m-question-mark-circle', tooltip: __('admin.finance.discounts_apply_hint')),
                    AccountingFields::revenueAccount(__('accounting.fields.installment_revenue_hint')),
                    AccountingFields::costCenter(__('accounting.fields.installment_cost_center_hint')),
                ]),
            // Nothing to remind of without an instalment.
            TagsInput::make('reminder_days_before')->label(__('admin.finance.reminder_days'))->placeholder('3')->visible(fn (Get $get) => (array) $get('installments') !== [])
                ->helperText(__('admin.finance.reminder_days_hint'))
                ->dehydrateStateUsing(fn (?array $state) => filled($state) ? array_values(array_map(fn (mixed $days): int => (int) self::number($days), $state)) : null),
            Repeater::make('prices')->relationship()->hidden(fn (Get $get) => filled($get('template')))->label(__('admin.finance.prices'))->columnSpanFull()->columns(['md' => 3, '2xl' => 6])
                ->orderColumn('sort')->addActionLabel(__('admin.finance.add_price'))->defaultItems(0)->helperText(__('admin.finance.prices_hint'))
                ->schema([
                    Select::make('role_key')->label(__('admin.event.role'))->options(fn (Get $get) => self::formRoles($get))->required(),
                    TextInput::make('min_age')->label(__('admin.event.min_age'))->numeric()->minValue(0)->maxValue(120),
                    TextInput::make('max_age')->label(__('admin.event.max_age'))->numeric()->minValue(0)->maxValue(120),
                    DatePicker::make('from_date')->label(__('admin.finance.from_date')),
                    DatePicker::make('until_date')->label(__('admin.finance.until_date')),
                    Money::input('price_cents', __('admin.finance.price'))->required(),
                ]),
        ];
    }

    /**
     * V5: the member discount is stored with each role, as an amount or a percentage. It is entered here for all roles together: these fields have
     * the state of the hidden ones of the roles(), which store it, and belong to who may change the roles.
     */
    private static function memberDiscount(): FormFunction
    {
        $fields = fn (string $key, string $name): Fieldset => Fieldset::make($name)->statePath('roles.'.$key)->columns(['md' => 2])->schema([
            Money::typed('member_discount_cents', __('event_memberships.member_discount_cents'))->dehydrated(false)
                ->rule(fn (Get $get) => function (string $attribute, mixed $value, Closure $fail) use ($get): void {
                    if (self::number($value) > 0 && self::number($get('member_discount_percent')) > 0) {
                        $fail((string) __('event_memberships.member_discount_one'));
                    }
                }),
            TextInput::make('member_discount_percent')->label(__('event_memberships.member_discount_percent'))->numeric()->integer()->minValue(0)->maxValue(100)->suffix('%')->dehydrated(false),
        ]);

        return new FormFunction('member_discount', __('event_memberships.member_discount'), [
            Text::make(__('event_memberships.member_discount_help'))->columnSpanFull(),
            Group::make(fn (Get $get) => collect(self::formRows($get('roles')))->map(fn (array $role, int|string $key) => $fields((string) $key, self::text($role['name'] ?? __('admin.event.role'))))->values()->all())->columnSpanFull(),
        ],
            available: fn (callable $get): bool => self::formRows($get('roles')) !== [] && self::membershipTypes() !== [],
            filled: fn (callable $get): bool => collect(self::formRows($get('roles')))->contains(fn (array $role) => self::number($role['member_discount_cents'] ?? null) > 0 || self::number($role['member_discount_percent'] ?? null) > 0),
            clear: function (callable $get, callable $set): void {
                foreach (array_keys(self::formRows($get('roles'))) as $key) {
                    $set("roles.{$key}.member_discount_cents", null);
                    $set("roles.{$key}.member_discount_percent", null);
                }
            },
            mayEdit: fn (?Event $record): bool => self::mayEdit($record)); // as the roles: who may change the prices only sees it
    }

    /**
     * Who is no member on the first day becomes one for the duration of the event: per role the membership type and what it costs, for the event
     * whether that is part of the price. Stored like the member discount – the type and the fee with each role.
     */
    private static function eventMembership(): FormFunction
    {
        $fields = fn (string $key, string $name): Fieldset => Fieldset::make($name)->statePath('roles.'.$key)->columns(['md' => 2])->schema([
            Select::make('event_membership_type_id')->label(__('admin.finance.membership_type'))->placeholder(__('admin.event.placeholders.membership'))->options(fn () => self::membershipTypes())
                ->live()->dehydrated(false),
            Money::typed('event_membership_fee_cents', __('event_memberships.fee'))->dehydrated(false)->visible(fn (Get $get) => filled($get('event_membership_type_id'))),
        ]);

        return new FormFunction('event_membership', __('event_memberships.title'), [
            Text::make(__('event_memberships.role_type_help'))->columnSpanFull(),
            Group::make(fn (Get $get) => collect(self::formRows($get('roles')))->map(fn (array $role, int|string $key) => $fields((string) $key, self::text($role['name'] ?? __('admin.event.role'))))->values()->all())->columnSpanFull(),
            Select::make('membership_fee')->label(__('event_memberships.fee_mode'))->options(__('event_memberships.fee_modes'))->required()->selectablePlaceholder(false)
                ->helperText(__('event_memberships.fee_mode_hint'))->columnSpanFull(),
        ], ['membership_fee' => 'included'], ['membership_fee' => 'included'],
            available: fn (callable $get): bool => self::formRows($get('roles')) !== [] && self::membershipTypes() !== [],
            filled: fn (callable $get): bool => collect(self::formRows($get('roles')))->contains(fn (array $role) => filled($role['event_membership_type_id'] ?? null)),
            clear: function (callable $get, callable $set): void {
                foreach (array_keys(self::formRows($get('roles'))) as $key) {
                    $set("roles.{$key}.event_membership_type_id", null);
                    $set("roles.{$key}.event_membership_fee_cents", null);
                }
            },
            mayEdit: fn (?Event $record): bool => self::mayEdit($record)); // as the roles: who may change the prices only sees it
    }

    // What the form asks the database to know what it shows: the closures run for every field again and again, the answer is the same for the whole
    // request (once()).

    /** @return array<int, string> the membership types with a fee per year */
    private static function yearlyTypes(): array
    {
        return once(fn (): array => MembershipType::query()->where('fee_interval', 'year')->orderBy('sort')->get()->mapWithKeys(fn (MembershipType $t) => [$t->id => $t->label()])->all());
    }

    /** @return array<int, string> every membership type: without one nobody is a member, and nothing about members is offered */
    private static function membershipTypes(): array
    {
        return once(fn (): array => MembershipType::query()->orderBy('sort')->orderBy('id')->get()->mapWithKeys(fn (MembershipType $t) => [$t->id => $t->label()])->all());
    }

    /** Whether a form with health data is asked for for events. */
    private static function healthDataAsked(): bool
    {
        return once(fn (): bool => Form::withSetting('health_data')->where('track_missing', true)->exists());
    }

    /** @return list<string> the roles somebody is or was registered in: they cannot be removed */
    private static function rolesInUse(?Event $event): array
    {
        $id = $event?->exists === true ? $event->id : null;

        return $id === null ? [] : once(fn (): array => array_values(Participation::query()->where('event_id', $id)->distinct()->pluck('role_key')->map(fn (mixed $key): string => self::text($key))->all()));
    }

    /** @return list<int> the instalments that have invoices: they cannot be removed either */
    private static function invoiced(?Event $event): array
    {
        $id = $event?->exists === true ? $event->id : null;

        return $id === null ? [] : once(fn (): array => array_values(Invoice::query()->whereIn('installment_id', EventInstallment::query()->select('id')->where('event_id', $id))->distinct()->pluck('installment_id')->map(fn (mixed $i): int => (int) self::number($i))->all()));
    }

    /** Whether the row of a repeater is stored already: then it is collapsed with its summary. */
    private static function saved(?Schema $item): bool
    {
        return $item !== null && filled(((array) $item->getRawState())['id'] ?? null);
    }

    private static function isTemplate(Field $field): bool
    {
        return $field->getModel() === EventTemplate::class;
    }

    /** What is in another field next to this one as it was typed: a date may still be a text that is none. */
    private static function typed(Field $field, string $name): mixed
    {
        return data_get($field->getLivewire(), $field->resolveRelativeStatePath($name));
    }

    private static function text(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }

    private static function number(mixed $value): float
    {
        return is_numeric($value) ? (float) $value : 0.0;
    }

    /** @return array<array-key, array<array-key, mixed>> the rows of a repeater by their key in the form */
    private static function formRows(mixed $state): array
    {
        return is_array($state) ? array_filter($state, is_array(...)) : [];
    }

    /**
     * @param  array<array-key, mixed>  $arguments  of the action of a row
     * @return array<array-key, mixed> the row as it is in the form
     */
    private static function row(Repeater $repeater, array $arguments): array
    {
        $key = $arguments['item'] ?? null;

        return is_string($key) ? $repeater->getRawItemState($key) : [];
    }

    /**
     * Two roles of an event (V4) and two instalments of its payment plan (B8) never have the same name, regardless of upper and lower case.
     */
    private static function uniqueInRepeater(Field $component, string $field, string $message): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($component, $field, $message): void {
            $repeater = $component->getParentRepeater();
            if ($repeater === null || ! is_string($value) || trim($value) === '') {
                return;
            }
            $item = (string) str($component->getStatePath())->after($repeater->getStatePath().'.')->before('.');
            foreach (self::formRows($repeater->getRawState()) as $key => $row) {
                if ((string) $key !== $item && Records::normalise(self::text($row[$field] ?? null)) === Records::normalise($value)) {
                    $fail($message);

                    return;
                }
            }
        };
    }

    /**
     * G8: the label of a role in the form – its name and what matters at a glance: places, ages and price.
     *
     * @param  array<array-key, mixed>  $state  the role as it would be saved: the price in cents
     */
    public static function roleSummary(array $state): ?string
    {
        $name = trim(self::text($state['name'] ?? null));
        if ($name === '') {
            return null;
        }
        $parts = [$name];
        if (is_numeric($state['capacity'] ?? null)) {
            $parts[] = trans_choice('admin.event.role_places', (int) $state['capacity'], ['count' => (int) $state['capacity']]);
        }
        $min = is_numeric($state['min_age'] ?? null) ? (int) $state['min_age'] : null;
        $max = is_numeric($state['max_age'] ?? null) ? (int) $state['max_age'] : null;
        if ($min !== null || $max !== null) {
            $parts[] = __('admin.event.role_ages', ['min' => $min ?? 0, 'max' => $max ?? '…']);
        }
        $price = $state['price_cents'] ?? null;
        if (is_numeric($price) && (float) $price > 0) {
            $parts[] = Invoice::money((int) $price);
        }

        return implode(' · ', $parts);
    }

    /**
     * The label of an instalment in the form: its name, the amount and when it is due.
     *
     * @param  array<array-key, mixed>  $state  the instalment as it would be saved: the amount in cents
     */
    public static function installmentSummary(array $state): ?string
    {
        $name = trim(self::text($state['label'] ?? null));
        if ($name === '') {
            return null;
        }
        $due = self::text($state['due_date'] ?? null);
        $days = $state['due_days'] ?? null;
        $parts = [$name, match ($state['kind'] ?? null) {
            'fixed' => Currency::format((int) self::number($state['amount_cents'] ?? null)),
            'rest' => __('admin.finance.rest'),
            default => null,
        }, match (true) {
            $due !== '' => __('admin.finance.due_on', ['date' => Carbon::parse($due)->isoFormat('L')]),
            is_numeric($days) => trans_choice('admin.finance.due_in', (int) $days, ['count' => (int) $days]),
            default => null,
        }];

        return implode(' · ', array_filter($parts, is_string(...)));
    }

    /** The key of a new role in the form: never one that another role of the form has. */
    private static function newRoleKey(string $name, Get $get): string
    {
        $keys = array_map(fn (array $row): string => self::text($row['role_key'] ?? null), array_values(self::formRows($get('../../roles'))));

        return EventRole::keyFor($name, null, array_values(array_diff($keys, ['', self::text($get('role_key'))])));
    }

    /**
     * The roles of the form for the prices: key => name, also of roles not saved yet.
     *
     * @return array<string, string>
     */
    private static function formRoles(Get $get): array
    {
        $roles = [];
        foreach (self::formRows($get('../../roles')) as $row) {
            $key = self::text($row['role_key'] ?? null);
            if ($key !== '') {
                $name = self::text($row['name'] ?? null);
                $roles[$key] = $name !== '' ? $name : $key;
            }
        }

        return $roles;
    }

    private static function mayEdit(?Event $event): bool
    {
        return $event?->exists === true ? Permissions::currentEvent($event->id, 'edit') : Permissions::currentCreatesEvents();
    }
}
