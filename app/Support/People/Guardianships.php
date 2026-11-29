<?php

namespace App\Support\People;

use App\Models\Person;
use App\Models\User;
use App\Support\Audit\Audit;
use App\Support\Auth\Permissions;
use App\Support\Settings;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Links child ↔ legal guardian and the paying legal guardian of a child (R2, 0.34), the same rules for the admin
 * interface, the portal, REST and MCP:
 * - at most max_guardians (global setting, 3 by default) running legal guardians per child; no exception per child;
 * - nobody is the legal guardian of itself or of its own legal guardian, and nobody gets legal guardians from the age at
 *   which guardianships end;
 * - every child has exactly one paying legal guardian: the first one linked (in the portal: who added or registered the
 *   child), changed by the administration or a legal guardian; when that guardianship ends, the next one pays.
 */
class Guardianships
{
    /**
     * Makes $guardian a legal guardian of $child. Returns false if it already is one. An ended guardianship of the same two
     * people starts again.
     */
    public function add(Person $child, Person $guardian, string $source): bool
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
        $user = Auth::user();
        if ($user instanceof User && ! $user->hasAnyRole(['administrator']) && Permissions::administrative($child)) {
            throw new RuntimeException((string) __('roles.contact_protected'));
        }

        return DB::transaction(function () use ($child, $guardian, $source) {
            Person::query()->whereKey($child->id)->lockForUpdate()->firstOrFail();
            if (self::active($guardian->id, $child->id)) {
                return false;
            }
            if (self::active($child->id, $guardian->id)) {
                throw new RuntimeException((string) __('people.guardianship.circle'));
            }
            if (count(self::guardianIds($child->id)) >= Settings::int('max_guardians')) {
                throw new RuntimeException((string) __('people.guardianship.full', ['max' => Settings::int('max_guardians')]));
            }
            $pair = ['guardian_id' => $guardian->id, 'child_id' => $child->id];
            DB::table('guardianships')->where($pair)->exists()
                ? DB::table('guardianships')->where($pair)->update(['ends_on' => null, 'updated_at' => now()])
                : DB::table('guardianships')->insert($pair + ['created_at' => now(), 'updated_at' => now()]);
            self::repairPayer($child->refresh()); // the first legal guardian pays until somebody chooses another one
            Audit::record('guardian.added', $guardian, null, ['child_id' => $child->id, 'children' => 1, 'source' => $source]);

            return true;
        });
    }

    /** Ends the guardianship today; the guardian stays a person. If it paid for the child, the next legal guardian pays. */
    public function end(Person $child, Person $guardian, string $source): void
    {
        DB::transaction(function () use ($child, $guardian, $source) {
            Person::query()->whereKey($child->id)->lockForUpdate()->firstOrFail();
            DB::table('guardianships')->where(['guardian_id' => $guardian->id, 'child_id' => $child->id])
                ->where(fn ($q) => $q->whereNull('ends_on')->orWhereDate('ends_on', '>=', now()->toDateString()))
                ->update(['ends_on' => now()->subDay()->toDateString(), 'updated_at' => now()]);
            self::repairPayer($child->refresh());
            Audit::record('guardianship.ended', $child, null, ['reason' => $source, 'guardian_id' => $guardian->id]);
        });
    }

    /** Sets the paying legal guardian of a child: one of its running legal guardians. */
    public function setPayer(Person $child, Person $payer, string $source): void
    {
        DB::transaction(function () use ($child, $payer, $source) {
            Person::query()->whereKey($child->id)->lockForUpdate()->firstOrFail();
            if (! self::active($payer->id, $child->id)) {
                throw new RuntimeException((string) __('people.payer.not_a_guardian'));
            }
            $before = $child->payer_id;
            if ((int) $before === $payer->id) {
                return;
            }
            $child->forceFill(['payer_id' => $payer->id])->saveQuietly();
            Audit::record('payer.changed', $child, ['payer_id' => ['old' => $before, 'new' => $payer->id]], ['source' => $source]);
        });
    }

    /**
     * The paying legal guardian of a child: the one stored, while it is a running legal guardian, else the legal guardian
     * linked first; null for a person without legal guardians (it pays itself).
     */
    public static function payerOf(Person $child): ?Person
    {
        $ids = self::guardianIds($child->id);
        if ($ids === []) {
            return null;
        }
        $id = in_array((int) $child->payer_id, $ids, true) ? (int) $child->payer_id : $ids[0];

        return $child->relationLoaded('payer') && $child->payer?->id === $id ? $child->payer : Person::query()->find($id);
    }

    /** Stores the next legal guardian as payer when the stored one is no longer a legal guardian. */
    public static function repairPayer(Person $child): void
    {
        $ids = self::guardianIds($child->id);
        if ($child->payer_id !== null && in_array((int) $child->payer_id, $ids, true)) {
            return;
        }
        $child->forceFill(['payer_id' => $ids[0] ?? null])->saveQuietly();
    }

    /**
     * Running legal guardians of a person, in the order they were linked.
     *
     * @return list<int>
     */
    public static function guardianIds(int $childId): array
    {
        return array_values(DB::table('guardianships')->where('child_id', $childId)
            ->where(fn ($q) => $q->whereNull('ends_on')->orWhereDate('ends_on', '>=', now()->toDateString()))
            ->orderBy('id')->pluck('guardian_id')->map(fn ($id) => (int) $id)->all());
    }

    private static function active(int $guardianId, int $childId): bool
    {
        return DB::table('guardianships')->where(['guardian_id' => $guardianId, 'child_id' => $childId])
            ->where(fn ($q) => $q->whereNull('ends_on')->orWhereDate('ends_on', '>=', now()->toDateString()))->exists();
    }
}
