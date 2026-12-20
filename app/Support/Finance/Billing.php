<?php

namespace App\Support\Finance;

use App\Models\Event;
use App\Models\EventInstallment;
use App\Models\EventPrice;
use App\Models\EventRole;
use App\Models\InvoiceLine;
use App\Models\Participation;
use App\Models\Person;
use App\Support\LocalTime;
use App\Support\People\Children;
use App\Support\People\EventMemberships;
use App\Support\People\Families;
use App\Support\People\Guardianships;
use App\Support\Settings;
use Illuminate\Support\Collection;

/**
 * What a paying person has to pay for one instalment of an event: the single source for new invoices and corrections.
 *
 * Who pays (P38, 0.44): for a minor registered by its legal guardian that legal guardian, otherwise the person itself.
 * Everything one person pays for in an event is one invoice per instalment. The sibling discount counts the children of
 * the family – the children of the same legal guardian – as it was on the first day of the event.
 */
class Billing
{
    /** Participants that are invoiced. */
    public const BILLED = ['registered', 'confirmed', 'offered', 'attended', 'no_show'];

    public function __construct(private readonly SiblingDiscounts $discounts) {}

    /**
     * Whether a legal guardian pays: a minor registered by legal guardians. Who registered itself, or is of legal age,
     * pays itself (PE05, PE05a).
     */
    public static function byGuardian(Participation $participation): bool
    {
        $person = $participation->person;
        $adult = ($person?->ageAt($participation->event?->starts_at) ?? 0) >= Settings::int('guardian_until_age');

        return $person !== null && ! $participation->isOwn() && ! $adult;
    }

    /** Who pays for a participation: the legal guardian of the child (P38) or the person itself. */
    public static function payer(Participation $participation): ?Person
    {
        $person = $participation->person;

        return $person !== null && self::byGuardian($participation) ? (Guardianships::guardianOf($person) ?? $person) : $person;
    }

    /** The invoice group of a participation: the paying person. */
    public static function groupKey(Participation $participation): string
    {
        return 'payer:'.(self::payer($participation)->id ?? 0);
    }

    /**
     * The participations of the event that count for the sibling discount of these participants: the minors registered by
     * legal guardians in the same families (the children of one legal guardian, P38). Without children and legal guardians
     * (V6) there are no siblings.
     *
     * @param  Collection<int, Participation>  $participations
     * @param  Collection<int, Participation>|null  $all  the invoiced participations of the event, if already loaded
     * @param  array<int, int>|null  $keys  family keys of their people, if already known
     * @return Collection<int, Participation>
     */
    public function siblings(Event $event, Collection $participations, ?Collection $all = null, ?array $keys = null): Collection
    {
        $mine = $participations->whereIn('status', self::BILLED)->filter(fn (Participation $p) => self::byGuardian($p))->values();
        if ($mine->isEmpty() || ! Children::used()) {
            return $mine;
        }
        $all ??= Participation::query()->where('event_id', $event->id)->whereIn('status', self::BILLED)->with('person')->get()
            ->each(fn (Participation $p) => $p->setRelation('event', $event))->toBase();
        $all = $all->whereIn('status', self::BILLED);
        $keys ??= Families::keys([...$all->pluck('person_id')->all(), ...$mine->pluck('person_id')->all()], $event->starts_at);
        $wanted = array_unique(array_map(fn (Participation $p) => $keys[$p->person_id] ?? -$p->person_id, $mine->all()));

        // The family first (a lookup), then who is registered by legal guardians (an age): a run asks this for every paying
        // person, so the age is worked out only for the own families, not for every participation of the event again.
        return $all->filter(fn (Participation $p) => in_array($keys[$p->person_id] ?? -$p->person_id, $wanted, true))
            ->filter(fn (Participation $p) => self::byGuardian($p))
            ->concat($mine)->unique('id')->values();
    }

    /** Price of a participant before discounts (PR01, PR02). */
    public function price(Event $event, Participation $participation): int
    {
        if ($participation->price_cents !== null) {
            return $participation->price_cents;
        }
        $age = $participation->person?->ageAt($event->ageReferenceDate());
        /** @var EventPrice|null $rule */
        $rule = $event->prices->first(fn (EventPrice $p) => $p->applies($participation->role_key, $age, $participation->registered_at));
        /** @var EventRole|null $role */
        $role = $event->roles->firstWhere('role_key', $participation->role_key);

        return $rule->price_cents ?? $role->price_cents ?? 0;
    }

    /**
     * The fee of the membership for the duration of the event (V3), on the invoice of the first instalment; 0 for members,
     * for a place of 0 and without such a membership.
     */
    public function eventMembershipFee(Event $event, Participation $participation): int
    {
        return EventMemberships::fee($event, $participation, $this->price($event, $participation));
    }

