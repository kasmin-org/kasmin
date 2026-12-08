<?php

namespace App\Filament\Resources\DocumentTemplates\Schemas;

use App\Models\DocumentTemplate;
use App\Support\Documents\Blocks;
use App\Support\Documents\Data;
use App\Support\Documents\DocumentContext;
use App\Support\Documents\DocumentText;
use App\Support\Documents\Images;
use App\Support\Documents\Page;
use App\Support\Documents\PaySlipAt;
use Closure;
use Filament\Forms\Components\Builder;
use Filament\Forms\Components\Builder\Block;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Fieldset;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Support\Str;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

/**
 * Package 20: the editor of a template (variant A): page settings and the list of blocks, each with its settings; the
 * preview of the real PDF is beside it (EditDocumentTemplate). Texts with placeholders are checked against sample data
 * before saving, as the mail templates are.
 */
class DocumentTemplateForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make(__('documents.template'))->columns(['md' => 2])->schema([
                TextInput::make('name')->label(__('admin.form.name'))->required()->maxLength(120)->unique(ignoreRecord: true),
                Text::make(fn (?DocumentTemplate $record) => __('documents.kind').': '.__('documents.kinds.'.($record->kind ?? 'invoice'))),
            ]),
            Section::make(__('documents.page.title'))->statePath('page')->collapsible()->collapsed()->columns(['md' => 4])->schema(self::page()),
            Builder::make('blocks')->label(__('documents.blocks_title'))->helperText(__('documents.blocks_hint'))
                ->blocks(fn (?DocumentTemplate $record) => self::blocks($record->kind ?? 'invoice'))
                ->collapsible()->collapsed()->reorderableWithButtons()->cloneable()->blockNumbers()->blockIcons()
                ->addActionLabel(__('documents.add_block'))->blockPickerColumns(['md' => 2])->default([]),
        ]);
    }

    /** @return list<Component> */
    private static function page(): array
    {
        $text = fn (string $key): Textarea => Textarea::make($key)->label(__('documents.page.'.$key))->rows(2)->maxLength(2000)->columnSpan(['md' => 3])
            ->rule(fn (?DocumentTemplate $record) => self::textRule($record->kind ?? 'invoice'));
        $align = fn (string $key): Select => Select::make($key)->label(__('documents.align'))->options(self::aligns(false))->selectablePlaceholder(false);

        return [
            Select::make('font')->label(__('documents.page.font'))->options(__('documents.fonts'))->default(Page::DEFAULTS['font'])->selectablePlaceholder(false)->columnSpan(['md' => 2]),
            self::number('font_size', 'pt', 6, 16)->label(__('documents.page.font_size'))->default(Page::DEFAULTS['font_size']),
            Checkbox::make('fold_marks')->label(__('documents.page.fold_marks'))->helperText(__('documents.page.fold_marks_hint'))->inline(false),
            self::number('margin_top', 'mm', 5, 80)->label(__('documents.page.margin_top'))->default(Page::DEFAULTS['margin_top']),
            self::number('margin_right', 'mm', 5, 60)->label(__('documents.page.margin_right'))->default(Page::DEFAULTS['margin_right']),
            self::number('margin_bottom', 'mm', 5, 80)->label(__('documents.page.margin_bottom'))->default(Page::DEFAULTS['margin_bottom']),
            self::number('margin_left', 'mm', 5, 60)->label(__('documents.page.margin_left'))->default(Page::DEFAULTS['margin_left']),
            Checkbox::make('header')->label(__('documents.page.header'))->live()->columnSpanFull(),
            $text('header_text')->visible(fn (Get $get) => (bool) $get('header'))->helperText(__('documents.page.header_hint')),
            Grid::make(1)->columnSpan(1)->visible(fn (Get $get) => (bool) $get('header'))->schema([$align('header_align'), Checkbox::make('header_logo')->label(__('documents.logo'))]),
            Checkbox::make('footer')->label(__('documents.page.footer'))->live()->default(true)->columnSpanFull(),
            $text('footer_text')->visible(fn (Get $get) => (bool) $get('footer'))->helperText(__('documents.page.footer_hint')),
            Grid::make(1)->columnSpan(1)->visible(fn (Get $get) => (bool) $get('footer'))->schema([$align('footer_align')]),
        ];
    }

    /** @return list<Block> */
    public static function blocks(string $kind): array
    {
        $blocks = [];
        foreach (Blocks::typesFor($kind) as $type) {
            $blocks[] = Block::make($type)->label(fn (?array $state) => self::label($type, $state))->icon(self::ICONS[$type] ?? 'heroicon-o-square-2-stack')
                ->schema([...self::fields($type, $kind), ...self::layout($type)]);
        }

        return $blocks;
    }

    private const array ICONS = [
        'letterhead' => 'heroicon-o-building-office', 'text' => 'heroicon-o-bars-3-bottom-left', 'image' => 'heroicon-o-photo', 'address' => 'heroicon-o-envelope',
        'details' => 'heroicon-o-table-cells', 'invoice_details' => 'heroicon-o-identification', 'invoice_lines' => 'heroicon-o-list-bullet', 'payment' => 'heroicon-o-banknotes',
        'girocode' => 'heroicon-o-qr-code', 'swiss_qr' => 'heroicon-o-qr-code', 'payslip_at' => 'heroicon-o-printer', 'letter_body' => 'heroicon-o-document-text',
        'spacer' => 'heroicon-o-arrows-up-down', 'divider' => 'heroicon-o-minus', 'page_break' => 'heroicon-o-document-plus',
    ];

    /**
     * The name of a block in the list, with a short part of its text, so a long list stays readable when closed.
     *
     * @param  array<array-key, mixed>|null  $state
     */
    private static function label(string $type, ?array $state): string
    {
        $state ??= [];
        $label = (string) __('documents.blocks.'.$type);
        $text = match ($type) {
            'text' => Data::str($state, 'content'),
            'details' => implode(', ', array_column(Data::rows($state), 'label')),
            'spacer' => is_numeric($state['height'] ?? null) ? Data::str($state, 'height').' mm' : '',
            default => '',
        };
        $text = Str::limit(trim((string) preg_replace('/\s+/', ' ', $text)), 50);
        $width = Data::str($state, 'width');
        $where = Data::str($state, 'position') === 'fixed' ? ' · '.__('documents.fixed_short') : ($width !== '' && $width !== 'full' ? ' · '.$width : '');

        return $label.($text !== '' ? ': '.$text : '').$where;
    }

    /** @return list<Component> */
    private static function fields(string $type, string $kind): array
    {
        $text = fn (string $key, int $rows = 3): Textarea => Textarea::make($key)->label(__('documents.fields.'.$key))->rows($rows)->maxLength(5000)
            ->rule(fn () => self::textRule($kind));

        return match ($type) {
            'letterhead' => [
                Text::make(__('documents.help.letterhead')),
                Grid::make(['md' => 3])->schema([
                    Checkbox::make('logo')->label(__('documents.logo'))->helperText(__('documents.logo_hint'))->default(false),
                    self::number('logo_width', 'mm', 5, 170)->label(__('documents.fields.logo_width'))->default(40),
                    ColorPicker::make('color')->label(__('documents.fields.name_color'))->default('#1da029')->regex('/^#[0-9a-fA-F]{6}$/'),
                ]),
            ],
            'text' => [
                $text('content', 4)->helperText(__('documents.help.text')),
                Grid::make(['md' => 4])->schema([
                    Select::make('style')->label(__('documents.fields.style'))->options(__('documents.styles'))->default('normal')->selectablePlaceholder(false),
                    self::number('size', 'pt', 5, 30)->label(__('documents.fields.size'))->placeholder(__('documents.fields.size_page')),
                    ColorPicker::make('color')->label(__('documents.fields.color'))->regex('/^#[0-9a-fA-F]{6}$/'),
                    Grid::make(1)->schema([Checkbox::make('bold')->label(__('documents.fields.bold')), Checkbox::make('italic')->label(__('documents.fields.italic'))]),
                ]),
                Checkbox::make('remove_empty_lines')->label(__('documents.fields.remove_empty_lines'))->helperText(__('documents.fields.remove_empty_lines_hint'))->default(true),
            ],
            'image' => [
                Grid::make(['md' => 3])->schema([
                    Select::make('source')->label(__('documents.fields.source'))->options(__('documents.sources'))->default('logo')->live()->selectablePlaceholder(false),
                    FileUpload::make('file')->label(__('documents.fields.file'))->visible(fn (Get $get) => $get('source') === 'upload')->required(fn (Get $get) => $get('source') === 'upload')
                        ->disk('local')->directory(Images::DIRECTORY)->visibility('private')->acceptedFileTypes(Images::TYPES)->maxSize(Images::MAX_KB)
                        // The browser sends the path of a stored image: only images of templates (review of package 20) – another
                        // file of the private disk (a backup) would be saved and offered as a preview with a signed address. The
                        // blocks are stored as a list, not under the keys of the form, so Filament's own check of the stored paths
                        // cannot find them; any image of the templates may be named (a copy, a block moved).
                        ->preventFilePathTampering(allowFilePathUsing: fn (string $file): bool => Images::isStored($file))
                        ->getUploadedFileNameForStorageUsing(fn (TemporaryUploadedFile $file) => Str::random(32).'.'.match ($file->getMimeType()) {
                            'image/png' => 'png', 'image/gif' => 'gif', default => 'jpg'
                        }),
                    self::number('image_width', 'mm', 5, 170)->label(__('documents.fields.image_width'))->default(40),
                ]),
            ],
            'address' => [
                Text::make(__('documents.help.address')),
                Grid::make(['md' => 3])->schema([
                    Select::make('placement')->label(__('documents.fields.placement'))->options(__('documents.placements'))->default('flow')->live()->selectablePlaceholder(false)->columnSpan(['md' => 3]),
                    self::number('window_x', 'mm', 0, 125)->label(__('documents.fields.window_x'))->visible(fn (Get $get) => $get('placement') === 'custom')->default(20),
                    self::number('window_y', 'mm', 0, 250)->label(__('documents.fields.window_y'))->visible(fn (Get $get) => $get('placement') === 'custom')->default(45),
                    Checkbox::make('sender_line')->label(__('documents.fields.sender_line'))->live()->default(true)->inline(false),
                ]),
                $text('sender_text', 1)->visible(fn (Get $get) => (bool) $get('sender_line'))->helperText(__('documents.fields.sender_text_hint')),
            ],
            'details' => [
                Repeater::make('rows')->label(__('documents.fields.rows'))->helperText(__('documents.help.details'))->columns(2)->defaultItems(1)->reorderableWithButtons()
                    ->addActionLabel(__('documents.fields.add_row'))->maxItems(30)->schema([
                        TextInput::make('label')->label(__('documents.fields.row_label'))->maxLength(200)->rule(fn () => self::textRule($kind)),
                        TextInput::make('value')->label(__('documents.fields.row_value'))->maxLength(500)->rule(fn () => self::textRule($kind)),
                    ]),
            ],
            'invoice_details' => [Text::make(__('documents.help.invoice_details'))],
            'invoice_lines' => [Text::make(__('documents.help.invoice_lines'))],
            'payment' => [
                Text::make(__('documents.help.payment')),
                Grid::make(['md' => 2])->schema([
                    Checkbox::make('bank_details')->label(__('documents.fields.bank_details'))->default(true),
                    Checkbox::make('girocode')->label(__('documents.fields.girocode_beside'))->helperText(__('documents.help.girocode'))->default(true),
                ]),
            ],
            'girocode' => [
                Text::make(__('documents.help.girocode')),
                Grid::make(['md' => 2])->schema([
                    self::number('qr_size', 'mm', 20, 60)->label(__('documents.fields.qr_size'))->default(34),
                    Checkbox::make('caption')->label(__('documents.fields.caption'))->default(true)->inline(false),
                ]),
            ],
            'swiss_qr' => [
                Text::make(__('documents.help.swiss_qr')),
                Select::make('separator')->label(__('documents.fields.separator'))->options(__('documents.separators'))->default('scissors')->selectablePlaceholder(false),
            ],
            'payslip_at' => self::paySlip(),
            'letter_body' => [
                Text::make(__('documents.help.letter_body')),
                Grid::make(['md' => 2])->schema([
                    Checkbox::make('subject')->label(__('documents.fields.subject'))->default(true),
                    Checkbox::make('enclosures')->label(__('documents.fields.enclosures'))->default(true),
                ]),
            ],
            'spacer' => [self::number('height', 'mm', 1, 250)->label(__('documents.fields.height'))->default(10)->required()],
            'divider' => [Grid::make(['md' => 2])->schema([
                self::number('thickness', 'mm', 0.1, 3)->label(__('documents.fields.thickness'))->default(0.3)->step(0.1),
                ColorPicker::make('color')->label(__('documents.fields.color'))->default('#999999')->regex('/^#[0-9a-fA-F]{6}$/'),
            ])],
            'page_break' => [Text::make(__('documents.help.page_break'))],
            default => [],
        };
    }

    /** @return list<Component> the slip: a clear warning first, then where the form is and where each field goes */
    private static function paySlip(): array
    {
        $fields = [];
        foreach (PaySlipAt::FIELDS as $name => $field) {
            $fields[] = Fieldset::make(__('documents.payslip_fields.'.$name))->columns(2)->schema([
                TextInput::make('fields.'.$name.'.row')->label(__('documents.fields.row'))->integer()->minValue(0)->maxValue(30)->default($field['row']),
                TextInput::make('fields.'.$name.'.col')->label(__('documents.fields.col'))->integer()->minValue(0)->maxValue(60)->default($field['col']),
            ])->columnSpan(1);
        }

        return [
            Callout::make(__('documents.payslip_warning_title'))->description(__('documents.payslip_warning'))->warning(),
            Grid::make(['md' => 4])->schema([
                self::number('form_top', 'mm', 0, 200)->label(__('documents.fields.form_top'))->default(PaySlipAt::DEFAULTS['form_top']),
                self::number('offset_x', 'mm', -30, 30)->label(__('documents.fields.offset_x'))->default(0)->step(0.5),
                self::number('offset_y', 'mm', -30, 30)->label(__('documents.fields.offset_y'))->default(0)->step(0.5),
                self::number('font_size', 'pt', 6, 14)->label(__('documents.fields.size'))->default(PaySlipAt::DEFAULTS['font_size']),
                Checkbox::make('amount')->label(__('documents.fields.slip_amount'))->default(true),
                Checkbox::make('receipt')->label(__('documents.fields.slip_receipt'))->default(true),
                Select::make('purpose')->label(__('documents.fields.slip_purpose'))->options(__('documents.slip_purposes'))->default('reference')->selectablePlaceholder(false)->columnSpan(2),
            ]),
            Section::make(__('documents.fields.grid'))->description(__('documents.help.grid'))->collapsible()->collapsed()->columns(['md' => 4])->schema([
                self::number('right_x', 'mm', 0, 200)->label(__('documents.fields.right_x'))->default(PaySlipAt::DEFAULTS['right_x']),
                self::number('receipt_x', 'mm', 0, 150)->label(__('documents.fields.receipt_x'))->default(PaySlipAt::DEFAULTS['receipt_x']),
                self::number('grid_top', 'mm', 0, 100)->label(__('documents.fields.grid_top'))->default(PaySlipAt::DEFAULTS['grid_top']),
                self::number('char_pitch', 'mm', 1.5, 6)->label(__('documents.fields.char_pitch'))->default(PaySlipAt::DEFAULTS['char_pitch'])->step(0.01),
                self::number('line_pitch', 'mm', 2, 10)->label(__('documents.fields.line_pitch'))->default(PaySlipAt::DEFAULTS['line_pitch'])->step(0.001),
                ...$fields,
            ]),
        ];
    }

    /** @return list<Component> where a block is: its width in a row, alignment and spacing, or a fixed place on the page */
    private static function layout(string $type): array
    {
        if (in_array($type, ['page_break', ...Blocks::BOTTOM], true)) {
            return [];
        }
        $fixed = fn (Get $get): bool => $get('position') === 'fixed';
        $position = $type === 'address' ? [] : [
            Select::make('position')->label(__('documents.fields.position'))->options(__('documents.positions'))->default('flow')->live()->selectablePlaceholder(false),
            self::number('x', 'mm', 0, 210)->label(__('documents.fields.x'))->visible($fixed)->default(20),
            self::number('y', 'mm', 0, 297)->label(__('documents.fields.y'))->visible($fixed)->default(20),
            self::number('box_width', 'mm', 5, 210)->label(__('documents.fields.box_width'))->visible($fixed)->default(80),
        ];

        return [Section::make(__('documents.fields.layout'))->collapsible()->collapsed()->compact()->columns(['md' => 4])->schema([
            ...$position,
            Select::make('width')->label(__('documents.fields.width'))->options(__('documents.widths'))->default('full')->selectablePlaceholder(false)
                ->helperText(__('documents.fields.width_hint'))->visible(fn (Get $get): bool => ! $fixed($get))->columnSpan(['md' => 2]),
            Select::make('align')->label(__('documents.align'))->options(self::aligns(true))->default('')->selectablePlaceholder(false),
            self::number('space_before', 'mm', 0, 200)->label(__('documents.fields.space_before'))->default(0)->visible(fn (Get $get): bool => ! $fixed($get)),
            self::number('space_after', 'mm', 0, 200)->label(__('documents.fields.space_after'))->default(0)->visible(fn (Get $get): bool => ! $fixed($get)),
        ])];
    }

    private static function number(string $name, string $unit, float $min, float $max): TextInput
    {
        return TextInput::make($name)->numeric()->minValue($min)->maxValue($max)->suffix($unit);
    }

    /** @return array<string, string> */
    private static function aligns(bool $withDefault): array
    {
        $options = [];
        foreach (['left', 'center', 'right'] as $align) {
            $options[$align] = (string) __('documents.aligns.'.$align);
        }

        return $withDefault ? ['' => (string) __('documents.align_default')] + $options : $options;
    }

    /** Placeholders must exist and the tags be closed (checked with sample data of the kind). */
    public static function textRule(string $kind): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($kind): void {
            if (! is_string($value) || $value === '') {
                return;
            }
            $problems = DocumentText::problems($value, DocumentContext::sample($kind)['vars']);
            if ($problems !== []) {
                $fail(__('admin.mail.template_error', ['error' => implode(' ', $problems)]));
            }
        };
    }
}
