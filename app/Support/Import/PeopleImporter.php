<?php

namespace App\Support\Import;

use App\Models\ApiToken;
use App\Models\Event;
use App\Models\EventRole;
use App\Models\FieldChoice;
use App\Models\Group;
use App\Models\ImportBatch;
use App\Models\MembershipType;
use App\Models\Participation;
use App\Models\Person;
use App\Models\PersonField;
use App\Models\PersonFieldValue;
use App\Support\Api\ApiContext;
use App\Support\Audit\Audit;
use App\Support\Auth\Logins;
use App\Support\Auth\Permissions;
use App\Support\Automations\Triggers;
use App\Support\Countries;
use App\Support\Fields\Choices;
use App\Support\Input\EmailAddress;
use App\Support\Input\PhoneNumber;
use App\Support\Input\TrimInput;
use App\Support\LocalTime;
use App\Support\Mail\Letters;
use App\Support\People\Children;
use App\Support\People\ContactDetails;
use App\Support\People\EmergencyContacts;
use App\Support\People\GroupMembers;
use App\Support\People\Guardianships;
use App\Support\People\Memberships;
use App\Support\People\PersonFields;
use App\Support\People\RuleGroupRefresh;
use App\Support\Records\Records;
use App\Support\RequestMemo;
use App\Support\Settings;
use App\Support\System\TimeBudget;
use App\Support\Webhooks\Webhooks;
use Illuminate\Contracts\Database\ConcurrencyErrorDetector;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use RuntimeException;

/**
 * Import of people with their legal guardians from flat rows, used by the import wizard, the REST API, MCP and the
 * Webling connector. Every import can run as dry run first; imported records keep their source ID, so the same
 * export can be imported again without duplicates; every import is a batch that can be rolled back as long as
 * nothing was changed afterwards.
 *
 * The columns of a row and their formats are described in COLUMNS (also the text of the API and of MCP).
 */
class PeopleImporter
{
    /** Prefix of the columns of custom fields, e.g. "field:member_number". */
    public const FIELD_PREFIX = 'field:';

    /**
     * The kind of the ids of the source that name a legal guardian without e-mail address by the family of the file and its name:
     * a file in parts (or imported again) finds the same person.
     */
    private const string GUARDIAN_ID = 'guardian';

    /** Marks a row whose family comes from the file (not one Kasmin worked out within the file, which counts its rows). */
    private const string FAMILY_GIVEN = '_family_given';

    /** Kind of the import records that keep the custom fields of a person before the import. */
    private const string FIELD_RECORD = 'person_field_values';

    /**
     * What every column takes, in the words of the API description and of the MCP tools – one source for both. Every column is
     * optional except the names; an empty cell leaves what a person has as it is.
     */
    public const array COLUMNS = [
        'source_id' => 'the id of the row in the source (at most 191 characters): the same source and source_id update the person instead of creating it again',
        'first_name' => 'first name (required, at most 120 characters)',
        'last_name' => 'last name (required, at most 120 characters)',
        'birth_date' => 'date of birth, YYYY-MM-DD, DD.MM.YYYY or DD/MM/YYYY; without source_id the names with the date of birth find a person again',
        'gender' => 'female, male, diverse or unspecified (also f, w, m, d, x and the words of the admin interface)',
        'email' => 'the one e-mail address of an adult (login; one person per address); not stored for a child',
        'mobile' => 'the one mobile number (digits, spaces and / ( ) - . , a + only at the beginning)',
        'street' => 'street and house number (at most 200 characters)',
        'postal_code' => 'postal code: letters, digits, spaces and hyphens, at most 16',
        'city' => 'city (at most 120 characters)',
        'country' => 'two letters (ISO 3166-1 alpha-2), e.g. AT',
        'family' => 'the same value in the rows of one family: their legal guardians without e-mail address are recognised as the same people, also in a later file of the same source',
        'groups' => 'names of groups filled by hand, divided by commas (a missing group is created)',
        'membership_type' => 'id or exact name of a membership type; with membership_start and membership_end its first and last day (imported again: corrects the latest membership of the type)',
        'membership_start' => 'first day of the membership (a date); without membership_type: the first type of the list',
        'membership_end' => 'last day of the membership (a date)',
        'memberships' => 'a history of memberships "type:first day:last day;…", e.g. "Regular member:2015-01-01:2018-12-31;Regular member:2021-01-01:" (imported again: the membership of the type with the same first day)',
        'fee_paid_until' => 'the last year whose membership fee was paid in the source (a year from 1900 to next year), for the latest membership of the person: the fee runs leave this year and every earlier one out (also instalments of a joining fee of those years) and invoice from the next year on',
        'guardian1_first_name' => 'first name of the one legal guardian of a child (makes the row a child; the legal guardian also pays)',
        'guardian1_last_name' => 'last name of the legal guardian (default: the one of the child)',
        'guardian1_name' => 'first and last name of the legal guardian in one cell (the last word is the last name)',
        'guardian1_email' => 'e-mail address of the legal guardian (recognises the person)',
        'guardian1_mobile' => 'mobile number of the legal guardian (without e-mail address: with the names it recognises the person)',
        'guardian2_first_name' => 'a second legal guardian: becomes an emergency contact of the child, with guardian2_mobile (the same for _last_name, _name, _email, _mobile)',
        'participations' => 'past participations "event:role:status;…" – the event by its id (see list_events) or its exact title (refused when several events have it), the role by its name (default: the first role for participants), the status default attended',
        'postal_mail' => 'yes or no: letters instead of mails; empty: a new adult without e-mail address gets letters',
        'notes' => 'notes of the administration (at most 5000 characters)',
        self::FIELD_PREFIX.'<field>' => 'a custom field by its internal key, id or exact name (see list_person_fields); dates and choices as in the admin interface, several choices divided by ";"',
    ];

    /** COLUMNS as one text: "name: what it takes; …". */
    public static function columnsText(): string
    {
        return implode('; ', array_map(fn (string $column, string $text) => $column.': '.$text, array_keys(self::COLUMNS), self::COLUMNS));
    }

    public const FIELDS = [
        'source_id', 'first_name', 'last_name', 'birth_date', 'gender', 'email', 'mobile', 'street', 'postal_code', 'city', 'country',
        'family', 'groups', 'membership_type', 'membership_start', 'membership_end',
        'guardian1_first_name', 'guardian1_last_name', 'guardian1_email', 'guardian1_mobile',
        'guardian2_first_name', 'guardian2_last_name', 'guardian2_email', 'guardian2_mobile', 'participations',
        'guardian1_name', 'guardian2_name', 'postal_mail', 'notes', 'memberships', 'fee_paid_until',
    ];

    /**
     * The longest value of a column: the same limits as POST /people and the database, so that the dry run finds a value that
     * is too long – not the import, where it would stop the block of the row.
     */
    public const array LENGTHS = [
        'source_id' => 191, 'first_name' => 120, 'last_name' => 120, 'email' => 254, 'street' => 200, 'postal_code' => 16, 'city' => 120,
        'guardian1_first_name' => 120, 'guardian1_last_name' => 120, 'guardian1_email' => 254,
        'guardian2_first_name' => 120, 'guardian2_last_name' => 120, 'guardian2_email' => 254, 'notes' => 5000,
    ];

    /** The values of the column gender, and what else a file may say for them (upper and lower case do not matter). */
    public const array GENDERS = [
        'female' => ['f', 'w', 'weiblich', 'frau', 'woman'],
        'male' => ['m', 'männlich', 'maennlich', 'mann', 'man'],
        'diverse' => ['d', 'x', 'divers', 'other'],
        'unspecified' => ['u', 'keine angabe', 'not specified', 'unknown', '-'],
    ];

    /** @var array<string, int> legal guardians created or found during the import (ids), by guardian key – kept between the blocks */
    private array $guardians = [];

    /** @var array<string, int> the legal guardian chosen for each family of the file – kept between the blocks */
    private array $familyGuardians = [];

    /** Rows imported in one transaction: a block is done or not at all (0.45). */
    public const BLOCK = 25;

    /** Kinds of the batches that import people in blocks; running and failed batches keep no rows any more when done. */
    public const RUNNING = 'running';

    /**
     * Starts of the same block that may end without an answer (the hoster stops the process at its time or memory limit)
     * before the batch fails: the rows must not wait in the batch for ever.
     */
    public const ATTEMPTS = 3;

    /** How often a block that met a deadlock or a lock wait timeout is started again before the batch fails (0.48). */
    public const DEADLOCK_RETRIES = 3;

    /** Wait before the first repetition of such a block (milliseconds; the second waits twice as long, the third three times). */
    public const DEADLOCK_WAIT_MS = 200;

    /** @var list<string> what could not be done for the current row, e.g. a legal guardian too many */
    private array $rowMessages = [];

    /** @var array<string, PersonField|null> custom fields of the columns, by the reference after the prefix */
    private array $customFields = [];