    /** Amount of one instalment before discounts. */
    public function base(Event $event, EventInstallment $installment, Participation $participation): int
    {
        $left = $this->price($event, $participation);
        // A membership fee that is part of the price (V3): the rest of the price is what is left after it.
        if ($event->getAttribute('membership_fee') !== 'extra') {
            $left = max(0, $left - $this->eventMembershipFee($event, $participation));
        }
        $capped = $participation->price_cents !== null; // a reduced place never costs more than its price
        foreach ($event->installments as $other) {
            if ($other->kind === 'rest') {
                continue;
            }
            $amount = $this->fixed($other);
            // A fixed instalment is a part of the price, never more: who takes part for free (e.g. the team) owes nothing,
            // and a reduced place never costs more than its price. A membership fee is owed by its own rules.
            $amount = $capped || $other->kind !== 'member' ? min($amount, max(0, $left)) : $amount;
            if ($other->is($installment)) {
                return $amount;
            }
            $left -= $amount;
        }

        return max(0, $left);
    }

    /**
     * Lines of a paying person for an instalment. Cancelled participants only appear if they were invoiced before and
     * the amount is not refunded (RF01).
     *
     * @param  Collection<int, Participation>  $participations  all that this person pays for in this event
     * @param  Collection<int, Participation>|null  $all  the invoiced participations of the event, if already loaded
     * @param  array<int, int>|null  $keys  family keys of their people, if already known
     * @return list<array{participation_id: int, person_id: int, description: string, amount_cents: int, discount_cents: int, discount_label: string|null, discount_position: int|null, membership_type_id: int|null, period: int|null, kind: string|null, member_discount_cents: int, member_discount_label: string|null}>
     */
    public function lines(Event $event, EventInstallment $installment, Collection $participations, string $locale, ?Collection $all = null, ?array $keys = null): array
    {
        $event->loadMissing('roles', 'installments', 'prices');
        $participations->each(fn (Participation $p) => $p->loadMissing('person'));
        $active = $participations->whereIn('status', self::BILLED)->values();
        $discounts = $installment->discounts_apply ? $this->discounts($event, $active, $all, $keys) : [];
        $result = [];
        $first = $this->isFirst($event, $installment);
        foreach ($active->sortBy(fn (Participation $p) => $discounts[$p->id]['position'] ?? 99) as $p) {
            if ($installment->kind === 'member' && $this->feeAlreadyBilled($event, $installment, $p)) {
                continue;
            }
            // The fee of a membership for the duration of the event, below the line of the person (V3).
            $membership = $first ? $this->membershipLine($event, $p, $locale) : null;
            $base = $this->base($event, $installment, $p);
            if ($base === 0 && $p->price_cents === null) {
                if ($membership !== null) {
                    $result[] = $membership;
                }

                continue; // nothing to pay in this instalment; a reduced place stays visible with 0
            }
            $d = $discounts[$p->id] ?? ['discount' => 0, 'position' => 0];
            [$discount, $memberDiscount] = $this->share($event, $installment, $p, $d['discount']);
            $description = trans('finance.line', ['installment' => $installment->labelText($locale), 'name' => $p->person?->fullName()], $locale);
            // The discount is its own position on the invoice (B10).
            $label = $discount > 0 ? (string) trans('finance.discount_sibling', ['position' => $d['position']], $locale) : null;
            // The member discount (V5): on the same instalments as the sibling discount, as a position of its own after it.
            $role = $event->roles->firstWhere('role_key', $p->role_key);
            $memberLabel = $role !== null && $role->member_discount_cents === 0 && $role->member_discount_percent > 0
                ? (string) trans('event_memberships.discount_line_percent', ['percent' => $role->member_discount_percent], $locale) : (string) trans('event_memberships.discount_line', [], $locale);
            $result[] = $this->line($event, $installment, $p, $description, $base - $discount - $memberDiscount, $discount, $label, $discount > 0 ? $d['position'] : null,
                memberDiscount: $memberDiscount, memberLabel: $memberLabel);
            if ($membership !== null) {
                $result[] = $membership;
            }
        }
        foreach ($participations->where('status', 'cancelled') as $p) {
            $billed = $this->billedLine($installment, $p);
            // The fee of a membership for the duration stays as long as the instalment is not paid back (V3) – unless the
            // registration was cancelled before the first day (RL7): then the membership never applied and is deleted, and its
            // fee goes with it, also from an instalment that is not refundable.
            $membership = $this->billedLine($installment, $p, 'event_membership');
            if ($membership !== null && ! $this->refunded($event, $installment, $p) && ! self::cancelledBeforeStart($event, $p)) {
                $result[] = array_merge($this->line($event, $installment, $p, $membership->description, $membership->amount_cents, kind: 'event_membership'),
                    ['membership_type_id' => $membership->membership_type_id, 'period' => $membership->period]);
            }
            if ($billed === null) {
                continue;
            }
            if (! $this->refunded($event, $installment, $p)) {
                $result[] = $this->line($event, $installment, $p, $billed->description, $billed->amount_cents, $billed->discount_cents, $billed->discount_label, $billed->discount_position, $billed->kind,
                    (int) $billed->member_discount_cents, $billed->member_discount_label);
            } elseif ($event->cancellation_fee_cents > 0 && $this->feeInstallment($event)?->is($installment)) {
                // Marked, so that the accounting books it as a cancellation fee.
                $result[] = $this->line($event, $installment, $p, trans('finance.cancellation_fee', ['name' => $p->person?->fullName()], $locale), $event->cancellation_fee_cents, kind: 'cancellation_fee');
            }
        }

        return $result;
    }

