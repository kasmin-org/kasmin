<?php

namespace App\Filament\Resources\Events\Schemas;

use App\Filament\Support\AccountingFields;
use App\Filament\Support\Money;
use App\Filament\Support\OrganiserField;
use App\Models\Event;
use App\Models\EventDocument;
use App\Models\EventRole;
use App\Models\EventTemplate;
use App\Models\Form;
use App\Models\Group;
use App\Models\Invoice;
use App\Models\MembershipType;
use App\Support\Auth\Permissions;
use App\Support\Events\Bus;
use App\Support\Events\Cancellation;
use App\Support\Events\EventTemplates;
use App\Support\Events\Waitlist;
use App\Support\People\Children;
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
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Support\HtmlString;

class EventForm
{
    public static function configure(Schema $schema): Schema
    {
        // G8: the form in tabs – general, roles and places, prices and instalments, registration rounds; the registrations
        // have their own page (G26). The open tab stays in the address (?tab=…), Filament opens the tab of the first error.
        return $schema->components([
            Tabs::make(__('admin.event.singular'))->key('event-tabs', isInheritable: false)->columnSpanFull()->persistTabInQueryString()->tabs([
                Tab::make(__('admin.event.tabs.general'))->key('general', isInheritable: false)->icon('heroicon-o-information-circle')->schema([
                    Section::make(__('admin.event.singular'))->disabled(fn (?Event $record) => ! self::mayEdit($record))->columnSpanFull()->columns(['md' => 2])->schema([
                        // N4: "Template (optional)" prefills the new event; roles, prices, payment plan, rounds and documents are copied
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
                        OrganiserField::make(),
                        DateTimePicker::make('starts_at')->label(__('admin.event.starts_at'))->required()->seconds(false)
                            ->live(onBlur: true)->afterStateUpdated(fn (Get $get, Set $set, ?Event $record) => $record === null ? EventTemplates::fill($get, $set, [], withValues: false) : null),
                        DateTimePicker::make('ends_at')->label(__('admin.event.ends_at'))->required()->seconds(false)->afterOrEqual('starts_at'),
                        TextInput::make('location')->label(__('admin.event.location'))->maxLength(200),
                        TextInput::make('meeting_point')->label(__('admin.event.meeting_point'))->maxLength(200),
                        DateTimePicker::make('registration_opens_at')->label(__('admin.event.opens_at'))->seconds(false),
                        DateTimePicker::make('registration_closes_at')->label(__('admin.event.closes_at'))->seconds(false)->after('registration_opens_at'),
                        Checkbox::make('public_page')->label(__('admin.event.public_page'))->inline(false)
                            ->helperText(fn (?Event $record) => $record !== null && ! $record->is_template && $record->public_page ? new HtmlString('<span style="overflow-wrap:anywhere">'.e(route('public.event', $record->public_id)).'</span>') : null),
                        FileUpload::make('image_path')->label(__('admin.event.image'))->image()->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])->maxSize(5120)->disk('local')->directory(Event::IMAGE_DIRECTORY)->visibility('private'),
                        Repeater::make('documents')->relationship()->hidden(fn (Get $get) => filled($get('template')))->label(__('admin.event.documents'))->columnSpanFull()->columns(['md' => 3])->orderColumn('sort')->defaultItems(0)->addActionLabel(__('admin.event.add_document'))
                            ->schema([
                                TextInput::make('title')->label(__('admin.event.title'))->required()->maxLength(150),
                                Select::make('visibility')->label(__('admin.event.visibility'))->options(__('admin.event.visibilities'))->default('participants')->required(),
                                FileUpload::make('path')->label(__('admin.finance.file'))->required()->acceptedFileTypes(['application/pdf', 'image/jpeg', 'image/png'])->maxSize(10240)->disk('local')->directory(EventDocument::DIRECTORY)->visibility('private'),
                            ]),
                        Textarea::make('description')->label(__('admin.event.description'))->columnSpanFull(),
                    ]),
                    // G8: what is needed rarely, collapsed – the title, dates and registration stay at the top.
                    Section::make(__('admin.event.more_details'))->disabled(fn (?Event $record) => ! self::mayEdit($record))->collapsible()->collapsed()->columnSpanFull()->columns(['md' => 2])
                        ->description(__('admin.event.more_details_hint'))->schema([
                            Checkbox::make('registration_binding')->label(__('admin.event.binding'))->default(true)
                                ->hintIcon('heroicon-m-question-mark-circle', tooltip: __('admin.event.binding_hint')),
                            DatePicker::make('age_reference_date')->label(__('admin.event.age_reference'))
                                ->hintIcon('heroicon-m-question-mark-circle', tooltip: __('admin.event.age_reference_hint')),
                            TextInput::make('address')->label(__('admin.event.address'))->maxLength(250),
                            TextInput::make('map_url')->label(__('admin.event.map'))->url()->startsWith(['https://'])->maxLength(500),
                            TextInput::make('return_point')->label(__('admin.event.return_point'))->maxLength(200),
                            TextInput::make('contact_name')->label(__('admin.event.contact'))->maxLength(150),
                            TextInput::make('contact_email')->label(__('lists.email'))->email()->maxLength(254),
                            TextInput::make('contact_phone')->label(__('lists.phone'))->maxLength(40),
                            DateTimePicker::make('announce_at')->label(__('admin.event.announce_at'))->seconds(false)->hintIcon('heroicon-m-question-mark-circle', tooltip: __('admin.event.dates_hint')),
                            DatePicker::make('answers_until')->label(__('admin.event.answers_until'))->hintIcon('heroicon-m-question-mark-circle', tooltip: __('admin.event.answers_until_hint')),
                            DatePicker::make('reserve_reminder_on')->label(__('events.reserve_reminder_on'))->hintIcon('heroicon-m-question-mark-circle', tooltip: __('events.reserve_reminder_hint')),
                            Checkbox::make('reserve_auto_release')->label(__('events.reserve_auto_release'))->inline(false),
                            TextInput::make('safety_confirm_days')->label(__('admin.event.safety_confirm_days'))->numeric()->minValue(1)->maxValue(365)->hintIcon('heroicon-m-question-mark-circle', tooltip: __('admin.event.safety_confirm_hint')),
                        ]),
                    Section::make(__('events.bus.title'))->disabled(fn (?Event $record) => ! self::mayEdit($record))->columnSpanFull()->columns(2)
                        ->description(fn (?Event $record) => $record !== null ? Bus::summary($record) : null)->schema([
                            Checkbox::make('bus_booked')->label(__('events.bus.booked'))->inline(false)->live()->helperText(__('events.bus.booked_hint')),
                            TextInput::make('bus_seats')->label(__('events.bus.seats'))->numeric()->minValue(1)->maxValue(1000)->visible(fn ($get) => (bool) $get('bus_booked'))->required(fn ($get) => (bool) $get('bus_booked'))
                                ->helperText(__('events.bus.seats_hint')),
                        ]),
                ]),
                Tab::make(__('admin.event.tabs.roles'))->key('roles', isInheritable: false)->icon('heroicon-o-user-group')->schema([
                    Section::make(__('admin.event.roles'))->disabled(fn (?Event $record) => ! self::mayEdit($record))->columnSpanFull()->description(__('participant_roles.roles_hint'))->schema([
                        Repeater::make('roles')->relationship()->hidden(fn (Get $get) => filled($get('template')))->label(__('admin.event.roles'))->hiddenLabel()->columns(['md' => 3])->orderColumn('sort')->defaultItems(1)->addActionLabel(__('admin.event.add_role'))
                            ->itemLabel(fn (array $state) => self::roleSummary($state))->collapsible()
                            // G8: a saved role is collapsed with its summary ("Child · 20 places · 8–13 years · 420.00 €"); a new one is open.
                            ->collapsed(fn (?Schema $item): bool => $item !== null && filled(((array) $item->getRawState())['id'] ?? null))
                            // A role with registrations stays: they refer to it.
                            ->deleteAction(fn (Action $action) => $action->hidden(fn (array $arguments, Repeater $component, ?Event $record): bool => self::roleInUse($record, $component->getRawItemState($arguments['item'])['role_key'] ?? null)))
                            ->schema([
                                // Templates (V4): they fill in name, kind and who registers.
                                Select::make('template')->label(__('participant_roles.template'))->placeholder(__('admin.event.placeholders.role_template'))->options(fn () => EventRole::offeredTemplates())->dehydrated(false)->live()
                                    ->visible(fn ($get) => blank($get('id')))->hintIcon('heroicon-m-question-mark-circle', tooltip: __('participant_roles.template_hint'))
                                    ->afterStateUpdated(function ($state, $get, $set) {
                                        $template = EventRole::TEMPLATES[(string) $state] ?? null;
                                        if ($template === null) {
                                            return;
                                        }
                                        $set('name', EventRole::templateName((string) $state));
                                        $set('kind', $template['kind']);
                                        $set('registered_by', $template['registered_by']);
                                        $set('counts_as_sibling', $template['counts_as_sibling']);
                                        $set('role_key', self::newRoleKey((string) EventRole::templateName((string) $state), $get));
                                    }),
                                Hidden::make('id')->dehydrated(false),
                                Hidden::make('role_key'),
                                TextInput::make('name')->label(__('admin.form.name'))->required()->maxLength(100)->live(onBlur: true)
                                    ->rule(static fn (Field $component) => self::uniqueInRepeater($component, 'name', __('participant_roles.name_taken')))
                                    ->afterStateUpdated(function ($state, $get, $set) {
                                        if (blank($get('id')) && filled($state)) {
                                            $set('role_key', self::newRoleKey((string) $state, $get)); // a new role only: the key of a saved one stays
                                        }
                                    }),
                                Select::make('kind')->label(__('participant_roles.kind'))->options(__('participant_roles.kinds'))->default('participant')->required()->live()
                                    ->hintIcon('heroicon-m-question-mark-circle', tooltip: __('participant_roles.kind_hint'))
                                    // Who registers goes with the kind, unless something else was chosen.
                                    ->afterStateUpdated(fn ($state, $old, $get, $set) => $get('registered_by') === EventRole::usuallyRegisteredBy((string) $old) ? $set('registered_by', EventRole::usuallyRegisteredBy((string) $state)) : null),
                                TextInput::make('capacity')->label(__('admin.event.capacity'))->numeric()->minValue(0),
                                TextInput::make('reserve_places')->label(__('admin.event.reserve_places'))->numeric()->minValue(0)->default(0)->dehydrateStateUsing(fn ($state) => (int) $state)
                                    ->hintIcon('heroicon-m-question-mark-circle', tooltip: __('admin.event.reserve_hint')),
                                Checkbox::make('waitlist_first')->label(__('events.waitlist_first'))->inline(false)
                                    ->hintIcon('heroicon-m-question-mark-circle', tooltip: __('events.waitlist_first_hint')),
                                TextInput::make('min_age')->label(__('admin.event.min_age'))->numeric()->minValue(0)->maxValue(120),
                                TextInput::make('max_age')->label(__('admin.event.max_age'))->numeric()->minValue(0)->maxValue(120),
                                // Without children and legal guardians (V6) nobody registers for somebody else.
                                Select::make('registered_by')->label(__('admin.event.registered_by'))->required()
                                    ->options(fn () => Children::used() ? __('admin.event.registered_by_options') : collect(__('admin.event.registered_by_options'))->except('guardian')->all())
                                    ->default(fn () => EventRole::usuallyRegisteredBy('participant')),
                                Money::input('price_cents', __('admin.finance.price')),
                                Money::input('role_discount_cents', __('admin.finance.role_discount'))
                                    ->hintIcon('heroicon-m-question-mark-circle', tooltip: __('admin.finance.role_discount_hint')),
                                // V5: member discount as an amount or a percentage, not both.
                                Money::input('member_discount_cents', __('event_memberships.member_discount_cents'))->hintIcon('heroicon-m-question-mark-circle', tooltip: __('event_memberships.member_discount_help'))
                                    ->rule(fn ($get) => function (string $attribute, mixed $value, Closure $fail) use ($get): void {
                                        if ((float) $value > 0 && (int) $get('member_discount_percent') > 0) {
                                            $fail((string) __('event_memberships.member_discount_one'));
                                        }
                                    }),
                                TextInput::make('member_discount_percent')->label(__('event_memberships.member_discount_percent'))->numeric()->integer()->minValue(0)->maxValue(100)->default(0)->suffix('%')
                                    ->dehydrateStateUsing(fn ($state) => (int) $state),
                                Checkbox::make('counts_as_sibling')->label(__('admin.finance.counts_as_sibling'))->default(true)->inline(false)->visible(fn () => Children::used())
                                    ->hintIcon('heroicon-m-question-mark-circle', tooltip: __('admin.finance.counts_as_sibling_hint')),
                                Select::make('waitlist_order')->label(__('events.waitlist_order'))->placeholder(__('admin.event.placeholders.waitlist_order'))->multiple()->reorderable()->options(collect(__('events.waitlist_criteria'))->only(Waitlist::CRITERIA)->all())->columnSpanFull()
                                    ->hintIcon('heroicon-m-question-mark-circle', tooltip: __('events.waitlist_order_hint')),
                                Select::make('registration_form_id')->searchable()->label(__('admin.event.registration_form'))->placeholder(__('admin.event.placeholders.form'))->options(fn () => Form::query()->where('kind', 'registration')->get()->mapWithKeys(fn (Form $f) => [$f->id => $f->label()])->all())
                                    ->columnSpanFull(),
                                // V3: who is no member at the start becomes a member of this type for the duration.
                                Select::make('event_membership_type_id')->searchable()->label(__('event_memberships.role_type'))->placeholder(__('admin.event.placeholders.membership'))->columnSpanFull()
                                    ->options(fn () => MembershipType::query()->where('validity', 'event')->orderBy('sort')->get()->mapWithKeys(fn (MembershipType $t) => [$t->id => $t->label()])->all())
                                    ->hintIcon('heroicon-m-question-mark-circle', tooltip: __('event_memberships.role_type_help')),
                            ]),
                    ]),
                ]),
                Tab::make(__('admin.event.tabs.prices'))->key('prices', isInheritable: false)->icon('heroicon-o-banknotes')->schema([
                    Section::make(__('admin.finance.pricing'))->disabled(fn (?Event $record) => ! self::mayEdit($record) && ! Permissions::current('finance', 'edit'))->columnSpanFull()->columns(['md' => 3])->schema([
                        Select::make('sibling_mode')->label(__('admin.finance.sibling_mode'))->options(__('finance.sibling_mode'))->default('none')->required()->live()->columnSpan(2)->visible(fn () => Children::used()),
                        Select::make('sibling_order')->label(__('admin.finance.sibling_order'))->options(__('finance.sibling_order'))->default('oldest')->required()->visible(fn () => Children::used()),
                        Money::input('sibling_amount_cents', __('admin.finance.sibling_amount'))->visible(fn () => Children::used())
                            ->hintIcon('heroicon-m-question-mark-circle', tooltip: __('admin.finance.sibling_amount_hint')),
                        TextInput::make('sibling_cap_position')->label(__('admin.finance.sibling_cap'))->numeric()->minValue(2)
                            ->hintIcon('heroicon-m-question-mark-circle', tooltip: __('admin.finance.sibling_cap_hint'))
                            ->visible(fn ($get) => Children::used() && $get('sibling_mode') === 'staggered'),
                        TextInput::make('sibling_min_children')->label(__('admin.finance.sibling_min'))->numeric()->minValue(2)->default(2)->dehydrateStateUsing(fn ($state) => max(2, (int) $state))
                            ->visible(fn ($get) => Children::used() && $get('sibling_mode') === 'all'),
                        TagsInput::make('reminder_days_before')->label(__('admin.finance.reminder_days'))->placeholder('3')
                            ->hintIcon('heroicon-m-question-mark-circle', tooltip: __('admin.finance.reminder_days_hint'))
                            ->dehydrateStateUsing(fn ($state) => is_array($state) && $state !== [] ? array_values(array_map(intval(...), $state)) : null),
                        Select::make('membership_fee')->label(__('event_memberships.fee_mode'))->options(__('event_memberships.fee_modes'))->default('included')->required()
                            ->hintIcon('heroicon-m-question-mark-circle', tooltip: __('event_memberships.fee_mode_hint')),
                        Money::input('cancellation_fee_cents', __('admin.finance.cancellation_fee'))->hintIcon('heroicon-m-question-mark-circle', tooltip: __('admin.finance.cancellation_fee_hint')),
                        Textarea::make('cancellation_text')->label(__('admin.finance.cancellation_text'))->rows(2),
                        Repeater::make('prices')->relationship()->hidden(fn (Get $get) => filled($get('template')))->label(__('admin.finance.prices'))->columnSpanFull()->columns(['md' => 3, 'xl' => 6])
                            ->orderColumn('sort')->addActionLabel(__('admin.finance.add_price'))->defaultItems(0)->helperText(__('admin.finance.prices_hint'))
                            ->schema([
                                Select::make('role_key')->label(__('admin.event.role'))->options(fn ($get) => self::formRoles($get))->required(),
                                TextInput::make('min_age')->label(__('admin.event.min_age'))->numeric()->minValue(0)->maxValue(120),
                                TextInput::make('max_age')->label(__('admin.event.max_age'))->numeric()->minValue(0)->maxValue(120),
                                DatePicker::make('from_date')->label(__('admin.finance.from_date')),
                                DatePicker::make('until_date')->label(__('admin.finance.until_date')),
                                Money::input('price_cents', __('admin.finance.price'))->required(),
                            ]),
                        Repeater::make('installments')->relationship()->hidden(fn (Get $get) => filled($get('template')))->label(__('admin.finance.installments'))->columnSpanFull()->columns(['md' => 2, 'xl' => 4])
                            ->orderColumn('sort')->addActionLabel(__('admin.finance.add_installment'))->defaultItems(0)
                            // An instalment that was invoiced stays: its invoices refer to it.
                            ->deleteAction(fn (Action $action) => $action->hidden(fn (array $arguments, Repeater $component): bool => self::invoiced($component->getRawItemState($arguments['item'])['id'] ?? null)))
                            ->schema([
                                TextInput::make('label')->label(__('admin.form.name'))->required()->maxLength(200)->rule(static fn (Field $component) => self::uniqueInPlan($component)),
                                Select::make('kind')->label(__('admin.finance.installment_kind'))->options(__('finance.installment_kind'))->default('fixed')->required()->live(),
                                Money::input('amount_cents', __('admin.finance.amount'))->visible(fn ($get) => $get('kind') === 'fixed'),
                                DatePicker::make('due_date')->label(__('admin.finance.due_date'))
                                    ->hintIcon('heroicon-m-question-mark-circle', tooltip: __('admin.finance.due_date_hint')),
                                TextInput::make('due_days')->label(__('admin.finance.due_days'))->numeric()->minValue(0),
                                Select::make('membership_type_id')->searchable()->label(__('admin.finance.membership_type'))->options(fn () => MembershipType::query()->where('validity', 'year')->where('fee_interval', 'year')->orderBy('sort')->get()->mapWithKeys(fn (MembershipType $t) => [$t->id => $t->label()])->all())
                                    ->visible(fn ($get) => $get('kind') === 'member')->required(fn ($get) => $get('kind') === 'member'),
                                Checkbox::make('refundable')->label(__('admin.finance.refundable'))->inline(false)->live(),
                                TextInput::make('refund_until_days')->label(__('admin.finance.refund_until_days'))->numeric()->minValue(0)->visible(fn ($get) => (bool) $get('refundable'))
                                    ->hintIcon('heroicon-m-question-mark-circle', tooltip: __('admin.finance.refund_until_hint')),
                                Checkbox::make('confirms_place')->label(__('admin.finance.confirms_place'))->inline(false),
                                Select::make('paid_add_group_id')->searchable()->label(__('admin.finance.paid_add_group'))->placeholder(__('admin.event.placeholders.group'))->options(fn () => Group::query()->where('kind', 'manual')->whereDoesntHave('roleAssignments')->orderBy('name')->pluck('name', 'id')->all()), // never a group with roles (V17)
                                Select::make('paid_remove_group_id')->searchable()->label(__('admin.finance.paid_remove_group'))->placeholder(__('admin.event.placeholders.group'))->options(fn () => Group::query()->where('kind', 'manual')->orderBy('name')->pluck('name', 'id')->all()),
                                Checkbox::make('discounts_apply')->label(__('admin.finance.discounts_apply'))->default(true)->inline(false)
                                    ->hintIcon('heroicon-m-question-mark-circle', tooltip: __('admin.finance.discounts_apply_hint')),
                                AccountingFields::revenueAccount(__('accounting.fields.installment_revenue_hint')),
                                AccountingFields::costCenter(__('accounting.fields.installment_cost_center_hint')),
                            ]),
                    ]),
                ]),
                Tab::make(__('admin.event.tabs.rounds'))->key('rounds', isInheritable: false)->icon('heroicon-o-calendar')->schema([
                    Section::make(__('admin.event.rounds'))->disabled(fn (?Event $record) => ! self::mayEdit($record))->columnSpanFull()->description(__('admin.event.rounds_hint'))->schema([
                        Repeater::make('rounds')->relationship()->hidden(fn (Get $get) => filled($get('template')))->label(__('admin.event.rounds'))->hiddenLabel()->columns(['md' => 3])->orderColumn('sort')->defaultItems(0)->addActionLabel(__('admin.event.add_round'))
                            ->schema([
                                Select::make('role_key')->label(__('admin.event.role'))->options(fn ($get) => self::formRoles($get))->required(),
                                Select::make('kind')->label(__('admin.event.round_kind'))->options(__('admin.event.round_kinds'))->required()->live(),
                                Select::make('mode')->label(__('admin.event.round_mode'))->options(__('admin.event.round_modes'))->default('accept')->required()->visible($offers = fn ($get) => in_array($get('kind'), ['returning', 'selection'], true)),
                                DateTimePicker::make('opens_at')->label(__('public.opens_at'))->seconds(false)->required(),
                                DateTimePicker::make('closes_at')->label(__('public.closes_at'))->seconds(false)->after('opens_at')->required($offers),
                                TextInput::make('min_events')->label(__('admin.event.round_min_events'))->numeric()->minValue(0)->maxValue(20)->default(0)->visible(fn ($get) => $get('kind') === 'selection')->dehydrateStateUsing(fn ($state) => (int) $state),
                                Select::make('group_id')->searchable()->label(__('admin.event.round_group'))->placeholder(__('admin.event.placeholders.group'))->options(fn () => Group::query()->orderBy('name')->pluck('name', 'id')->all())->visible($offers),
                            ]),
                    ]),
                ]),
            ]),
        ]);
    }

    /**
     * Two instalments of a payment plan never have the same name (B8), regardless of upper and lower case.
     */
    private static function uniqueInPlan(Field $component): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($component): void {
            $repeater = $component->getParentRepeater();
            if ($repeater === null || ! is_string($value) || trim($value) === '') {
                return;
            }
            $item = (string) str($component->getStatePath())->after($repeater->getStatePath().'.')->before('.');
            foreach ((array) $repeater->getRawState() as $key => $row) {
                if ((string) $key !== $item && is_array($row) && Records::normalise((string) ($row['label'] ?? '')) === Records::normalise($value)) {
                    $fail((string) __('admin.finance.installment_name_taken'));

                    return;
                }
            }
        };
    }

    /**
     * Two roles of an event never have the same name (V4), regardless of upper and lower case.
     */
    private static function uniqueInRepeater(Field $component, string $field, string $message): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($component, $field, $message): void {
            $repeater = $component->getParentRepeater();
            if ($repeater === null || ! is_string($value) || trim($value) === '') {
                return;
            }
            $item = (string) str($component->getStatePath())->after($repeater->getStatePath().'.')->before('.');
            foreach ((array) $repeater->getRawState() as $key => $row) {
                if ((string) $key !== $item && is_array($row) && Records::normalise((string) ($row[$field] ?? '')) === Records::normalise($value)) {
                    $fail($message);

                    return;
                }
            }
        };
    }

    /**
     * G8: the label of a role in the form – its name and what matters at a glance: places, ages and price.
     *
     * @param  array<array-key, mixed>  $state
     */
    public static function roleSummary(array $state): ?string
    {
        $name = trim((string) ($state['name'] ?? ''));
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
            $parts[] = Invoice::money(Money::toCents($price));
        }

        return implode(' · ', $parts);
    }

    /** The key of a new role in the form: never one that another role of the form has. */
    private static function newRoleKey(string $name, Get $get): string
    {
        $taken = collect((array) $get('../../roles'))->filter(fn ($row) => is_array($row) && ($row['role_key'] ?? null) !== $get('role_key'))->pluck('role_key')->filter()->map(fn ($k) => (string) $k)->values()->all();

        return EventRole::keyFor($name, null, array_values($taken));
    }

    /**
     * The roles of the form for the prices and rounds: key => name, also of roles not saved yet.
     *
     * @return array<string, string>
     */
    private static function formRoles(Get $get): array
    {
        return collect((array) $get('../../roles'))->filter(fn ($row) => is_array($row) && filled($row['role_key'] ?? null))
            ->mapWithKeys(fn (array $row) => [(string) $row['role_key'] => filled($row['name'] ?? null) ? (string) $row['name'] : (string) $row['role_key']])->all();
    }

    private static function roleInUse(?Event $event, mixed $key): bool
    {
        return $event?->exists === true && is_string($key) && $key !== '' && $event->participations()->where('role_key', $key)->exists();
    }

    private static function mayEdit(?Event $event): bool
    {
        return $event?->exists ? Permissions::currentEvent($event->id, 'edit') : Permissions::currentCreatesEvents();
    }

    private static function invoiced(mixed $installmentId): bool
    {
        return $installmentId !== null && Invoice::query()->where('installment_id', (int) $installmentId)->exists();
    }
}
