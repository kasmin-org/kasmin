<?php

use App\Models\Person;
use App\Support\Language;
use App\Support\System\UpgradeReport;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * N3 (decision 200B): every person has exactly one e-mail address and one mobile number; they are used for the login,
 * information and invoices. Up to now a person could have any number of addresses and numbers, each with purposes
 * (login, information, invoices, emergency) and a primary one.
 *
 * Nothing is lost:
 *   - e-mail: the address with the purpose "login" stays (the confirmed one first, as the login chose it); a person without
 *     one keeps the primary, otherwise the first address – unless another person keeps that address (an address is the
 *     login of one person only), then the next one;
 *   - mobile: the primary number stays, otherwise the first one;
 *   - every other address and number is written into the new notes of the person (with its purposes) and into the audit
 *     log (person.contacts_reduced), then removed. The report of the update says how many people and entries.
 *
 * Then the purposes and the primary flag go, and the database allows one entry per person and kind. Running it again finds
 * nothing to do (the column "purposes" is gone after the first complete run; each person is done in a transaction).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('contact_points') || ! Schema::hasTable('people')) {
            return;
        }
        if (! Schema::hasColumn('people', 'notes')) {
            Schema::table('people', fn (Blueprint $table) => $table->text('notes')->nullable());
        }
        if (Schema::hasColumn('contact_points', 'purposes')) {
            $this->reduce();
            Schema::table('contact_points', fn (Blueprint $table) => $table->dropColumn(['purposes', 'is_primary']));
        }
        if (collect(Schema::getIndexes('contact_points'))->doesntContain(fn (array $index) => $index['unique'] === true && $index['columns'] === ['person_id', 'type'])) {
            Schema::table('contact_points', fn (Blueprint $table) => $table->unique(['person_id', 'type']));
        }
    }

    private function reduce(): void
    {
        $text = fn (mixed $value): string => is_scalar($value) ? (string) $value : '';
        /** @var array<int, list<array{id: int, type: string, value: string, purposes: list<string>, primary: bool, verified: string}>> $byPerson */
        $byPerson = [];
        foreach (DB::table('contact_points')->select(['id', 'person_id', 'type', 'value', 'purposes', 'is_primary', 'verified_at'])->orderBy('person_id')->orderBy('id')->get() as $row) {
            $purposes = json_decode($text($row->purposes ?? null) !== '' ? $text($row->purposes) : '[]', true);
            $byPerson[(int) $text($row->person_id)][] = [
                'id' => (int) $text($row->id), 'type' => $text($row->type), 'value' => $text($row->value),
                'purposes' => array_values(array_filter(is_array($purposes) ? $purposes : [], is_string(...))),
                'primary' => (bool) $text($row->is_primary), 'verified' => $text($row->verified_at ?? null),
            ];
        }
        // First the login addresses: they are unique already (0.34), the confirmed one first; then the other people, in the
        // order of their numbers.
        $keep = [];
        $taken = [];
        foreach ($byPerson as $person => $points) {
            $logins = array_values(array_filter($points, fn (array $p) => $p['type'] === 'email' && in_array('login', $p['purposes'], true)));
            usort($logins, fn (array $a, array $b) => [$a['verified'] === '', $a['verified'], ! $a['primary'], $a['id']] <=> [$b['verified'] === '', $b['verified'], ! $b['primary'], $b['id']]);
            foreach ($logins as $login) {
                if (! isset($taken[mb_strtolower($login['value'])])) {
                    $keep[$person]['email'] = $login['id'];
                    $taken[mb_strtolower($login['value'])] = $person;
                    break;
                }
            }
        }
        foreach ($byPerson as $person => $points) {
            usort($points, fn (array $a, array $b) => [! $a['primary'], $a['id']] <=> [! $b['primary'], $b['id']]);
            foreach ($points as $point) {
                $value = mb_strtolower($point['value']);
                if ($point['type'] === 'email' && ! isset($keep[$person]['email']) && ! isset($taken[$value])) {
                    $keep[$person]['email'] = $point['id'];
                    $taken[$value] = $person;
                } elseif ($point['type'] !== 'email' && ! isset($keep[$person]['phone'])) {
                    $keep[$person]['phone'] = $point['id'];
                }
            }
        }

        $locale = $this->locale();
        $people = 0;
        $entries = 0;
        $withCategory = Schema::hasColumn('audit_events', 'category');
        foreach ($byPerson as $person => $points) {
            $removed = array_values(array_filter($points, fn (array $p) => ! in_array($p['id'], $keep[$person] ?? [], true)));
            if ($removed === []) {
                continue;
            }
            DB::transaction(function () use ($person, $removed, $keep, $locale, $withCategory, $text): void {
                $lines = array_map(fn (array $p) => '- '.$text(__('people.contacts_moved.'.($p['type'] === 'email' ? 'email' : 'mobile'), [], $locale)).': '.$p['value']
                    .($p['purposes'] !== [] ? ' ('.implode(', ', array_map(fn (string $purpose) => $text(__('admin.purposes.'.$purpose, [], $locale)), $p['purposes'])).')' : ''), $removed);
                $note = $text(__('people.contacts_moved.note', ['date' => now()->toDateString()], $locale))."\n".implode("\n", $lines);
                $before = $text(DB::table('people')->where('id', $person)->value('notes'));
                DB::table('people')->where('id', $person)->update(['notes' => trim($before."\n\n".$note)]);
                $ids = array_map(fn (array $p) => $p['id'], $removed);
                // A pending change of an address now replaces the one address of the person.
                if (Schema::hasTable('email_changes')) {
                    DB::table('email_changes')->whereIn('contact_point_id', $ids)->update(['contact_point_id' => $keep[$person]['email'] ?? null]);
                }
                DB::table('contact_points')->whereIn('id', $ids)->delete();
                DB::table('audit_events')->insert([
                    'occurred_at' => now(), 'actor_type' => 'system', 'actor_id' => null, 'action' => 'person.contacts_reduced',
                    'subject_type' => Person::class, 'subject_id' => $person,
                    'changes' => json_encode(['removed' => array_map(fn (array $p) => ['type' => $p['type'], 'value' => $p['value'], 'purposes' => $p['purposes'], 'primary' => $p['primary'], 'confirmed' => $p['verified'] !== ''], $removed)]),
                    'meta' => null, 'request_id' => null,
                ] + ($withCategory ? ['category' => 'people'] : []));
            });
            $people++;
            $entries += count($removed);
        }
        if ($people > 0) {
            UpgradeReport::add('contacts_reduced', ['people' => $people, 'entries' => $entries]);
        }
    }

    /** The language of the installation for the notes (the settings may not be readable yet on an old installation). */
    private function locale(): string
    {
        try {
            return Language::current();
        } catch (Throwable) {
            $locale = config('app.locale');

            return is_string($locale) ? $locale : 'de';
        }
    }
};
