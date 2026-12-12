<?php

namespace App\Support\People;

use App\Models\Person;
use App\Support\Audit\Audit;
use App\Support\Auth\LoginLock;
use App\Support\Auth\Logins;
use App\Support\Auth\Permissions;
use App\Support\Input\EmailAddress;
use App\Support\LocalTime;
use App\Support\Schema\Tables;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * People that are probably the same (PE10, RG04), and merging them (AD23). Nothing is ever merged automatically.
 */
class Duplicates
{
    /** What the merge chooses per field; e-mail address and mobile number since N3 (one each per person). */
    public const FIELDS = ['first_name', 'last_name', 'birth_date', 'gender', 'email', 'mobile'];

    /**
     * @return list<array{first: Person, second: Person, reason: string}>
     */
    public function all(int $limit = 100): array
    {
        $people = Person::query()->whereNull('anonymised_at')->with('contactPoints')->get();
        $dismissed = DB::table('duplicate_dismissals')->get()->mapWithKeys(fn ($d) => [$d->first_id.':'.$d->second_id => true])->all();
        $buckets = [];
        foreach ($people as $person) {
            foreach ($this->keys($person) as $key) {
                $buckets[$key][] = $person;
            }
        }
        $pairs = [];
        foreach ($buckets as $bucket) {
            foreach ($bucket as $i => $a) {
                foreach (array_slice($bucket, $i + 1) as $b) {
                    [$first, $second] = $a->id < $b->id ? [$a, $b] : [$b, $a];
                    $key = $first->id.':'.$second->id;
                    $reason = isset($pairs[$key]) || isset($dismissed[$key]) ? null : $this->reason($first, $second);
                    if ($reason !== null) {
                        $pairs[$key] = ['first' => $first, 'second' => $second, 'reason' => $reason];
                    }
                }
            }
        }

        return array_slice(array_values($pairs), 0, $limit);
    }

    /** @return list<Person> */
    public function of(Person $person): array
    {
        $others = [];
        foreach ($this->all(1000) as $pair) {
            if ($pair['first']->is($person) || $pair['second']->is($person)) {
                $others[] = $pair['first']->is($person) ? $pair['second'] : $pair['first'];
            }
        }

        return $others;
    }

    public function dismiss(Person $a, Person $b): void
    {
        DB::table('duplicate_dismissals')->insertOrIgnore(['first_id' => min($a->id, $b->id), 'second_id' => max($a->id, $b->id), 'created_at' => now(), 'updated_at' => now()]);
    }