    /** @return list<string> */
    private function rowMessages(): array
    {
        return $this->rowMessages;
    }

    /** Legal guardians of rows without a family: each of them is a person of its own. */
    private int $rowsWithoutFamily = 0;

    private ?ImportBatch $batch = null;

    /**
     * The rows come from the Webling connector. Its groups are the groups of the members in Webling, a column that cannot be
     * left out: a Webling group with the name of a group with rules (or of the participants of an event) in Kasmin is skipped
     * with a note in the row, and the person is imported or updated all the same. Files, REST and MCP stay with the first rule (the row is
     * refused – there the column can be corrected). Kept with the batch, for the blocks of the cron job.
     */
    private bool $fromWebling = false;

    /** The rows of the next plan() or start() come from Webling (the page and the command set it, never REST). */
    public function fromWebling(bool $webling = true): static
    {
        $this->fromWebling = $webling;

        return $this;
    }

    /**
     * Dry run: what would be created, updated or skipped, with validation errors per row. With a time budget it stops when the
     * budget is used up ("checked": the number of the last row it checked) and goes on from a row with $from (0: the first) –
     * thousands of rows take longer than a request of a web hosting may.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return array{rows: list<array{row: int, action: string, name: string, messages: list<string>}>, summary: array<string, int>, families: list<array<string, mixed>>, checked: int}
     */
    public function plan(array $rows, string $source, ?TimeBudget $budget = null, int $from = 0): array
    {
        $result = [];
        $summary = ['create' => 0, 'update' => 0, 'error' => 0, 'hints' => 0]; // hints: rows that are imported, with something to look at
        $emails = []; // the e-mail addresses of the adults of the file so far: a second row with one is told so now
        foreach (array_slice($rows, 0, max(0, $from)) as $i => $raw) {
            $email = is_string($raw['email'] ?? null) ? EmailAddress::normalise($raw['email']) : '';
            if ($email !== '' && ! self::isChildRow($raw)) {
                $emails[$email] ??= $i + 1;
            }
        }
        $checked = min(count($rows), max(0, $from));
        foreach (array_slice($rows, max(0, $from), null, true) as $i => $raw) {
            if ($budget?->over() === true && $result !== []) {
                break;
            }
            $checked = $i + 1;
            $row = $this->normalise($raw);
            $messages = $this->validate($row, $source);
            if ($messages !== []) {
                $summary['error']++;
                $result[] = ['row' => $i + 1, 'action' => 'error', 'name' => trim(($row['first_name'] ?? '').' '.($row['last_name'] ?? '')), 'messages' => $messages];

                continue;
            }
            $existing = $this->find($row, $source);
            $action = $existing !== null ? 'update' : 'create';
            $summary[$action]++;
            $notes = $this->notes($row, $existing);
            $email = is_string($row['email'] ?? null) ? $row['email'] : '';
            if ($email !== '' && ! self::isChildRow($row)) {
                if (isset($emails[$email])) {
                    $notes[] = "e-mail address {$email} is the address of row {$emails[$email]} too: one person per address – not stored for this row";
                } elseif (Logins::takenByOther($email, $existing?->id)) {
                    $notes[] = "e-mail address {$email} belongs to another person – not stored";
                }
                $emails[$email] ??= $i + 1;
            }
            $summary['hints'] += $notes === [] ? 0 : 1;
            $result[] = ['row' => $i + 1, 'action' => $action, 'name' => $row['first_name'].' '.$row['last_name'], 'messages' => $notes];
        }

        return ['rows' => $result, 'summary' => $summary, 'families' => $from === 0 ? app(FamilyBuilder::class)->suggest($rows) : [], 'checked' => $checked];
    }

    /**
     * Imports the rows as one batch in one go, however long it takes (command line). Rows with errors are
     * skipped and reported.
     *
     * @param  list<array<string, mixed>>  $rows
     */
    public function import(array $rows, string $source, bool $alone = true): ImportBatch
    {
        return $this->start($rows, $source, null, $alone);
    }

    /** The import of people that is running (the oldest, if there were ever two), or null. */
    public static function running(): ?ImportBatch
    {
        return ImportBatch::query()->where('kind', 'people')->where('status', self::RUNNING)->orderBy('id')->first();
    }

    /**
     * What came of the rows of a batch, for a sentence about it.
     *
     * @return array{created: int, updated: int, skipped: int, hints: int}
     */
    public static function counts(ImportBatch $batch): array
    {
        $count = fn (string $key): int => is_numeric($number = $batch->stats[$key] ?? null) ? (int) $number : 0;

        return ['created' => $count('created'), 'updated' => $count('updated'), 'skipped' => $count('skipped'), 'hints' => $count('hints')];
    }

    /**
     * How far a batch is: the block it works on next (from 1) of all its blocks, and the rows.
     *
     * @return array{block: int, blocks: int, done: int, rows: int}
     */
    public static function progress(ImportBatch $batch): array
    {
        $rows = (int) ($batch->stats['rows'] ?? 0);
        $done = min($rows, (int) ($batch->stats['done'] ?? 0));
        $blocks = max(1, (int) ceil($rows / self::BLOCK));

        return ['block' => min($blocks, intdiv($done, self::BLOCK) + 1), 'blocks' => $blocks, 'done' => $done, 'rows' => $rows];
    }

    /**
     * Starts the import of the rows as one batch and works on it within the time budget of the request (0.45, limits of a
     * web hosting: 2,000 people took 100–140 s). The rows are imported in blocks of BLOCK rows, each in one transaction;
     * what is left waits encrypted in the batch (status "running") and goes on with continue() – the next request of the
     * import page or of the API, or the cron job (kasmin:continue, every minute). Without a budget everything is imported
     * at once.
     *
     * @param  list<array<string, mixed>>  $rows
     */
    public function start(array $rows, string $source, ?TimeBudget $budget = new TimeBudget, bool $alone = true): ImportBatch
    {
        // One import at a time: the check and the new batch under one lock, so that two clicks or
        // calls at the same moment do not both start. $alone = false only for POST /people (one person, done at once).
        $lock = Cache::lock('import-people-start', 30);
        if (! $lock->block(10)) {
            throw new RuntimeException('Another import of people is being started right now. Try again in a moment.');
        }
        try {
            if ($alone && ($running = self::running()) !== null) {
                throw new ImportRunning($running);
            }
            $batch = $this->newBatch($rows, $source);
        } finally {
            $lock->release();
        }

        return $this->continue($batch, $budget);
    }

    /** @param  list<array<string, mixed>>  $rows */
    private function newBatch(array $rows, string $source): ImportBatch
    {
        return ImportBatch::query()->create([
            'source' => Str::limit($source, 60, ''), 'kind' => 'people', 'status' => self::RUNNING,
            'created_by_id' => auth()->id(), 'api_token_id' => ApiContext::token()?->id,
            'stats' => ['rows' => count($rows), 'done' => 0, 'created' => 0, 'updated' => 0, 'skipped' => 0, 'hints' => 0, 'errors' => []],
            // Personal data only until the import is done: encrypted, removed with the last block.
            'pending' => ['rows' => $rows, 'families' => app(FamilyBuilder::class)->familyKeys($rows), 'guardians' => [], 'family_guardians' => [], 'without_family' => 0,
                // for the audit log of the blocks only (the way never decides anything)
                'channel' => ApiContext::viaMcp() ? 'mcp' : 'api', 'webling' => $this->fromWebling],
        ]);
    }

    /**
     * Imports the next blocks of a running batch until it is done or the time budget is used up. One request at a time
     * works on a batch (the others return at once). A block that fails ends the batch as "failed": what was imported
     * before stays and can be rolled back.
     */
    public function continue(ImportBatch $batch, ?TimeBudget $budget = new TimeBudget): ImportBatch
    {
        $lock = Cache::lock('import-batch-'.$batch->id, 600);
        if (! $lock->get()) {
            return $batch->refresh(); // another request or the cron job is on it
        }
        // Every block with the rights of who started the import: the person of the page or the token of REST
        // and MCP – also when the cron job or another request goes on with it. Without that, the rows of the cron job were
        // imported without any check of rights (custom fields of other areas, legal guardian over an administrative role).
        $previous = [Auth::user(), ApiContext::token(), ApiContext::viaMcp() ? 'mcp' : 'api'];
        try {
            return Triggers::muted(function () use ($batch, $budget) {
                $batch->refresh();
                if ($batch->status === self::RUNNING && ($refused = $this->actAsStarter($batch)) !== null) {
                    return $this->fail($batch, $refused);
                }
                while ($batch->status === self::RUNNING) {
                    if (($attempt = $this->attempt($batch)) > self::ATTEMPTS) {
                        return $this->fail($batch, 'The block from row '.(((int) ($batch->stats['done'] ?? 0)) + 1).' was stopped '.self::ATTEMPTS.' times without an answer (time or memory limit of the server).');
                    }
                    try {
                        $batch = $this->blockWithRetries($batch);
                    } catch (\Throwable $e) {
                        // The message of the database names the values of the row (personal data, also health data of custom
                        // fields): only its code is kept – in the batch and in the log.
                        // 0.48: inside another transaction Laravel turns a deadlock into a DeadlockException that keeps the message (and
                        // with it the values) – the error of the database is the one before it.
                        $query = $e instanceof QueryException ? $e : ($e->getPrevious() instanceof QueryException ? $e->getPrevious() : null);
                        report($query !== null ? new RuntimeException('Import of people, batch '.$batch->id.': database error (SQLSTATE '.$query->getCode().') in: '.$query->getSql()) : $e);

                        return $this->fail($batch->refresh(), $query !== null ? 'Database error (SQLSTATE '.$query->getCode().').' : mb_substr($e->getMessage(), 0, 500));
                    }
                    if ($budget?->over() === true) {
                        break;
                    }
                }

                return $batch;
            });
        } finally {
            ApiContext::set($previous[1], $previous[2] === 'mcp');
            $previous[0] !== null ? Auth::setUser($previous[0]) : Auth::forgetUser();
            $lock->release();
        }
    }

