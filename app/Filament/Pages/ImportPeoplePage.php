<?php

namespace App\Filament\Pages;

use App\Filament\Resources\ImportBatches\ImportBatchResource;
use App\Filament\Support\InArea;
use App\Models\ImportBatch;
use App\Models\Person;
use App\Models\PersonField;
use App\Support\Auth\Permissions;
use App\Support\Files\StoredFiles;
use App\Support\Import\ImportFile;
use App\Support\Import\ImportRunning;
use App\Support\Import\PeopleImporter;
use App\Support\Import\WeblingConnector;
use App\Support\Mail\Letters;
use App\Support\People\Children;
use App\Support\People\CoreFields;
use App\Support\People\PersonFields;
use BackedEnum;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;

/**
 * Import wizard: source (CSV/XLSX file or Webling), field assignment, dry run with errors and family
 * suggestions, import as batch (rollback in the list of import batches).
 *
 * @property-read Schema $form
 */
class ImportPeoplePage extends Page
{
    use InArea;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowUpTray;

    protected static ?string $slug = 'import/people';

    protected string $view = 'filament.pages.import-people';

    /** @var array<string, mixed> */
    public array $data = ['type' => 'file'];

    /** @var list<string> */
    public array $columns = [];

    /** @var array<string, mixed>|null */
    public ?array $plan = null;

    #[Locked]
    public string $cacheKey = '';

    /** The rows read come from Webling (its groups with the name of a group with rules are skipped, not refused). */
    #[Locked]
    public bool $webling = false;

    /** The batch that is being imported in blocks (0.45): the page goes on with it request by request, showing the progress. */
    #[Locked]
    public ?int $running = null;

    /** Columns of a file that are recognised by another usual name than that of the field. */
    private const array COMMON_NAMES = ['mobile' => ['phone'], 'guardian1_mobile' => ['guardian1_phone'], 'guardian2_mobile' => ['guardian2_phone'],
        'street' => ['straße und hausnummer', 'straße', 'strasse', 'anschrift', 'street and number', 'address'],
        // The days of joining and leaving are no fields of a person: they become a membership.
        'membership_type' => ['mitgliedsart', 'mitgliedschaft', 'membership type', 'membership'],
        'membership_start' => ['eintrittsdatum', 'eintritt', 'mitglied seit', 'date of joining', 'joining date', 'joined', 'member since'],
        'membership_end' => ['austrittsdatum', 'austritt', 'date of leaving', 'leaving date', 'left'],
        'fee_paid_until' => ['beitrag bezahlt bis', 'bezahlt bis', 'fee paid until', 'paid until']];

    /** How long the page waits before it asks again while another request imports the block (milliseconds). */
    public const WAIT_MS = 5000;

    public static function getNavigationLabel(): string
    {
        return __('import.title');
    }

    public function getTitle(): string
    {
        return __('import.title');
    }

    /** Folder of the uploaded files, deleted once read. */
    public const UPLOADS = 'imports';

    /**
     * The source of every file: importing a file again updates the people of its rows (by source_id) instead of adding them
     * again, whatever the file is called. Webling has its own ("webling"), REST and MCP name theirs.
     */
    public const string FILE_SOURCE = 'datei';

    public static function canAccess(): bool
    {
        $person = auth()->user();

        return $person instanceof Person && Permissions::allows($person, 'people', 'edit');
    }

    public function mount(): void
    {
        $this->cacheKey = 'import-wizard-'.Str::random(20);
        $this->form->fill($this->data);
    }

    /**
     * The fields a column can be mapped to. Without children and legal guardians not the columns of legal guardians and
     * the family: they are neither offered nor guessed (the import would refuse such rows).
     *
     * @return list<string>
     */
    private static function fields(): array
    {
        return array_values(array_filter(PeopleImporter::FIELDS, fn (string $f) => (Children::used() || ($f !== 'family' && ! str_starts_with($f, 'guardian'))) && (Letters::used() || $f !== 'postal_mail')));
    }

    /**
     * The fields offered for the assignment – without the columns of a fixed field hidden in the administration.
     * A column of the file named like such a field is still assigned (read()) and imported, but not offered.
     *
     * @return list<string>
     */
    private static function offered(): array
    {
        return array_values(array_filter(self::fields(), fn (string $f) => ($core = CoreFields::fieldOf($f)) === null || CoreFields::shownInAdmin($core)));
    }

    /** A field of the assignment by its name – the own name of a fixed field, with the technical name after it. */
    private static function fieldLabel(string $field): string
    {
        return CoreFields::fieldOf($field) !== null ? CoreFields::columnLabel($field).' ('.$field.')' : $field;
    }