    /**
     * Moves everything from $duplicate to $keep and deletes $duplicate. $fields: field => value to keep.
     *
     * @param  array<string, mixed>  $fields
     */
    public function merge(Person $keep, Person $duplicate, array $fields = []): void
    {
        if ($keep->is($duplicate)) {
            throw new RuntimeException('Same person');
        }
        if ($duplicate->activeRoleKeys() !== [] && array_diff($duplicate->activeRoleKeys(), $keep->activeRoleKeys()) !== []) {
            throw new RuntimeException(__('people.merge_roles')); // a merge must never give somebody more rights
        }
        // The addresses of the duplicate would become logins of the kept person.
        $user = Auth::user();
        if ($user instanceof Person && ! $user->isAdministrator() && (Permissions::administrative($keep) || Permissions::administrative($duplicate))) {
            throw new RuntimeException(__('roles.contact_protected'));
        }
        // A confirmed address is changed by the person itself (ContactPoint): a merge does not replace it.
        $chosen = $fields['email'] ?? null;
        if (array_key_exists('email', $fields) && $keep->email !== null && $chosen !== $keep->email && in_array($keep->email, Logins::confirmedAddresses($keep), true)) {
            throw new RuntimeException(__('people.merge_confirmed_address', ['address' => $keep->email]));
        }
        $both = DB::table('participations as a')->join('participations as b', fn ($j) => $j->on('a.event_id', 'b.event_id')->on('a.role_key', 'b.role_key'))
            ->where('a.person_id', $keep->id)->where('b.person_id', $duplicate->id)->pluck('b.id');
        if ($both->isNotEmpty() && DB::table('invoice_lines')->whereIn('participation_id', $both)->exists()) {
            throw new RuntimeException(__('people.merge_invoiced'));
        }
        // Exactly one legal guardian per child (P38): two records of a child with different legal guardians are not merged;
        // the administration first changes or ends one of the guardianships.
        $guardians = array_filter([Guardianships::guardianId($keep->id), Guardianships::guardianId($duplicate->id)]);
        if (count(array_unique($guardians)) > 1) {
            throw new RuntimeException(__('people.merge_guardians'));
        }
        DB::transaction(function () use ($keep, $duplicate, $fields) {
            $snapshot = array_intersect_key($duplicate->getAttributes(), array_flip([...self::FIELDS, 'id', 'public_id']));
            app(PersonFields::class)->beforeMerge($keep, $duplicate); // own fields: the kept person's value wins
            // The login (0.34): the duplicate is logged out everywhere, its links and tokens end. The kept person keeps its
            // second factor, otherwise takes the duplicate's; a lock of either stays; the later last login counts.
            LoginLock::endEverything($duplicate);
            $this->mergeLogin($keep, $duplicate);
            // N3: one e-mail address and one mobile number per person. The duplicate's go first (its links ended above); the kept
            // person keeps its own unless the merge chose the duplicate's. Whatever is not kept goes into the notes. An address
            // of the duplicate never comes along by itself: a record made by somebody else (e.g. a sign-up with the name of the
            // person) must not become a way into the kept person's login.
            $theirs = ['email' => $duplicate->email, 'mobile' => $duplicate->mobile];
            $own = ['email' => $keep->email, 'mobile' => $keep->mobile];
            DB::table('contact_points')->where('person_id', $duplicate->id)->delete();
            // A mobile number opens nothing: the kept person without one takes the duplicate's.
            if (! array_key_exists('mobile', $fields) && $own['mobile'] === null && $theirs['mobile'] !== null) {
                $fields['mobile'] = $theirs['mobile'];
            }
            $left = [];
            foreach (['email', 'mobile'] as $field) {
                $kept = array_key_exists($field, $fields) ? $fields[$field] : $own[$field];
                foreach (array_unique(array_filter([$own[$field], $theirs[$field]], fn (?string $v) => $v !== null)) as $value) {
                    if ($value !== $kept) {
                        $left[] = __('people.contacts_moved.'.$field).': '.$value;
                    }
                }
            }
            // 96A: only the tables of Kasmin, by their names without the prefix; the database names the referenced table with it.
            $people = Tables::prefix().'people';
            foreach (Tables::own() as $table) {
                foreach (Schema::getForeignKeys($table) as $fk) {
                    if ($fk['foreign_table'] === $people && count($fk['columns']) === 1) {
                        $this->move($table, $fk['columns'][0], $duplicate->id, $keep->id);
                    }
                }
            }
            foreach (['external_ids' => 'model_id', 'import_records' => 'model_id'] as $table => $column) {
                foreach (DB::table($table)->where('model_type', $duplicate->getMorphClass())->where($column, $duplicate->id)->pluck('id') as $id) {
                    $this->update($table, $column, (int) $id, $keep->id);
                }
            }
            DB::table('guardianships')->whereColumn('guardian_id', 'child_id')->delete();
            // The address: the kept person's, otherwise the duplicate's (R2).
            if (! $keep->hasAddress() && $duplicate->hasAddress()) {
                $keep->forceFill(['street' => $duplicate->street, 'postal_code' => $duplicate->postal_code, 'city' => $duplicate->city, 'country' => $duplicate->country]);
            }
            $keep->fill(array_intersect_key($fields, array_flip(self::FIELDS)));
            // The account for payouts of expense claims: the kept person's, otherwise the duplicate's.
            if (blank($keep->payout_iban) && filled($duplicate->payout_iban)) {
                $keep->payout_iban = $duplicate->payout_iban;
            }
            $keep->save();
            ContactDetails::note($keep, (string) __('people.contacts_moved.merged', ['id' => $duplicate->id, 'date' => LocalTime::today()->toDateString()]), $left);
            $duplicate->refresh();
            $duplicate->delete();
            Audit::record('person.merged', $keep, ['merged' => $snapshot]);
        });
        // Memberships, registrations, roles, groups and values moved through the query builder (G3, 0.50).
        app(RuleGroupRefresh::class)->mark((int) $keep->id);
    }