    /**
     * One block in its own transaction. A deadlock or a lock wait timeout of the database (another request, the cron job or
     * a person changed the same rows at that moment) rolls the transaction back and does not end the import: the block is
     * started again up to DEADLOCK_RETRIES times, a little later each time; only then the batch fails (0.48).
     * block() reads everything it needs from the batch again, so a repeated block starts from what is stored.
     */
    private function blockWithRetries(ImportBatch $batch): ImportBatch
    {
        for ($retry = 0; ; $retry++) {
            try {
                return DB::transaction(fn () => $this->block($batch));
            } catch (\Throwable $e) {
                if ($retry >= self::DEADLOCK_RETRIES || ! app(ConcurrencyErrorDetector::class)->causedByConcurrencyError($e)) {
                    throw $e;
                }
                Sleep::usleep(self::DEADLOCK_WAIT_MS * 1000 * ($retry + 1));
            }
        }
    }

    /** Ends a batch as failed: what was imported stays for the rollback, the rows still to do are deleted. */
    private function fail(ImportBatch $batch, string $error): ImportBatch
    {
        $stats = (array) $batch->stats;
        unset($stats['attempt']);
        $stats['error'] = $error;
        $batch->forceFill(['status' => 'failed', 'pending' => null, 'stats' => $stats])->save();
        Audit::record('import.batch_failed', $batch, null, ['source' => $batch->source, 'done' => $stats['done'] ?? 0]);

        return $batch;
    }

    /**
     * Notes the start of the next block before it runs (outside its transaction): returns how often this block was started.
     * A block that ends normally moves "done" on; one that the server stops counts up.
     */
    private function attempt(ImportBatch $batch): int
    {
        // Read under the lock of the batch, not from the model in memory: a second process on the same batch (the lock of
        // continue() ended after 10 minutes, e.g. a long import on the command line) would otherwise write back an old
        // "done", and the rows of the last block would be imported again.
        return DB::transaction(function () use ($batch): int {
            $fresh = ImportBatch::query()->whereKey($batch->id)->lockForUpdate()->firstOrFail();
            $stats = (array) $fresh->stats;
            $done = (int) ($stats['done'] ?? 0);
            $last = (array) ($stats['attempt'] ?? []);
            $count = ($last['done'] ?? null) === $done ? (int) ($last['count'] ?? 0) + 1 : 1;
            $stats['attempt'] = ['done' => $done, 'count' => $count];
            $fresh->forceFill(['stats' => $stats])->save();
            $batch->setRawAttributes($fresh->getAttributes(), true);

            return $count;
        });
    }

    /**
     * Acts as who started the batch for its blocks: the token (REST, MCP) or the person (import page); nobody for the command
     * line. Returns why the import may not go on, if the starter may not import any more.
     */
    private function actAsStarter(ImportBatch $batch): ?string
    {
        if ($batch->api_token_id !== null) {
            $token = ApiToken::query()->with('person')->find($batch->api_token_id);
            $owner = $token?->person;
            // Its scopes were checked when it started the import (import:write, or people:write for POST /people).
            if ($token === null || $owner === null || ! $token->isUsable() || ($token->mcp && Settings::get('ai_processing', 'none') === 'none')) {
                return 'The API token that started this import may not be used any more (revoked or expired).';
            }
            ApiContext::set($token, (((array) $batch->pending)['channel'] ?? 'api') === 'mcp');
            Auth::setUser($owner);

            return null;
        }
        ApiContext::set(null);
        if ($batch->created_by_id !== null) {
            RequestMemo::forget(); // Asked now, under the lock of this block: never what was known about the starter before it.
            $person = Person::query()->find($batch->created_by_id);
            if ($person === null || ! $person->mayLogIn() || ! Permissions::allows($person, 'people', 'edit')) {
                return 'The person who started this import may not import people any more.';
            }
            Auth::setUser($person);

            return null;
        }
        Auth::forgetUser(); // the command line

        return null;
    }

    /** The batches that wait for their next blocks, for the cron job: returns the rows imported. */
    public function continueRunning(TimeBudget $budget): int
    {
        $done = 0;
        foreach (ImportBatch::query()->where('status', self::RUNNING)->orderBy('id')->get() as $batch) {
            $before = (int) ($batch->stats['done'] ?? 0);
            $after = $this->continue($batch, $budget); // at least one block
            $done += (int) ($after->stats['done'] ?? 0) - $before;
            if ($budget->over()) {
                break;
            }
        }

        return $done;
    }

    /**
     * One block of rows of a running batch (in the transaction of the caller); the last one finishes the batch. Returns the
     * batch as it is now.
     */
    private function block(ImportBatch $batch): ImportBatch
    {
        $batch = ImportBatch::query()->whereKey($batch->id)->lockForUpdate()->firstOrFail();
        if ($batch->status !== self::RUNNING) {
            return $batch;
        }
        $pending = (array) $batch->pending;
        $stats = (array) $batch->stats;
        $rows = (array) ($pending['rows'] ?? []);
        $families = (array) ($pending['families'] ?? []);
        $this->batch = $batch;
        $this->guardians = array_map(intval(...), (array) ($pending['guardians'] ?? []));
        $this->familyGuardians = [];
        foreach ((array) ($pending['family_guardians'] ?? []) as $family => $id) {
            $this->familyGuardians[(string) $family] = is_numeric($id) ? (int) $id : 0;
        }
        $this->rowsWithoutFamily = (int) ($pending['without_family'] ?? 0);
        $this->fromWebling = (bool) ($pending['webling'] ?? false);
        $from = (int) ($stats['done'] ?? 0);
        $to = min(count($rows), $from + self::BLOCK);
        $hints = self::counts($batch)['hints'];
        for ($i = $from; $i < $to; $i++) {
            $row = $this->normalise((array) $rows[$i]);
            $messages = $this->validate($row, $batch->source);
            if ($messages !== []) {
                $stats['skipped']++;
                $stats['errors'][] = ['row' => $i + 1, 'messages' => $messages];

                continue;
            }
            $row[self::FAMILY_GIVEN] = filled($row['family'] ?? null);
            $row['family'] ??= $families[$i] ?? null;
            $this->rowMessages = [];
            $created = $this->importRow($row, $batch->source);
            $stats[$created ? 'created' : 'updated']++;
            if (($messages = $this->rowMessages()) !== []) {
                $hints++;
                $stats['errors'][] = ['row' => $i + 1, 'messages' => $messages];
            }
        }
        $stats['done'] = $to;
        $stats['hints'] = $hints;
        if ($to < count($rows)) {
            $pending['guardians'] = $this->guardians;
            $pending['family_guardians'] = $this->familyGuardians;
            $pending['without_family'] = $this->rowsWithoutFamily;
            $batch->forceFill(['stats' => $stats, 'pending' => $pending])->save();

            return $batch;
        }
        unset($stats['attempt']);
        $batch->forceFill(['stats' => $stats, 'pending' => null, 'status' => 'imported'])->save();
        Audit::record('import.batch_imported', $batch, null, ['source' => $batch->source, 'created' => $stats['created'], 'updated' => $stats['updated'], 'skipped' => $stats['skipped']]);
        app(Webhooks::class)->emit('import.finished', ['batch' => $batch->id, 'source' => $batch->source, 'created' => $stats['created'], 'updated' => $stats['updated'], 'skipped' => $stats['skipped']]);

        return $batch;
    }

