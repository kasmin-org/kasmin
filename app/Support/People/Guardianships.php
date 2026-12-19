<?php

namespace App\Support\People;

use App\Models\Person;
use App\Support\Audit\Audit;
use App\Support\Auth\Permissions;
use App\Support\LocalTime;
use App\Support\Settings;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Links child ↔ legal guardian (P38, 0.44), the same rules for the admin interface, the portal, the import, REST and MCP:
 * - every child has **exactly one** legal guardian in Kasmin: it registers, pays, changes the data and the safety sheet and
 *   sees the child in the portal; the other legal guardian is an emergency contact of the child, without access;
 * - only the administration changes the legal guardian of a child (change()): the child and its future invoices go to the
 *   new person, issued invoices stay; the old guardianship ends yesterday, the new one starts today (audit log);
 * - nobody is the legal guardian of itself or of its own legal guardian, and nobody gets a legal guardian from the age at
 *   which guardianships end.
 *
 * The table guardianships keeps the history (ended guardianships, e.g. at the age limit or after a change); at most one
 * guardianship of a child runs at a time.
 *
 *   before                       change(Sam, Robin)         after
 *   Alex ── Sam (runs)           ───────────────────▶       Alex ─╳─ Sam (ended yesterday)
 *                                                           Robin ── Sam (from today, pays from now on)
 */
class Guardianships
{
    /**
     * Makes $guardian the legal guardian of $child. Returns false if it is already. Refused while the child has another
     * legal guardian: only the administration changes it (change()). An ended guardianship of the same two people starts
     * again.
     */
    public function add(Person $child, Person $guardian, string $source): bool
    {
        $this->check($child, $guardian, $source);

        return DB::transaction(function () use ($child, $guardian, $source) {
            Person::query()->whereKey($child->id)->lockForUpdate()->firstOrFail();
            $current = self::guardianId($child->id);
            if ($current === $guardian->id) {
                return false;
            }
            if ($current !== null) {
                throw new RuntimeException((string) __('people.guardianship.taken', ['name' => Person::query()->find($current)?->fullName() ?? '?']));
            }
            $this->link($child, $guardian, null);
            Audit::record('guardian.added', $guardian, null, ['child_id' => $child->id, 'children' => 1, 'source' => $source]);

            return true;
        });
    }

    /**
     * The administration changes the legal guardian of a child (P38): the guardianship of the old one ends yesterday, the
     * new one runs from today. Invoices issued so far stay with the old legal guardian; the next ones go to the new one.
     * Returns false if $guardian is the legal guardian already. A child without a legal guardian simply gets one.
     */
    public function change(Person $child, Person $guardian, string $source): bool
    {
        $this->check($child, $guardian, $source);

        return DB::transaction(function () use ($child, $guardian, $source) {
            Person::query()->whereKey($child->id)->lockForUpdate()->firstOrFail();
            $old = self::guardianId($child->id);
            if ($old === $guardian->id) {
                return false;
            }
            if ($old !== null) {
                self::endRunning($child->id);
            }
            $this->link($child, $guardian, $old !== null ? LocalTime::today()->toDateString() : null);
            Audit::record('guardian.changed', $child, ['guardian_id' => ['old' => $old, 'new' => $guardian->id]], ['source' => $source]);

            return true;
        });
    }

    /** Ends the guardianship today; both stay people. The child then pays for itself until it gets a legal guardian again. */
    public function end(Person $child, Person $guardian, string $source): void
    {
        DB::transaction(function () use ($child, $guardian, $source) {
            Person::query()->whereKey($child->id)->lockForUpdate()->firstOrFail();
            DB::table('guardianships')->where(['guardian_id' => $guardian->id, 'child_id' => $child->id])
                ->where(fn ($q) => $q->whereNull('ends_on')->orWhereDate('ends_on', '>=', LocalTime::today()->toDateString()))
                ->update(['ends_on' => LocalTime::today()->subDay()->toDateString(), 'updated_at' => now()]);
            Audit::record('guardianship.ended', $child, null, ['reason' => $source, 'guardian_id' => $guardian->id]);
        });
    }

    /**
     * The legal guardian of a person – who registers it, pays for it and sees it in the portal; null for a person without
     * one (it pays for itself).
     */
    public static function guardianOf(Person $child): ?Person
    {
        // Lists load the running legal guardian with the people (relation guardians, the same condition): one is the one.
        if ($child->relationLoaded('guardians') && $child->guardians->count() === 1) {
            return $child->guardians->first();
        }
        $id = self::guardianId($child->id);
        if ($id === null) {
            return null;
        }
        $loaded = $child->relationLoaded('guardians') ? $child->guardians->firstWhere('id', $id) : null;

        return $loaded instanceof Person ? $loaded : Person::query()->find($id);
    }

    /** The id of the running legal guardian of a person, or null. */
    public static function guardianId(int $childId): ?int
    {
        $id = DB::table('guardianships')->where('child_id', $childId)
            ->where(fn ($q) => $q->whereNull('ends_on')->orWhereDate('ends_on', '>=', LocalTime::today()->toDateString()))
            ->orderByDesc('id')->value('guardian_id');

        return $id !== null ? (int) $id : null;
    }

    /**
     * The rules of every link, before the lock: not itself, not too old, never over somebody with an administrative role, and
     * nobody but an administrator makes itself the legal guardian of a child (it would see the safety sheet in the portal) –
     * in the admin interface, the import, REST and MCP alike. The portal is the exception: there a person adds its own new
     * child (source "portal").
     */
    private function check(Person $child, Person $guardian, string $source): void
    {
        Children::ensureUsed();
        if ($guardian->is($child)) {
            throw new RuntimeException((string) __('people.guardianship.self'));
        }
        if ($child->birth_date !== null && ($child->ageAt() ?? 0) >= Settings::int('guardian_until_age')) {
            throw new RuntimeException((string) __('people.guardianship.too_old'));
        }
        // A legal guardian sees and changes the data of the child in the portal: never over somebody with an administrative
        // role, unless an administrator links them.
        $person = Auth::user();
        if ($person instanceof Person && ! $person->isAdministrator() && Permissions::administrative($child)) {
            throw new RuntimeException((string) __('roles.contact_protected'));
        }
        if ($source !== 'portal' && $person instanceof Person && ! $person->isAdministrator() && $guardian->is($person)) {
            throw new RuntimeException((string) __('people.guardianship.not_yourself'));
        }
    }

    /** Links the two (inside the transaction, with the child locked). */
    private function link(Person $child, Person $guardian, ?string $startsOn): void
    {
        if (self::guardianId($guardian->id) === $child->id) {
            throw new RuntimeException((string) __('people.guardianship.circle'));
        }
        $pair = ['guardian_id' => $guardian->id, 'child_id' => $child->id];
        DB::table('guardianships')->where($pair)->exists()
            ? DB::table('guardianships')->where($pair)->update(['starts_on' => $startsOn, 'ends_on' => null, 'updated_at' => now()])
            : DB::table('guardianships')->insert($pair + ['starts_on' => $startsOn, 'created_at' => now(), 'updated_at' => now()]);
        app(RuleGroupRefresh::class)->mark([$child->id, $guardian->id]); // the rule "newsletter only" reads the family (N11)
    }

    private static function endRunning(int $childId): void
    {
        DB::table('guardianships')->where('child_id', $childId)
            ->where(fn ($q) => $q->whereNull('ends_on')->orWhereDate('ends_on', '>=', LocalTime::today()->toDateString()))
            ->update(['ends_on' => LocalTime::today()->subDay()->toDateString(), 'updated_at' => now()]);
    }
}