    private function mergeLogin(Person $keep, Person $duplicate): void
    {
        $login = [];
        if ($keep->two_factor_confirmed_at === null && $duplicate->two_factor_confirmed_at !== null) {
            $login += ['two_factor_secret' => $duplicate->two_factor_secret, 'two_factor_confirmed_at' => $duplicate->two_factor_confirmed_at];
        }
        if ($keep->login_locked_at === null && $duplicate->login_locked_at !== null) {
            $login += ['login_locked_at' => $duplicate->login_locked_at, 'login_locked_reason' => $duplicate->login_locked_reason, 'login_locked_by_id' => $duplicate->login_locked_by_id];
        }
        if ($keep->early_login_allowed_at === null && $duplicate->early_login_allowed_at !== null) {
            $login += ['early_login_allowed_at' => $duplicate->early_login_allowed_at, 'early_login_allowed_by_id' => $duplicate->early_login_allowed_by_id];
        }
        if ($duplicate->last_login_at !== null && ($keep->last_login_at === null || $duplicate->last_login_at->gt($keep->last_login_at))) {
            $login['last_login_at'] = $duplicate->last_login_at;
        }
        $keep->forceFill($login);
    }

    private function move(string $table, string $column, int $from, int $to): void
    {
        if (! Schema::hasColumn($table, 'id')) {
            DB::table($table)->where($column, $from)->update([$column => $to]);

            return;
        }
        foreach (DB::table($table)->where($column, $from)->pluck('id') as $id) {
            $this->update($table, $column, (int) $id, $to);
        }
    }

    /** A row that exists for both people stays at the duplicate and is deleted with it. */
    private function update(string $table, string $column, int $id, int $to): void
    {
        try {
            DB::table($table)->where('id', $id)->update([$column => $to]);
        } catch (QueryException $e) {
            if ((string) $e->getCode() !== '23000') {
                throw $e;
            }
        }
    }

    /** @return list<string> people sharing a key are compared */
    private function keys(Person $person): array
    {
        $keys = [];
        foreach ($person->contactPoints->where('type', 'email') as $point) {
            $keys[] = 'mail:'.EmailAddress::normalise((string) $point->value);
        }
        $keys[] = 'name:'.$this->plain($person->fullName());
        if ($person->birth_date !== null) {
            $keys[] = 'born:'.$person->birth_date->toDateString();
        }

        return $keys;
    }

    private function reason(Person $a, Person $b): ?string
    {
        $sameBirth = $a->birth_date !== null && $b->birth_date !== null && $a->birth_date->isSameDay($b->birth_date);
        $otherBirth = $a->birth_date !== null && $b->birth_date !== null && ! $sameBirth;
        if ($this->plain($a->fullName()) === $this->plain($b->fullName()) && ! $otherBirth) {
            return $sameBirth ? 'name_birth' : 'name';
        }
        $sounds = $this->sound($a->first_name) === $this->sound($b->first_name) && $this->sound($a->last_name) === $this->sound($b->last_name);
        if ($sounds && $sameBirth) {
            return 'sound_birth';
        }
        $mails = fn (Person $p) => $p->contactPoints->where('type', 'email')->map(fn ($c) => EmailAddress::normalise((string) $c->value))->all();

        // An address belongs to one person only (N3): two people with the same address – in another spelling, left so by the
        // update to N6 because it would otherwise have become the address of the other one – are always a pair to check,
        // whatever their names and birth dates.
        return array_intersect($mails($a), $mails($b)) !== [] ? 'mail' : null;
    }

    private function plain(string $text): string
    {
        return trim((string) preg_replace('/[^a-z]+/', ' ', Str::lower(Str::ascii($text))));
    }

    private function sound(string $text): string
    {
        $text = str_replace(' ', '', $this->plain($text));

        return (string) metaphone(strtr($text, ['ph' => 'f', 'dt' => 't', 'ck' => 'k', 'tz' => 'z', 'ey' => 'ei', 'ai' => 'ei', 'ay' => 'ei', 'th' => 't']));
    }
}