    /**
     * Rolls a batch back: created records are deleted, updated ones restored – only if none of them was
     * changed after the import.
     */
    public function rollback(ImportBatch $batch): void
    {
        if (! in_array($batch->status, ['imported', self::RUNNING, 'failed'], true)) {
            throw new RuntimeException('This batch was already rolled back.');
        }
        // A batch that is still running stops first: no block may follow the rollback (0.45).
        $lock = Cache::lock('import-batch-'.$batch->id, 600);
        if (! $lock->get()) {
            throw new RuntimeException('This batch is being imported right now; try again in a minute.');
        }
        try {
            // Read again under the lock: a second rollback that read the batch before the first one ended must not restore
            // the old values once more.
            if ($batch->refresh()->status === 'rolled_back') {
                throw new RuntimeException('This batch was already rolled back.');
            }
            $this->rollbackStopped($batch);
        } finally {
            $lock->release();
        }
    }

    private function rollbackStopped(ImportBatch $batch): void
    {
        $records = DB::table('import_records')->where('import_batch_id', $batch->id)->orderByDesc('id')->get();
        foreach ($records as $record) {
            $model = $this->model((string) $record->model_type, (int) $record->model_id);
            $updated = $model?->getAttribute('updated_at');
            if ($updated instanceof Carbon && $updated->gt($batch->updated_at?->copy()->addSeconds(5) ?? now())) {
                throw new RuntimeException('Record '.class_basename((string) $record->model_type).' #'.$record->model_id.' was changed after the import; roll back by hand.');
            }
        }
        DB::transaction(function () use ($batch, $records) {
            foreach ($records as $record) {
                if ($record->model_type === self::FIELD_RECORD) {
                    $this->restoreFields((int) $record->model_id, (array) json_decode((string) $record->before, true));

                    continue;
                }
                $model = $this->model((string) $record->model_type, (int) $record->model_id);
                if ($model === null) {
                    continue;
                }
                if ($record->action === 'created') {
                    $model->delete();
                } elseif ($record->before !== null) {
                    $model->timestamps = false; // keep the restored updated_at, so older batches can still be rolled back
                    $model->forceFill((array) json_decode((string) $record->before, true))->saveQuietly();
                }
            }
            DB::table('external_ids')->whereIn('id', DB::table('import_records')->where('import_batch_id', $batch->id)->where('model_type', 'external_id')->pluck('model_id'))->delete();
            $batch->forceFill(['status' => 'rolled_back', 'rolled_back_at' => now(), 'pending' => null])->save();
            Audit::record('import.batch_rolled_back', $batch);
        });
    }

    /** @param  array<string, mixed>  $row */
    private function importRow(array $row, string $source): bool
    {
        $person = $this->find($row, $source);
        $created = $person === null;
        // Every person has its own address; the address of a child's row is also the one of its new legal guardians.
        $address = array_filter(['street' => $row['street'] ?? null, 'postal_code' => $row['postal_code'] ?? null, 'city' => $row['city'] ?? null,
            'country' => Countries::normalise($row['country'] ?? null)], fn ($v) => $v !== null && $v !== '');
        $attributes = array_filter([
            'first_name' => $row['first_name'], 'last_name' => $row['last_name'], 'birth_date' => $row['birth_date'] ?? null,
            'gender' => $row['gender'] ?? null, 'notes' => $row['notes'] ?? null,
        ], fn ($v) => $v !== null && $v !== '') + $address;
        $fieldValues = $this->fieldValues($row);
        // A number from the file is taken as it is: no automatic number is given out for that field first.
        $numbered = array_values(array_filter(array_map(fn (int|string $id) => (int) $id, array_keys($fieldValues)), fn (int $id) => $this->customFields['#'.$id]?->type === 'auto_number'));
        if ($person === null) {
            $person = PersonFields::withoutNumbers($numbered, fn () => Person::query()->create($attributes));
            $this->recordCreated($person);
        } else {
            $this->recordUpdated($person);
            $person->fill($attributes)->save();
        }
        if (! empty($row['source_id'])) {
            $this->externalId($source, (string) $row['source_id'], $person);
        }
        // Before the membership of the row, which gives out the automatic numbers the file does not bring.
        $this->importFields($person, $fieldValues);

        // Exactly one legal guardian: the first one of the row; a further one becomes an emergency contact of the
        // child (name, phone, e-mail address), without access.
        $given = array_values(array_filter([1, 2], fn (int $n) => ! empty($row["guardian{$n}_first_name"]) || ! empty($row["guardian{$n}_email"])));
        $isChild = $given !== [];
        // The address of an adult is its login address, unless another person logs in with it already. A child is reached
        // through its legal guardian: the address of its row is not stored, and the row says so.
        $this->contacts($person, $isChild ? null : ($row['email'] ?? null), $row['mobile'] ?? null);
        if ($isChild && filled($row['email'] ?? null)) {
            $this->rowMessages[] = self::childEmailNote();
        }
        if ($isChild) {
            $given = $this->familyFirst($row, $given);
            $guardian = $this->guardian($row, $given[0], $person);
            $family = isset($row['family']) && is_scalar($row['family']) ? (string) $row['family'] : null;
            if ($family !== null) {
                $this->familyGuardians[$family] ??= $guardian->id;
            }
            try {
                app(Guardianships::class)->add($person, $guardian, 'import');
                if ($address !== [] && $guardian->street === null && $guardian->city === null) {
                    $this->recordUpdated($guardian);
                    $guardian->forceFill($address)->save(); // not linked: the address of the row is not its address
                }
            } catch (RuntimeException $e) {
                $this->rowMessages[] = $guardian->fullName().': '.$e->getMessage();
            }
            foreach (array_slice($given, 1) as $n) {
                $this->secondParent($person, $row, $n);
            }
        }
        // By post: as the row says; without a value suggested for a new person nobody else gets the mails of.
        $post = $row['postal_mail'] ?? null;
        if (Letters::used() && (is_bool($post) || ($created && ! $isChild && empty($row['email'])))) {
            $person->forceFill(['postal_mail' => is_bool($post) ? $post : true])->save();
        }
        $this->groups($person, (string) ($row['groups'] ?? ''));
        $this->membership($person, $row);
        $this->feePaidUntil($person, $row['fee_paid_until'] ?? null);
        $this->participations($person, (string) ($row['participations'] ?? ''));

        return $created;
    }

    /**
     * The legal guardians of the rows of one family in another order (row 1: Alex, Sam; row 2: Sam, Alex)
     * – the guardian already chosen for the family comes first, so that the children get the same one (one family, sibling
     * discount) and the other becomes the emergency contact. Without a family, or a guardian not chosen yet, the order of the
     * row stays.
     *
     * @param  array<string, mixed>  $row
     * @param  list<int>  $given
     * @return non-empty-list<int>
     */
    private function familyFirst(array $row, array $given): array
    {
        $family = isset($row['family']) && is_scalar($row['family']) ? (string) $row['family'] : null;
        $chosen = $family !== null ? ($this->familyGuardians[$family] ?? null) : null;
        if ($chosen !== null) {
            foreach ($given as $index => $n) {
                if ($index > 0 && ($this->guardians[$this->guardianKey($row, $n, $family)] ?? null) === $chosen) {
                    return [$n, ...array_values(array_diff($given, [$n]))];
                }
            }
        }

        return $given !== [] ? $given : [1];
    }

    /**
     * What identifies a legal guardian of the file: its e-mail address, else its name within the family of the row (the column
     * "family", or the one Kasmin found by e-mail or phone) – two families can have a legal guardian of the same name (0.33.1).
     *
     * @param  array<string, mixed>  $row
     */
    private function guardianKey(array $row, int $n, string $family): string
    {
        $text = fn (string $key): string => isset($row[$key]) && is_scalar($row[$key]) ? trim((string) $row[$key]) : '';
        $email = EmailAddress::normalise($text("guardian{$n}_email"));
        $last = $text("guardian{$n}_last_name") !== '' ? $text("guardian{$n}_last_name") : $text('last_name');

        return $email !== '' ? 'mail:'.$email : 'name:'.Str::lower($text("guardian{$n}_first_name").'|'.$last.'|'.$family);
    }