    /**
     * The sibling discounts: the children registered by legal guardians count with their whole family.
     *
     * @param  Collection<int, Participation>  $active
     * @param  Collection<int, Participation>|null  $all
     * @param  array<int, int>|null  $keys
     * @return array<int, array{position: int, discount: int}>
     */
    private function discounts(Event $event, Collection $active, ?Collection $all, ?array $keys): array
    {
        // Each family counts its own positions (an invoice may hold children of families that are no longer linked).
        $siblings = $this->siblings($event, $active, $all, $keys)->whereNull('price_cents')->values();
        $keys ??= Families::keys($siblings->pluck('person_id')->all(), $event->starts_at);
        $discounts = [];
        foreach ($siblings->groupBy(fn (Participation $p) => $keys[$p->person_id] ?? -$p->person_id) as $family) {
            $discounts += $this->discounts->compute($event, $family->values());
        }

        return $discounts;
    }

    /**
     * What an instalment takes of the two discounts of a participant. Each discount is one amount for the whole event, so the
     * instalments that take discounts share it in the order of the payment plan: a later one takes only what the earlier
     * ones could not hold, and the sum over all instalments is never more than the discount.
     *
     *   sibling discount 25.00, deposit 10.00 and balance 410.00, both with discounts:  deposit 10.00 − 10.00, balance 410.00 − 15.00
     *
     * Worked out from the plan as it is now, not from what was invoiced: an invoice that no longer fits is corrected.
     *
     * @return array{0: int, 1: int} the sibling discount and the member discount of this instalment
     */
    private function share(Event $event, EventInstallment $installment, Participation $p, int $sibling): array
    {
        if (! $installment->discounts_apply) {
            return [0, 0];
        }
        $member = $this->memberDiscount($event, $p);
        foreach ($event->installments as $other) {
            $current = $other->is($installment);
            // A membership fee invoiced elsewhere is no line here, so it holds nothing.
            if (! $other->discounts_apply || (! $current && $other->kind === 'member' && $this->feeAlreadyBilled($event, $other, $p))) {
                continue;
            }
            $base = $this->base($event, $other, $p);
            $takenSibling = min($base, $sibling);
            $takenMember = min($base - $takenSibling, $member);
            if ($current) {
                return [$takenSibling, $takenMember];
            }
            $sibling -= $takenSibling;
            $member -= $takenMember;
        }

        return [0, 0];
    }

    /** Is the instalment paid back after a cancellation (RF01)? */
    public function refunded(Event $event, EventInstallment $installment, Participation $participation): bool
    {
        if (! $installment->refundable) {
            return false;
        }
        if ($installment->refund_until_days === null) {
            return true;
        }
        $cancelled = $participation->cancelled_at ?? LocalTime::now();

        return $cancelled->toDateString() <= $event->starts_at->copy()->subDays($installment->refund_until_days)->toDateString();
    }

    /** Whether the registration was cancelled before the first day of the event (RL7: its membership for the duration never applied). */
    public static function cancelledBeforeStart(Event $event, Participation $participation): bool
    {
        return ($participation->cancelled_at ?? LocalTime::today())->toDateString() < $event->starts_at->toDateString();
    }

    /** The cancellation fee is charged once, with the last refundable instalment. */
    private function feeInstallment(Event $event): ?EventInstallment
    {
        return $event->installments->where('refundable', true)->last();
    }

    private function fixed(EventInstallment $installment): int
    {
        return $installment->kind === 'member' ? (int) $installment->membershipType?->fee_cents : (int) $installment->amount_cents;
    }