    public function form(Schema $schema): Schema
    {
        $fieldSelects = array_map(fn (string $field) => Select::make('mapping.'.$field)->label(self::fieldLabel($field))->options(fn () => array_combine($this->columns, $this->columns))
            ->placeholder('–'), self::offered());

        return $schema->statePath('data')->components([
            Section::make(__('import.step_source'))->columns(2)->schema([
                Radio::make('type')->label(__('import.source_type'))->options(['file' => __('import.type_file'), 'webling' => 'Webling'])->live()->required(),
                FileUpload::make('file')->label(__('import.file'))->disk('local')->directory(self::UPLOADS)->maxSize(20480)
                    ->acceptedFileTypes(['text/csv', 'text/plain', 'application/vnd.ms-excel', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'])
                    ->visible(fn (Get $get) => $get('type') === 'file'),
                TextInput::make('webling_url')->label(__('import.webling_url'))->placeholder('https://example.webling.eu')->url()
                    ->visible(fn (Get $get) => $get('type') === 'webling'),
                TextInput::make('webling_key')->label(__('import.webling_key'))->password()->revealable()->helperText(__('import.webling_key_hint'))
                    ->visible(fn (Get $get) => $get('type') === 'webling'),
            ]),
            Section::make(__('import.step_mapping'))->description(__('import.mapping_hint'))->columns(3)->schema($fieldSelects)
                ->visible(fn () => $this->columns !== []),
            // Custom fields: only those the user may change.
            Section::make(__('import.custom_fields'))->description(__('import.custom_fields_hint'))->columns(3)
                ->schema(array_map(fn (PersonField $f) => Select::make('mapping.fields.'.$f->key)->label($f->name)->options(fn () => array_combine($this->columns, $this->columns))->placeholder('–'), $this->customFields()))
                ->visible(fn () => $this->columns !== [] && $this->customFields() !== []),
        ]);
    }

    /** Step 1: read the source, guess the field assignment. */
    public function read(): void
    {
        $data = $this->form->getState();
        try {
            if ($data['type'] === 'webling') {
                $this->columns = app(WeblingConnector::class)->properties((string) $data['webling_url'], (string) $data['webling_key']);
                $this->data['source'] = 'webling';
                $this->webling = true;
                Cache::put($this->cacheKey, $this->weblingRaw((string) $data['webling_url'], (string) $data['webling_key']), now()->addHour());
            } else {
                $path = (string) ($data['file'] ?? '');
                // Only the file uploaded here: never another file to read and delete.
                if (! StoredFiles::isIn($path, self::UPLOADS)) {
                    Notification::make()->title(__('import.need_file'))->danger()->send();

                    return;
                }
                $this->webling = false;
                $this->data['source'] = self::FILE_SOURCE;
                $raw = ImportFile::rows(Storage::disk('local')->path($path), $path);
                StoredFiles::delete($path, self::UPLOADS); // personal data are not kept as a file
                $this->columns = array_keys($raw[0] ?? []);
                Cache::put($this->cacheKey, $raw, now()->addHour());
            }
        } catch (\Throwable $e) {
            Notification::make()->title(__('import.read_failed'))->body($e->getMessage())->danger()->send();

            return;
        }
        // Guess: a column named like a field (also by the own name of a fixed field), or like the Webling standard property.
        /** @var array<string, mixed> $mapping */
        $mapping = [];
        foreach (self::fields() as $field) {
            $own = CoreFields::fieldOf($field) !== null ? Str::lower(CoreFields::columnLabel($field)) : null;
            $guess = collect($this->columns)->first(fn (string $c) => Str::lower($c) === $field || in_array(Str::lower(trim($c)), self::COMMON_NAMES[$field] ?? [], true) || $c === (WeblingConnector::DEFAULT_MAPPING[$field] ?? null)
                || ($own !== null && Str::lower(trim($c)) === $own));
            $mapping[$field] = $guess;
        }
        foreach ($this->customFields() as $field) {
            $mapping['fields'][$field->key] = collect($this->columns)->first(fn (string $c) => in_array(Str::lower(trim($c)), [Str::lower($field->name), $field->key, PeopleImporter::FIELD_PREFIX.$field->key], true));
        }
        $this->data['mapping'] = $mapping;
        $this->data['webling_key'] = null;
        $this->plan = null;
        Notification::make()->title(__('import.read_done', ['count' => count((array) Cache::get($this->cacheKey, []))]))->success()->send();
    }

    /** Step 2: dry run with the chosen assignment. */
    public function preview(): void
    {
        $this->plan = app(PeopleImporter::class)->fromWebling($this->webling)->plan($this->mappedRows(), (string) $this->data['source']);
    }

    /**
     * Step 3: import as batch. A long import works in blocks within the time limit of a request (0.45): the page then
     * asks for the next blocks itself, one request after the other, and shows how far it is; if the page is closed, the
     * cron job finishes the import.
     */
    public function import(): void
    {
        try {
            $batch = app(PeopleImporter::class)->fromWebling($this->webling)->start($this->mappedRows(), (string) $this->data['source']);
        } catch (ImportRunning $e) {
            // One import at a time (0.48): somebody else started one since the page was shown. The page shows it now.
            Notification::make()->title(__('import.already_running', ['batch' => $e->batch->id] + PeopleImporter::progress($e->batch)))->warning()->send();

            return;
        }
        Cache::forget($this->cacheKey);
        $this->plan = null;
        $this->columns = [];
        $this->progress($batch);
    }

    /** The next blocks of the running import (called by the page itself after each request). */
    public function continueImport(): void
    {
        $batch = $this->running !== null ? ImportBatch::query()->find($this->running) : null;
        if ($batch === null) {
            $this->running = null;

            return;
        }
        $done = (int) ($batch->stats['done'] ?? 0);
        $batch = $batch->status === PeopleImporter::RUNNING ? app(PeopleImporter::class)->continue($batch) : $batch;
        // Nothing done: the cron job (or another tab) is on it right now. Ask again in a few seconds, not at once – otherwise
        // the browser sends request after request for as long as the other one works.
        $this->progress($batch, (int) ($batch->stats['done'] ?? 0) === $done);
    }

    private function progress(ImportBatch $batch, bool $wait = false): void
    {
        if ($batch->status === PeopleImporter::RUNNING) {
            $this->running = $batch->id;
            // the next request, as soon as this one is answered (or a little later while somebody else imports the block)
            $this->js($wait ? 'setTimeout(() => $wire.continueImport(), '.self::WAIT_MS.')' : '$wire.continueImport()');

            return;
        }
        $this->running = null;
        $stats = ['batch' => $batch->id, 'created' => $batch->stats['created'] ?? 0, 'updated' => $batch->stats['updated'] ?? 0, 'skipped' => $batch->stats['skipped'] ?? 0, 'hints' => $batch->stats['hints'] ?? 0];
        if ($batch->status === 'rolled_back') {
            // rolled back in the list of imports while this page went on with it
            Notification::make()->title(__('import.rolled_back'))->warning()->persistent()->send();
        } elseif ($batch->status === 'failed') {
            Notification::make()->title(__('import.failed', $stats))->body((string) ($batch->stats['error'] ?? ''))->danger()->persistent()->send();
        } else {
            Notification::make()->title(__('import.imported', $stats))->success()->persistent()->send();
        }
        $this->redirect(ImportBatchResource::getUrl('index'));
    }

    /**
     * How far the running import is: the one this page started, or one that somebody else, the API
     * or the command line started – then the page shows it instead of the form, until it is done ($own false).
     *
     * @return array{done: int, rows: int, block: int, blocks: int, own: bool}|null
     */
    public function runningProgress(): ?array
    {
        $own = $this->running !== null ? ImportBatch::query()->find($this->running) : null;
        $batch = $own ?? PeopleImporter::running();

        return $batch !== null ? PeopleImporter::progress($batch) + ['own' => $own !== null] : null;
    }

    /** @return list<PersonField> the custom fields the user may change */
    private function customFields(): array
    {
        $person = auth()->user();

        return array_values(app(PersonFields::class)->fields()->filter(fn (PersonField $f) => PersonFields::mayEdit($person instanceof Person ? $person : null, $f))->all());
    }

    /** @return list<array<string, mixed>> */
    private function mappedRows(): array
    {
        $raw = (array) Cache::get($this->cacheKey, []);
        $mapping = array_filter((array) ($this->data['mapping'] ?? []));
        $custom = array_filter((array) ($mapping['fields'] ?? []), fn ($column) => is_string($column) && $column !== '');
        unset($mapping['fields']);
        $rows = [];
        foreach ($raw as $record) {
            $row = [];
            foreach ($mapping as $field => $column) {
                $row[$field] = is_string($column) ? $record[$column] ?? null : null;
            }
            foreach ($custom as $key => $column) {
                $row[PeopleImporter::FIELD_PREFIX.$key] = $record[$column] ?? null;
            }
            if (isset($record['__id'])) {
                $row['source_id'] ??= $record['__id'];
                if (isset($record['__groups']) && empty($row['groups'])) {
                    $row['groups'] = $record['__groups'];
                }
            }
            $rows[] = $row;
        }

        return $rows;
    }

    /**
     * Webling members as flat records (property => value) with the member id and group names.
     *
     * @return list<array<string, mixed>>
     */
    private function weblingRaw(string $url, string $key): array
    {
        $identity = array_combine($this->columns, $this->columns);
        $rows = app(WeblingConnector::class)->rows($url, $key, $identity);
        foreach ($rows as &$row) {
            $row['__id'] = $row['source_id'];
            $row['__groups'] = $row['groups'] ?? null;
        }

        return $rows;
    }
}