    /**
     * The legal guardian of a row: the one of this file so far, else a person with its e-mail address, else – for a guardian
     * without one – the legal guardian the child already has with this name (the same file imported again), a person with its
     * mobile number and first name, or the one an earlier import of the same source and family created (a file in parts);
     * a new person only when none of them fits.
     *
     * @param  array<string, mixed>  $row
     */
    private function guardian(array $row, int $n, Person $child): Person
    {
        $first = trim((string) ($row["guardian{$n}_first_name"] ?? ''));
        $last = trim((string) ($row["guardian{$n}_last_name"] ?? '')) ?: (string) $row['last_name'];
        $email = EmailAddress::normalise((string) ($row["guardian{$n}_email"] ?? ''));
        $mobile = self::telephone($row, "guardian{$n}_mobile");
        $key = $this->guardianKey($row, $n, isset($row['family']) && is_scalar($row['family']) ? (string) $row['family'] : 'row-'.(++$this->rowsWithoutFamily));
        // Between two blocks (minutes with the cron job) the person may have been anonymised: then not again.
        if (isset($this->guardians[$key]) && ($known = Person::query()->whereNull('anonymised_at')->find($this->guardians[$key])) !== null) {
            return $known;
        }
        $person = null;
        if ($email !== '') {
            $person = Person::query()->whereHas('contactPoints', fn ($q) => $q->where('type', 'email')->where('value', $email))
                ->when($first !== '', fn ($q) => $q->where('first_name', $first))->first();
        }
        $name = ['first_name' => $first !== '' ? $first : '?', 'last_name' => $last];
        // The child has this legal guardian already: the row is imported again.
        if ($person === null && $child->exists) {
            $person = $child->guardians()->whereNull('anonymised_at')->where($name)->first();
        }
        if ($person === null && $email === '' && $mobile !== '' && $first !== '') {
            $person = Person::query()->whereNull('anonymised_at')->where($name)->whereHas('contactPoints', fn ($q) => $q->where('type', 'phone')->where('value', $mobile))->first();
        }
        $family = ($row[self::FAMILY_GIVEN] ?? false) === true && is_scalar($row['family'] ?? null) ? (string) $row['family'] : null;
        $source = $this->batch?->source;
        $familyKey = $family !== null && $source !== null ? mb_substr('guardian:'.mb_strtolower($family.'|'.$first.'|'.$last), 0, 191) : null;
        if ($person === null && $familyKey !== null) {
            $id = DB::table('external_ids')->where('source', $source)->where('source_id', $familyKey)->where('model_type', self::GUARDIAN_ID)->value('model_id');
            $person = is_numeric($id) ? Person::query()->whereNull('anonymised_at')->find((int) $id) : null;
        }
        if ($person === null) {
            $person = Person::query()->create(['first_name' => $first !== '' ? $first : '?', 'last_name' => $last]);
            $this->recordCreated($person);
        }
        if ($familyKey !== null && $email === '') {
            $this->keepId($source, $familyKey, self::GUARDIAN_ID, $person->id);
        }
        $this->contacts($person, $email ?: null, $mobile !== '' ? $mobile : null);

        $this->guardians[$key] = (int) $person->id;

        return $person;
    }

    /**
     * A further legal guardian of the row: an emergency contact of the child, once.
     *
     * @param  array<string, mixed>  $row
     */
    private function secondParent(Person $child, array $row, int $n): void
    {
        $first = trim((string) ($row["guardian{$n}_first_name"] ?? $row["guardian{$n}_name"] ?? ''));
        $name = mb_substr(trim($first.' '.(trim((string) ($row["guardian{$n}_last_name"] ?? '')) ?: (string) $row['last_name'])), 0, 120);
        $phone = self::telephone($row, "guardian{$n}_mobile");
        $email = EmailAddress::normalise((string) ($row["guardian{$n}_email"] ?? ''));
        // An emergency contact has a name and a phone number, as everywhere else (portal, person page, REST, MCP): otherwise it
        // could not be saved again. The row says what was left out (notes()).
        if ($first === '' || $phone === '') {
            $this->rowMessages[] = self::secondParentNote($n);

            return;
        }
        if ($child->emergencyContacts()->where('name', $name)->exists()) {
            return;
        }
        if ($child->emergencyContacts()->count() >= EmergencyContacts::MAX) {
            $this->rowMessages[] = "{$name}, {$phone}: the child has ".EmergencyContacts::MAX.' emergency contacts already – not added';

            return;
        }
        // Never without the contact because of its number: one that is none is kept as the file has it, and the row names it. What does not fit into the
        // field for the number stands in the note as well.
        if (! PhoneNumber::valid($phone)) {
            $this->rowMessages[] = self::phoneNote($phone);
        }
        $contact = $child->emergencyContacts()->create(['name' => $name, 'relation' => (string) __('forms.legal_guardian'), 'phone' => mb_substr($phone, 0, PhoneNumber::MAX),
            'note' => mb_strlen($phone) > PhoneNumber::MAX ? mb_substr($phone, 0, 250) : null,
            'email' => $email !== '' ? mb_substr($email, 0, 254) : null, 'sort' => (int) $child->emergencyContacts()->max('sort') + 1]);
        $this->recordCreated($contact);
    }

    /** @param  array<string, mixed>  $row */
    private static function isChildRow(array $row): bool
    {
        return filled($row['guardian1_first_name'] ?? null) || filled($row['guardian1_email'] ?? null) || filled($row['guardian2_first_name'] ?? null) || filled($row['guardian2_email'] ?? null);
    }

    /**
     * A telephone number of a row as it is stored (PhoneNumber::normalise()).
     *
     * @param  array<string, mixed>  $row
     */
    private static function telephone(array $row, string $field): string
    {
        return PhoneNumber::normalise(is_scalar($row[$field] ?? null) ? (string) $row[$field] : '');
    }

    /** A number that is none is kept as the file has it, so that nothing is lost; the row says so, before and after the import, and somebody corrects it. */
    private static function phoneNote(string $value): string
    {
        return "telephone number \"{$value}\" is not a clean one (only digits, spaces and / ( ) - . , a + only at the beginning, at most ".PhoneNumber::MAX.' characters) – kept as it is, please correct it';
    }

    private static function phoneKeptNote(string $value, string $stored): string
    {
        return "telephone number \"{$value}\" is not a clean one – the person keeps the number {$stored}";
    }

    private static function childEmailNote(): string
    {
        return 'email of a child row is not stored: a child is reached through its legal guardian (guardian1_email) – left out';
    }

    private static function secondParentNote(int $n): string
    {
        return "guardian{$n} is no emergency contact of the child without guardian{$n}_first_name and guardian{$n}_mobile – left out";
    }

    /**
     * The one e-mail address and mobile number of the person. A different value replaces the stored one – except a
     * confirmed address (only the person changes it, in the portal) and an address another person has: the row says so.
     */
    private function contacts(Person $person, mixed $email, mixed $mobile): void
    {
        foreach (['email' => EmailAddress::normalise((string) $email), 'phone' => PhoneNumber::normalise(is_scalar($mobile) ? (string) $mobile : '')] as $type => $value) {
            $point = $value !== '' ? $person->contactPoints()->where('type', $type)->first() : null;
            if ($value === '' || $point?->value === $value) {
                continue;
            }
            if ($type === 'phone' && ! PhoneNumber::valid($value)) {
                // A good number the person has already is worth more than one that has to be corrected.
                $keep = $point !== null && PhoneNumber::valid($point->value);
                $this->rowMessages[] = $keep ? self::phoneKeptNote($value, $point->value) : self::phoneNote($value);
                if ($keep) {
                    continue;
                }
                if (mb_strlen($value) > 254 && ! str_contains((string) $person->notes, $value)) {
                    ContactDetails::note($person, (string) __('admin.person.mobile'), [$value]); // longer than the field: complete in the notes
                }
            }
            if ($type === 'email') {
                $problem = match (true) {
                    Logins::takenByOther($value, $person->id) => "e-mail address {$value} belongs to another person – not stored",
                    $point?->verified_at !== null => "e-mail address {$value} differs from the confirmed address of the person – not changed (the person changes it in the portal)",
                    ! Logins::tokenMayAdd($person->id) => "e-mail address {$value}: a person with a role for the admin interface gets a new address only in the admin interface – not changed",
                    default => null,
                };
                if ($problem !== null) {
                    $this->rowMessages[] = $problem;

                    continue;
                }
            }
            if ($point === null) {
                $this->recordCreated($person->contactPoints()->create(['type' => $type, 'value' => mb_substr($value, 0, 254)]));
            } else {
                $this->recordUpdated($point);
                $point->update(['value' => mb_substr($value, 0, 254)]);
            }
        }
    }

    private function groups(Person $person, string $names): void
    {
        foreach (array_filter(array_map(trim(...), explode(',', $names))) as $name) {
            $group = Group::query()->firstOrCreate(['name' => $name], ['kind' => 'manual']);
            if ($group->kind !== 'manual') {
                // Only rows from Webling get here (validate() refuses the others): skipped, with the note in the row.
                $this->rowMessages[] = self::calculatedGroupNote($name, $group->kind);

                continue;
            }
            if ($group->wasRecentlyCreated) {
                $this->recordCreated($group);
            }
            GroupMembers::join($group, $person->id, 'import', trigger: false);
        }
    }

    /**
     * The memberships of a row: the columns membership_type, membership_start and membership_end, and every entry of the column
     * memberships ("type:first day:last day;…", for a history such as 2015–2018 and from 2021).
     *
     * Imported again, a row changes what it says and nothing else: membership_type with its days corrects the latest lasting
     * membership of the type (an earlier one that has ended stays, a later first day after its end is a new one); an entry of
     * memberships is the membership of the type with the same first day. A last day ends it, an empty one leaves it as it is.
     *
     * @param  array<string, mixed>  $row
     */
    private function membership(Person $person, array $row): void
    {
        foreach ($this->membershipEntries($row) as $entry) {
            try {
                $type = self::membershipType($entry['type']) ?? self::typeForDays(['membership_start' => $entry['start'], 'membership_end' => $entry['end']]);
            } catch (ValidationException) {
                continue; // reported by the check of the row
            }
            if ($type === null) {
                continue;
            }
            try {
                $this->importMembership($person, $type, $entry['start'], $entry['end'], $entry['history']);
            } catch (ValidationException $e) {
                $this->rowMessages[] = ($entry['history'] ? 'memberships ' : 'membership_type ').$type->label().': '.collect($e->errors())->flatten()->first();
            }
        }
    }