    private function feeAlreadyBilled(Event $event, EventInstallment $installment, Participation $p): bool
    {
        // The yearly fee only: a joining fee (V18) is a line of its own. Review of package 18 (152B): a fee waived counts as paid.
        return InvoiceLine::query()->where('person_id', $p->person_id)->where('membership_type_id', $installment->membership_type_id)
            ->where('period', (int) $event->starts_at->format('Y'))->whereNull('kind')
            ->whereHas('invoice', fn ($q) => $q->where('type', 'invoice')->where(fn ($q) => $q->whereNotIn('status', ['cancelled', 'corrected'])->orWhere('fee_waived', true))
                ->where(fn ($q) => $q->whereNull('event_id')->orWhere('event_id', '!=', $event->id)))->exists();
    }

    /** The line of the valid invoice, if the participant was invoiced for this instalment (the membership for the event: $kind event_membership). */
    private function billedLine(EventInstallment $installment, Participation $p, ?string $kind = null): ?InvoiceLine
    {
        return InvoiceLine::query()->where('participation_id', $p->id)
            ->when($kind === null, fn ($q) => $q->where(fn ($q) => $q->whereNull('kind')->orWhere('kind', '!=', 'event_membership')), fn ($q) => $q->where('kind', $kind))
            ->whereHas('invoice', fn ($q) => $q->where('installment_id', $installment->id)->where('type', 'invoice')->whereNotIn('status', ['cancelled', 'corrected']))
            ->latest('id')->first();
    }

    /** The first instalment of the payment plan: its invoice carries the fee of a membership for the duration (V3). */
    private function isFirst(Event $event, EventInstallment $installment): bool
    {
        return $event->installments->sortBy([['sort', 'asc'], ['id', 'asc']])->first()?->is($installment) === true;
    }

    /**
     * The fee of the membership for the duration of the event as its own line (V3), booked on the income account of the type.
     *
     * @return array{participation_id: int, person_id: int, description: string, amount_cents: int, discount_cents: int, discount_label: string|null, discount_position: int|null, membership_type_id: int|null, period: int|null, kind: string|null, member_discount_cents: int, member_discount_label: string|null}|null
     */
    private function membershipLine(Event $event, Participation $p, string $locale): ?array
    {
        $fee = $this->eventMembershipFee($event, $p);
        $type = $fee > 0 ? EventMemberships::typeOf($p) : null;
        if ($type === null) {
            return null;
        }
        $description = (string) trans('event_memberships.line', ['type' => $type->label(), 'name' => $p->person?->fullName()], $locale);

        return ['participation_id' => $p->id, 'person_id' => $p->person_id, 'description' => $description, 'amount_cents' => $fee, 'discount_cents' => 0,
            'discount_label' => null, 'discount_position' => null, 'membership_type_id' => $type->id, 'period' => (int) $event->starts_at->format('Y'), 'kind' => 'event_membership',
            'member_discount_cents' => 0, 'member_discount_label' => null];
    }

    /** @return array{participation_id: int, person_id: int, description: string, amount_cents: int, discount_cents: int, discount_label: string|null, discount_position: int|null, membership_type_id: int|null, period: int|null, kind: string|null, member_discount_cents: int, member_discount_label: string|null} */
    private function line(Event $event, EventInstallment $installment, Participation $p, string $description, int $amount, int $discount = 0, ?string $label = null, ?int $position = null, ?string $kind = null, int $memberDiscount = 0, ?string $memberLabel = null): array
    {
        $member = $installment->kind === 'member';

        return [
            'participation_id' => $p->id, 'person_id' => $p->person_id, 'description' => $description, 'amount_cents' => $amount,
            'discount_cents' => $discount, 'discount_label' => $label, 'discount_position' => $position, 'membership_type_id' => $member ? $installment->membership_type_id : null,
            'period' => $member ? (int) $event->starts_at->format('Y') : null, 'kind' => $kind,
            'member_discount_cents' => $memberDiscount, 'member_discount_label' => $memberDiscount !== 0 ? $memberLabel : null, // V5
        ];
    }

    /**
     * The member discount of a participation (V5): for whom has a running membership of a yearly type on the day of the
     * registration – an amount, or a percentage of the price. None for a reduced place, whose price is set by hand.
     */
    public function memberDiscount(Event $event, Participation $participation): int
    {
        $role = $event->roles->firstWhere('role_key', $participation->role_key);
        if ($role === null || $participation->price_cents !== null || ($role->member_discount_cents === 0 && $role->member_discount_percent === 0)
            || ! EventMemberships::isMember($participation->person_id, $participation->registered_at)) {
            return 0;
        }

        return $role->member_discount_cents > 0 ? $role->member_discount_cents : (int) round($this->price($event, $participation) * $role->member_discount_percent / 100);
    }
}
