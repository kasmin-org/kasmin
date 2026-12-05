<?php

use App\Support\System\UpgradeReport;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/*
 * Package 07: input is trimmed on every way in from now on (App\Support\Input\TrimInput); this removes the spaces, line
 * breaks and invisible characters at the beginning and end of what was stored before – names and addresses, e-mail
 * addresses and phone numbers, emergency contacts, own fields of people, form answers and the names and purposes of bank
 * lines. Text inside a value stays. The numbers go into the report of the update (UpgradeReport).
 *
 * - In blocks of CHUNK rows by id, each row written only when something changed: big tables in 128 MB, and a second run
 *   changes nothing.
 * - Encrypted answers (form responses, confidential registration answers) are decrypted and encrypted again, as their
 *   casts do; one that cannot be read with the key of the installation stays as it is and is counted.
 * - An e-mail address or a value of a unique own field that would then be the same as another one is not changed (the
 *   database would refuse it, or one login would have two people): counted, with the people, for the administrators.
 * - Not touched: public submissions (encrypted, deleted once carried out), mail templates and other texts of the
 *   administration (spaces can belong to them), secrets.
 * - Str::trim() is what TrimInput::text() does; the migration does not use the class, which may change later.
 */
return new class extends Migration
{
    private const int CHUNK = 500;

    private int $conflicts = 0;

    private int $unreadable = 0;

    /** @var array<int, true> people whose value was not changed because of a conflict */
    private array $conflictPeople = [];

    public function up(): void
    {
        if (! Schema::hasTable('people') || ! DB::table('people')->exists()) {
            return; // a new installation: nothing stored yet
        }
        $counts = [
            'people' => $this->plain('people', ['first_name', 'last_name', 'street', 'postal_code', 'city', 'country']),
            'contacts' => $this->contactPoints(),
            'emergency' => $this->plain('emergency_contacts', ['name', 'relation', 'phone', 'email', 'note']),
            'fields' => $this->fieldValues(),
            'answers' => $this->json('registration_answers', 'values', false) + $this->json('registration_answers', 'confidential', true)
                + $this->json('form_responses', 'values', true),
            'bank' => $this->plain('payments', ['payer_name', 'reference']) + $this->plain('outgoing_payments', ['name', 'reference']),
        ];
        UpgradeReport::add('trimmed', ['total' => array_sum($counts)] + $counts);
        if ($this->conflicts > 0) {
            $people = array_keys($this->conflictPeople);
            sort($people);
            UpgradeReport::add('trimmed_conflicts', ['count' => $this->conflicts, 'people' => implode(', ', array_map(fn (int $id) => '#'.$id, array_slice($people, 0, 20))).(count($people) > 20 ? ', …' : '')]);
        }
        if ($this->unreadable > 0) {
            UpgradeReport::add('trimmed_unreadable', ['count' => $this->unreadable]);
        }
    }

    /**
     * Plain text columns of a table; returns the number of values changed.
     *
     * @param  list<string>  $columns
     */
    private function plain(string $table, array $columns): int
    {
        if (! Schema::hasTable($table)) {
            return 0;
        }
        $columns = array_values(array_filter($columns, fn (string $column) => Schema::hasColumn($table, $column)));
        $changed = 0;
        DB::table($table)->select(['id', ...$columns])->orderBy('id')->chunkById(self::CHUNK, function ($rows) use ($table, $columns, &$changed): void {
            foreach ($rows as $row) {
                $update = [];
                foreach ($columns as $column) {
                    $value = $row->{$column};
                    if (is_string($value) && ($trimmed = Str::trim($value)) !== $value) {
                        $update[$column] = $trimmed;
                    }
                }
                if ($update !== []) {
                    DB::table($table)->where('id', $row->id)->update($update);
                    $changed += count($update);
                }
            }
        });

        return $changed;
    }

    /** E-mail addresses and phone numbers; an address that would then be another one of the same kind stays. */
    private function contactPoints(): int
    {
        $changed = 0;
        DB::table('contact_points')->select(['id', 'person_id', 'type', 'value'])->orderBy('id')->chunkById(self::CHUNK, function ($rows) use (&$changed): void {
            foreach ($rows as $row) {
                $value = $this->text($row->value);
                $trimmed = Str::trim($value);
                if ($trimmed === $value) {
                    continue;
                }
                if ($row->type === 'email' && DB::table('contact_points')->where('type', 'email')->where('id', '!=', $row->id)
                    ->whereRaw('lower(value) = ?', [mb_strtolower($trimmed)])->exists()) {
                    $this->conflict($row->person_id);

                    continue;
                }
                DB::table('contact_points')->where('id', $row->id)->update(['value' => $trimmed]);
                $changed++;
            }
        });

        return $changed;
    }

    /** Values of own fields; the lower-case copy of a unique field follows, and a value that is then taken stays. */
    private function fieldValues(): int
    {
        if (! Schema::hasTable('person_field_values')) {
            return 0;
        }
        $changed = 0;
        DB::table('person_field_values')->select(['id', 'person_id', 'person_field_id', 'text_value', 'unique_value'])->whereNotNull('text_value')->orderBy('id')
            ->chunkById(self::CHUNK, function ($rows) use (&$changed): void {
                foreach ($rows as $row) {
                    $value = $this->text($row->text_value);
                    $trimmed = Str::trim($value);
                    if ($trimmed === $value) {
                        continue;
                    }
                    $update = ['text_value' => $trimmed];
                    if ($row->unique_value !== null) {
                        $update['unique_value'] = mb_strtolower(mb_substr($trimmed, 0, 255));
                        if (DB::table('person_field_values')->where('person_field_id', $row->person_field_id)->where('id', '!=', $row->id)
                            ->where('unique_value', $update['unique_value'])->exists()) {
                            $this->conflict($row->person_id);

                            continue;
                        }
                    }
                    try {
                        DB::table('person_field_values')->where('id', $row->id)->update($update);
                        $changed++;
                    } catch (UniqueConstraintViolationException) {
                        $this->conflict($row->person_id); // e.g. the same value in other upper and lower case on SQLite
                    }
                }
            });

        return $changed;
    }

    /** Answers stored as JSON, plain or encrypted (encrypted:array); returns the number of rows changed. */
    private function json(string $table, string $column, bool $encrypted): int
    {
        if (! Schema::hasTable($table) || ! Schema::hasColumn($table, $column)) {
            return 0;
        }
        $changed = 0;
        DB::table($table)->select(['id', $column])->whereNotNull($column)->orderBy('id')->chunkById(self::CHUNK, function ($rows) use ($table, $column, $encrypted, &$changed): void {
            foreach ($rows as $row) {
                try {
                    $json = $encrypted ? Crypt::decryptString($this->text($row->{$column})) : $this->text($row->{$column});
                } catch (Throwable) {
                    $this->unreadable++;

                    continue;
                }
                $answers = json_decode($json, true);
                if (! is_array($answers)) {
                    continue;
                }
                $trimmed = $this->trimDeep($answers);
                if ($trimmed === $answers) {
                    continue;
                }
                $stored = (string) json_encode($trimmed);
                DB::table($table)->where('id', $row->id)->update([$column => $encrypted ? Crypt::encryptString($stored) : $stored]);
                $changed++;
            }
        });

        return $changed;
    }

    private function trimDeep(mixed $value): mixed
    {
        if (is_string($value)) {
            return Str::trim($value);
        }

        return is_array($value) ? array_map($this->trimDeep(...), $value) : $value;
    }

    private function conflict(mixed $personId): void
    {
        $this->conflicts++;
        $this->conflictPeople[is_numeric($personId) ? (int) $personId : 0] = true;
    }

    private function text(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }
};