    /** @throws ValidationException */
    private function importMembership(Person $person, MembershipType $type, ?string $startsOn, ?string $endsOn, bool $history): void
    {
        $same = $person->memberships()->lasting()->where('membership_type_id', $type->id);
        $known = $history ? ($startsOn !== null ? $same->whereDate('starts_on', $startsOn)->first() : null)
            : $same->latest('starts_on')->orderByDesc('id')->first();
        // Ended before the first day of the row: a new membership of the type, not a correction of the old one.
        if (! $history && $known !== null && $startsOn !== null && ($ended = self::day($known->getAttribute('ends_on'))) !== null
            && $ended < Carbon::parse($startsOn)->subDay()->toDateString()) {
            $known = null;
        }
        if ($known !== null) {
            $from = $startsOn ?? (string) self::day($known->getAttribute('starts_on'));
            $until = $endsOn ?? self::day($known->getAttribute('ends_on'));
            if ($from !== self::day($known->getAttribute('starts_on')) || $until !== self::day($known->getAttribute('ends_on'))) {
                $this->recordUpdated($known);
                Memberships::change($known, $from, $until);
            }

            return;
        }
        // The rules of every other way in: at most one membership per person on any day; one of another type that runs on
        // the first day ends the day before (a change of the type) – its old days are kept for the rollback.
        $startsOn ??= LocalTime::today()->toDateString();
        foreach (Memberships::plan($person, $type, $startsOn, $endsOn) as $ending) {
            $this->recordUpdated($ending);
        }
        $this->recordCreated(Memberships::add($person, $type, $startsOn, $endsOn, 0, 1)); // imported members have joined before: no joining fee
    }

    /**
     * "Fee paid until" of the row on the latest lasting membership of the person (after the memberships of the row): the fee
     * runs leave that year and every earlier one out. Empty leaves it as it is; a person without a membership gets a note.
     */
    private function feePaidUntil(Person $person, mixed $value): void
    {
        $year = self::year($value);
        if ($year === null) {
            return;
        }
        $membership = $person->memberships()->lasting()->latest('starts_on')->orderByDesc('id')->first();
        if ($membership === null) {
            $this->rowMessages[] = 'fee_paid_until: the person has no membership to set it on';

            return;
        }
        if ($membership->fee_paid_until === $year) {
            return;
        }
        $this->recordUpdated($membership);
        try {
            Memberships::setFeePaidUntil($membership, $year);
        } catch (ValidationException $e) {
            $first = collect($e->errors())->flatten()->first();
            $this->rowMessages[] = 'fee_paid_until: '.(is_string($first) ? $first : 'refused');
        }
    }

    /** A year of the column fee_paid_until ("2026", also "2026.0" of a spreadsheet), or null when the cell is empty or no year. */
    private static function year(mixed $value): ?int
    {
        $text = is_scalar($value) ? trim((string) $value) : '';

        return preg_match('/^(\d{4})(\.0+)?$/', $text, $m) === 1 ? (int) $m[1] : null;
    }

    /** A date of a model as YYYY-MM-DD, or null. */
    private static function day(mixed $value): ?string
    {
        return $value instanceof \DateTimeInterface ? $value->format('Y-m-d') : null;
    }

    /**
     * @param  array<string, mixed>  $row
     * @return list<array{type: string|null, start: string|null, end: string|null, history: bool}>
     */
    private function membershipEntries(array $row): array
    {
        $text = fn (mixed $value): ?string => is_scalar($value) && trim((string) $value) !== '' ? trim((string) $value) : null;
        $entries = [];
        if ($text($row['membership_type'] ?? null) !== null || $text($row['membership_start'] ?? null) !== null || $text($row['membership_end'] ?? null) !== null) {
            $entries[] = ['type' => $text($row['membership_type'] ?? null), 'start' => $text($row['membership_start'] ?? null), 'end' => $text($row['membership_end'] ?? null), 'history' => false];
        }
        foreach (self::names($row['memberships'] ?? null, ';') as $entry) {
            [$type, $start, $end] = array_pad(array_map(trim(...), explode(':', $entry, 3)), 3, '');
            $entries[] = ['type' => $text($type), 'start' => $start !== '' ? ($this->date($start) ?? $start) : null, 'end' => $end !== '' ? ($this->date($end) ?? $end) : null, 'history' => true];
        }

        return $entries;
    }

    /**
     * The events an entry of the column participations names: by its id (see GET /events), else by its exact title. More than one:
     * the title is not enough (an event of every year), the row is refused.
     *
     * @return list<Event>
     */
    private static function eventsNamed(string $ref): array
    {
        $byId = Event::query()->where('public_id', $ref)->first();

        return $byId !== null ? [$byId] : array_values(Event::query()->where('title', $ref)->oldest('starts_at')->limit(2)->get()->all());
    }

    /** Historical participations "Event id or title:role:status;…"; the event must exist. */
    private function participations(Person $person, string $value): void
    {
        foreach (array_filter(array_map(trim(...), explode(';', $value))) as $entry) {
            [$title, $role, $status] = array_pad(array_map(trim(...), explode(':', $entry)), 3, null);
            $events = self::eventsNamed((string) $title);
            $event = count($events) === 1 ? $events[0] : null;
            if ($event === null || Participation::query()->where('event_id', $event->id)->where('person_id', $person->id)->exists()) {
                continue;
            }
            // The role by its name or id; without one the first role of the kind participant.
            $known = $role !== null && $role !== '' ? EventRole::findIn($event, $role, 'participations') : $event->roles()->orderBy('sort')->orderBy('id')->get()->firstWhere('kind', 'participant');
            if ($known === null) {
                $this->rowMessages[] = "participations: the event {$event->title} has no role ".($role !== null && $role !== '' ? "\"{$role}\"" : 'for participants').' – not stored';

                continue;
            }
            $participation = Participation::query()->create([
                'event_id' => $event->id, 'person_id' => $person->id, 'role_key' => $known->role_key,
                'status' => in_array($status, Participation::STATUSES, true) ? $status : 'attended', 'registered_at' => $event->starts_at,
            ]);
            $this->recordCreated($participation);
        }
    }

    /** @param  array<string, mixed>  $row */
    private function find(array $row, string $source): ?Person
    {
        if (! empty($row['source_id'])) {
            $id = DB::table('external_ids')->where('source', $source)->where('source_id', (string) $row['source_id'])->where('model_type', (new Person)->getMorphClass())->value('model_id');
            if ($id !== null) {
                return Person::query()->find((int) $id);
            }
        }
        if (! empty($row['birth_date'])) {
            return Person::query()->where('first_name', $row['first_name'])->where('last_name', $row['last_name'])->whereDate('birth_date', (string) $row['birth_date'])->first();
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $raw
     * @return array<string, mixed>
     */
    private function normalise(array $raw): array
    {
        $row = [];
        foreach (self::FIELDS as $field) {
            $value = $raw[$field] ?? null;
            // Every cell without spaces, line breaks and invisible characters at its ends (also no-break spaces
            // and the byte order mark of a spreadsheet, which trim() keeps).
            $row[$field] = is_string($value) ? TrimInput::text($value) : $value;
        }
        foreach (['birth_date', 'membership_start', 'membership_end'] as $field) {
            if (! empty($row[$field])) {
                $row[$field] = $this->date((string) $row[$field]) ?? $row[$field];
            }
        }
        // Full guardian names in one field ("First Last"): the last word is the last name.
        foreach ([1, 2] as $n) {
            $full = trim((string) ($row["guardian{$n}_name"] ?? ''));
            if ($full !== '' && empty($row["guardian{$n}_first_name"])) {
                $parts = preg_split('/\s+/', $full) ?: [$full];
                $row["guardian{$n}_last_name"] = ($row["guardian{$n}_last_name"] ?? null) ?: (count($parts) > 1 ? array_pop($parts) : null);
                $row["guardian{$n}_first_name"] = implode(' ', $parts);
            }
        }
        foreach ($raw as $key => $value) {
            if (str_starts_with((string) $key, self::FIELD_PREFIX)) {
                $row[(string) $key] = is_string($value) ? TrimInput::text($value) : $value;
            }
        }
        $row['email'] = ! empty($row['email']) ? EmailAddress::normalise((string) $row['email']) : null;
        $row['postal_mail'] = self::yesNo($row['postal_mail'] ?? null);
        $row['gender'] = self::gender($row['gender'] ?? null);

        return $row;
    }

    /** The gender of a cell as Kasmin keeps it (female, male, diverse, unspecified); an unknown value stays as it is for the check. */
    private static function gender(mixed $value): mixed
    {
        if (! is_string($value) || $value === '') {
            return $value === '' ? null : $value;
        }
        $text = mb_strtolower(trim($value));
        foreach (self::GENDERS as $gender => $other) {
            if ($text === $gender || in_array($text, $other, true) || $text === mb_strtolower((string) __('admin.genders.'.$gender))) {
                return $gender;
            }
        }

        return $value;
    }

    /** A yes or no of a cell ("yes", "ja", "1", "x", true / "no", "nein", "0", false); null for an empty or unknown one. */
    private static function yesNo(mixed $value): ?bool
    {
        if (is_bool($value) || $value === null) {
            return $value;
        }
        $text = mb_strtolower(trim((string) $value));

        return match (true) {
            in_array($text, ['1', 'yes', 'ja', 'x', 'true', 'y', 'j'], true) => true,
            in_array($text, ['0', 'no', 'nein', 'false', 'n'], true) => false,
            default => null,
        };
    }

    /**
     * @param  array<string, mixed>  $row
     * @return list<string>
     */
    private function validate(array $row, string $source): array
    {
        $messages = [];
        if (empty($row['first_name']) || empty($row['last_name'])) {
            $messages[] = 'first_name and last_name are required';
        }
        foreach (['birth_date', 'membership_start', 'membership_end'] as $field) {
            if (! empty($row[$field]) && $this->date((string) $row[$field]) === null) {
                $messages[] = "{$field} is not a date";
            }
        }
        if (filled($row['fee_paid_until'] ?? null)) {
            $year = self::year($row['fee_paid_until']);
            if ($year === null || $year < 1900 || $year > Memberships::feePaidUntilMax()) {
                $messages[] = 'fee_paid_until is no year from 1900 to '.Memberships::feePaidUntilMax();
            }
        }
        foreach (self::LENGTHS as $field => $max) {
            if (is_scalar($row[$field] ?? null) && mb_strlen((string) $row[$field]) > $max) {
                $messages[] = "{$field} is longer than {$max} characters";
            }
        }
        if (filled($row['gender'] ?? null) && ! array_key_exists((string) (is_scalar($row['gender']) ? $row['gender'] : ''), self::GENDERS)) {
            $messages[] = 'gender is none of female, male, diverse, unspecified (also f, w, m, d, x and the words of the admin interface)';
        }
        if (filled($row['postal_code'] ?? null) && preg_match('/^[A-Za-z0-9 -]+$/', is_scalar($row['postal_code']) ? (string) $row['postal_code'] : '') !== 1) {
            $messages[] = 'postal_code may contain only letters, digits, spaces and hyphens';
        }
        foreach (self::names($row['groups'] ?? null, ',') as $name) {
            if (mb_strlen($name) > 150) {
                $messages[] = 'the group name "'.mb_substr($name, 0, 30).'…" is longer than 150 characters';
            }
        }
        foreach (['email', 'guardian1_email', 'guardian2_email'] as $field) {
            if (! empty($row[$field]) && filter_var($row[$field], FILTER_VALIDATE_EMAIL) === false) {
                $messages[] = "{$field} is not an e-mail address";
            }
        }
        // Only valid codes, so that every address can be shown and printed with its country.
        $country = Countries::normalise($row['country'] ?? null);
        if ($country !== null && ! Countries::valid($country)) {
            $messages[] = 'country "'.mb_substr($country, 0, 10).'" is not a country code (ISO 3166-1 alpha-2, two letters, e.g. AT)';
        }
        if (! Children::used() && (! empty($row['guardian1_first_name']) || ! empty($row['guardian1_email']) || ! empty($row['guardian2_first_name']) || ! empty($row['guardian2_email']))) {
            $messages[] = 'legal guardians are not used (setting use_children): leave the guardian columns empty';
        }
        foreach ($row as $key => $value) {
            if (! str_starts_with($key, self::FIELD_PREFIX) || $value === null || $value === '' || $value === []) {
                continue;
            }
            $ref = substr($key, strlen(self::FIELD_PREFIX));
            $field = $this->customField($ref);
            if ($field === null) {
                $messages[] = "unknown custom field {$ref}";
            } elseif (! PersonFields::editableNow($field)) {
                $messages[] = "custom field {$field->name}: no right to change it";
            } else {
                try {
                    $cell = $this->cell($field, $value);
                    app(PersonFields::class)->normalise($field, $cell, $this->before($row, $source, $field, $cell));
                } catch (InvalidArgumentException $e) {
                    $messages[] = "custom field {$field->name}: ".$e->getMessage();
                }
            }
        }
        // The members of a group with rules (or of the participants of an event) are calculated – a row that
        // names one is refused, instead of putting the person in by hand until the next recalculation takes it out again.
        // Not from Webling – there the group is skipped with a note (calculatedGroupNote()).
        foreach ($this->fromWebling ? [] : $this->calculatedGroups($row) as $name => $kind) {
            $messages[] = "group \"{$name}\" is a group with rules (".($kind === 'event' ? 'participants of an event' : 'by rules')
                .'): its members are calculated, the import cannot add anybody – remove it from groups';
        }
        foreach (self::names($row['participations'] ?? null, ';') as $entry) {
            $title = trim(explode(':', $entry)[0]);
            if (count(self::eventsNamed($title)) > 1) {
                $messages[] = "participations: several events have the title \"{$title}\" – give the id of the event instead (see list_events)";
            }
        }
        foreach ($this->membershipEntries($row) as $entry) {
            $column = $entry['history'] ? 'memberships' : 'membership_type';
            if ($entry['type'] !== null) {
                try {
                    if (self::membershipType($entry['type']) === null) {
                        $messages[] = "unknown {$column} ".$entry['type'];
                    }
                } catch (ValidationException) {
                    $messages[] = "{$column} ".$entry['type'].' is the name of several membership types';
                }
            } elseif (self::typeForDays(['membership_start' => $entry['start'], 'membership_end' => $entry['end']]) === null) {
                $messages[] = 'membership_start needs a membership type: create one first';
            }
            if ($entry['history']) {
                foreach (['start' => 'first day', 'end' => 'last day'] as $key => $what) {
                    if ($entry[$key] !== null && $this->date($entry[$key]) === null) {
                        $messages[] = "memberships: the {$what} of ".($entry['type'] ?? '?').' is not a date';
                    }
                }
                if ($entry['start'] === null) {
                    $messages[] = 'memberships: every entry needs its first day ("type:first day:last day")';
                }
            }
            if ($entry['start'] !== null && $entry['end'] !== null && $this->date($entry['end']) !== null && $this->date($entry['end']) < ($this->date($entry['start']) ?? '')) {
                $messages[] = "{$column}: the last day lies before the first day";
            }
        }

        return $messages;
    }

    /**
     * The groups of the row that are groups with rules or of the participants of an event, name => kind.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, string>
     */
    private function calculatedGroups(array $row): array
    {
        $groups = $row['groups'] ?? '';
        $found = [];
        foreach (array_filter(array_map(trim(...), explode(',', is_string($groups) ? $groups : '')), fn (string $name) => $name !== '') as $name) {
            $kind = Group::query()->where('name', $name)->value('kind');
            if (is_string($kind) && $kind !== 'manual') {
                $found[$name] = $kind;
            }
        }

        return $found;
    }

    /**
     * The entries of a cell divided by $separator, without spaces at their ends and without empty ones.
     *
     * @param  non-empty-string  $separator
     * @return list<string>
     */
    private static function names(mixed $cell, string $separator): array
    {
        return array_values(array_filter(array_map(trim(...), explode($separator, is_scalar($cell) ? (string) $cell : '')), fn (string $name) => $name !== ''));
    }

    /** The note of a row from Webling whose Webling group is a group with rules in Kasmin. */
    private static function calculatedGroupNote(string $name, string $kind): string
    {
        return "Webling group \"{$name}\" skipped: in Kasmin it is a group with rules (".($kind === 'event' ? 'participants of an event' : 'by rules')
            .'), its members are calculated – the person is imported without it';
    }

    /**
     * @param  array<string, mixed>  $row
     * @return list<string>
     */
    private function notes(array $row, ?Person $existing): array
    {
        $notes = [];
        if ($this->fromWebling) {
            foreach ($this->calculatedGroups($row) as $name => $kind) {
                $notes[] = self::calculatedGroupNote($name, $kind);
            }
        }
        if (self::isChildRow($row) && filled($row['email'] ?? null)) {
            $notes[] = self::childEmailNote();
        }
        foreach (['mobile', 'guardian1_mobile', 'guardian2_mobile'] as $field) {
            $number = self::telephone($row, $field);
            if (! PhoneNumber::valid($number)) {
                $stored = $field === 'mobile' ? $existing?->mobile : null;
                $notes[] = $stored !== null && PhoneNumber::valid($stored) ? self::phoneKeptNote($number, $stored) : self::phoneNote($number);
            }
        }
        // A further legal guardian becomes an emergency contact of the child only with a first name and a phone number.
        $given = array_values(array_filter([1, 2], fn (int $n) => ! empty($row["guardian{$n}_first_name"]) || ! empty($row["guardian{$n}_email"])));
        foreach (array_slice($given, 1) as $n) {
            if (trim((string) ($row["guardian{$n}_first_name"] ?? $row["guardian{$n}_name"] ?? '')) === '' || trim((string) ($row["guardian{$n}_mobile"] ?? '')) === '') {
                $notes[] = self::secondParentNote($n);
            }
        }
        foreach (array_filter(array_map(trim(...), explode(';', (string) ($row['participations'] ?? '')))) as $entry) {
            $title = trim(explode(':', $entry)[0]);
            if (self::eventsNamed($title) === []) {
                $notes[] = "event \"{$title}\" not found – participation skipped";
            }
        }

        return $notes;
    }

    private function date(string $value): ?string
    {
        foreach (['Y-m-d', 'd.m.Y', 'j.n.Y', 'd/m/Y'] as $format) {
            try {
                $date = Carbon::createFromFormat('!'.$format, $value);
            } catch (\Throwable) {
                continue;
            }
            if ($date !== null && $date->format($format) === $value) {
                return $date->toDateString();
            }
        }

        return null;
    }

    /** The custom field of a column: by internal key, id or exact name; null if unknown or switched off. */
    private function customField(string $ref): ?PersonField
    {
        if (! array_key_exists($ref, $this->customFields)) {
            $field = app(PersonFields::class)->findActive($ref);
            $this->customFields[$ref] = $field;
            if ($field !== null) {
                $this->customFields['#'.$field->id] = $field;
            }
        }

        return $this->customFields[$ref];
    }

    /**
     * Dates of custom fields also as 31.12.2027 or 31/12/2027, like the date of birth; a choice by its label, "Label: text" for one with a text, several
     * divided by ";" or commas. What is no text comes from REST and stays as it is.
     *
     * @throws InvalidArgumentException when a label fits no choice
     */
    private function cell(PersonField $field, mixed $value): mixed
    {
        return match (true) {
            ! is_string($value) => $value,
            $field->type === 'date' => $this->date(trim($value)) ?? $value,
            $field->takesChoices() => Choices::fromCell($field->choices, $value, $field->isMultiple()),
            default => $value,
        };
    }

    /**
     * What the person of the row has in the field, for a choice that is no longer offered: it stays possible for who has it, e.g. when an exported
     * list is imported again. Nobody is looked for otherwise.
     *
     * @param  array<string, mixed>  $row
     */
    private function before(array $row, string $source, PersonField $field, mixed $cell): mixed
    {
        $retired = $field->takesChoices() ? $field->choices->where('active', false)->whereIn('id', array_column(Choices::entries($cell), 'option')) : collect();
        $person = $retired->isEmpty() ? null : $this->find($row, $source);

        return $person === null ? null : app(PersonFields::class)->values($person)[$field->id] ?? null;
    }

    /**
     * The filled cells of custom fields (checked before): field id => value.
     *
     * @param  array<string, mixed>  $row
     * @return array<int, mixed>
     */
    private function fieldValues(array $row): array
    {
        $values = [];
        foreach ($row as $key => $value) {
            if (str_starts_with($key, self::FIELD_PREFIX) && $value !== null && $value !== '' && $value !== []) {
                $field = $this->customField(substr($key, strlen(self::FIELD_PREFIX)));
                if ($field !== null) {
                    try {
                        $values[$field->id] = $this->cell($field, $value);
                    } catch (InvalidArgumentException $e) { // the choices were changed since the rows were checked
                        $this->rowMessages[] = "custom field {$field->name}: ".$e->getMessage();
                    }
                }
            }
        }

        return $values;
    }

    /**
     * Sets the custom fields of a row; what the person had before is kept in the batch, so a rollback restores it. A
     * value that is taken by another person (unique fields) is reported for the row and not set.
     *
     * @param  array<int, mixed>  $values
     */
    private function importFields(Person $person, array $values): void
    {
        if ($values === []) {
            return;
        }
        $this->recordFields($person, array_keys($values), PersonFieldValue::query()->where('person_id', $person->id)->whereIn('person_field_id', array_keys($values))->get()
            ->map(fn (PersonFieldValue $v) => array_diff_key($v->getAttributes(), ['id' => 1]))->values()->all());
        try {
            app(PersonFields::class)->setMany($person, $values);
        } catch (ValidationException $e) {
            array_push($this->rowMessages, ...array_values(array_map(strval(...), Arr::flatten($e->errors()))));
        }
    }

    /**
     * @param  list<int|string>  $fields
     * @param  array<int, array<string, mixed>>  $rows  the values before
     */
    private function recordFields(Person $person, array $fields, array $rows): void
    {
        DB::table('import_records')->insert(['import_batch_id' => $this->batch?->id, 'model_type' => self::FIELD_RECORD, 'model_id' => $person->id, 'action' => 'updated',
            'before' => json_encode(['fields' => $fields, 'rows' => $rows])]);
    }

    /** @param  array<string, mixed>  $snapshot  {fields: ids, rows: the values before the import} */
    private function restoreFields(int $personId, array $snapshot): void
    {
        $fields = array_map(intval(...), (array) ($snapshot['fields'] ?? []));
        app(RuleGroupRefresh::class)->mark($personId); // groups with rules on these fields
        PersonFieldValue::query()->where('person_id', $personId)->whereIn('person_field_id', $fields)->delete();
        if (Person::query()->whereKey($personId)->exists()) {
            $rows = collect((array) ($snapshot['rows'] ?? []))->map(fn (mixed $row): array => (array) $row);
            // A choice nobody had any more may have been deleted since the import: its value cannot come back.
            $choices = FieldChoice::query()->whereKey($rows->pluck('choice_id')->filter()->all())->pluck('id')->all();
            foreach ($rows as $row) {
                if (($row['choice_id'] ?? null) === null || in_array($row['choice_id'], $choices, true)) {
                    DB::table('person_field_values')->insert($row);
                }
            }
        }
    }

    private function externalId(string $source, string $sourceId, Person $person): void
    {
        $this->keepId($source, $sourceId, $person->getMorphClass(), $person->id);
    }

    /** Keeps which record an id of the source is (once); the rollback removes it again. */
    private function keepId(string $source, string $sourceId, string $type, int $modelId): void
    {
        $exists = DB::table('external_ids')->where('source', $source)->where('source_id', $sourceId)->where('model_type', $type)->exists();
        if ($exists) {
            return;
        }
        $id = DB::table('external_ids')->insertGetId(['source' => $source, 'source_id' => $sourceId, 'model_type' => $type, 'model_id' => $modelId, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('import_records')->insert(['import_batch_id' => $this->batch?->id, 'model_type' => 'external_id', 'model_id' => $id, 'action' => 'created']);
    }

    private function recordCreated(Model $model): void
    {
        DB::table('import_records')->insert(['import_batch_id' => $this->batch?->id, 'model_type' => $model::class, 'model_id' => $model->getKey(), 'action' => 'created']);
    }

    private function recordUpdated(Model $model): void
    {
        // The fields of the login are never copied, nor restored by a rollback (0.34).
        $before = $model instanceof Person ? array_diff_key($model->getAttributes(), array_flip(Person::LOGIN_FIELDS)) : $model->getAttributes();
        DB::table('import_records')->insert(['import_batch_id' => $this->batch?->id, 'model_type' => $model::class, 'model_id' => $model->getKey(), 'action' => 'updated', 'before' => json_encode($before)]);
    }

    private function model(string $type, int $id): ?Model
    {
        if (! class_exists($type) || ! is_subclass_of($type, Model::class)) {
            return null;
        }

        return $type::query()->find($id);
    }

    /**
     * The membership type of a row: its name (exact, upper and lower case do not matter) or its id.
     *
     * @throws ValidationException when several types have the name
     */
    private static function membershipType(mixed $value): ?MembershipType
    {
        return is_scalar($value) && trim((string) $value) !== '' ? Records::find(MembershipType::query(), trim((string) $value), 'membership_type') : null;
    }

    /**
     * A row with a day of joining or leaving but without a type: the days are a membership all the same – nothing else keeps them –, of
     * the first membership type of the list (the standard content: regular member).
     *
     * @param  array<string, mixed>  $row
     */
    private static function typeForDays(array $row): ?MembershipType
    {
        return blank($row['membership_start'] ?? null) && blank($row['membership_end'] ?? null) ? null : MembershipType::query()->orderBy('sort')->orderBy('id')->first();
    }
}
