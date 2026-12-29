<?php

namespace App\Support\Finance;

use App\Models\Membership;
use App\Models\MembershipType;
use App\Models\Person;
use Illuminate\Support\Carbon;

/**
 * What a membership costs in a year: the yearly fee, in the year of joining by the rule of the membership type, and the
 * joining fee in yearly instalments. Only the first day of the membership counts; the last day changes nothing (a fee is per
 * started year). All amounts in cents.
 *
 * Rules for the year of joining (membership_types.first_year):
 *   full     the whole fee
 *   cutoff   joining on or after a day of the year (first_year_from, MM-DD) pays first_year_percent of it, e.g. half from 1 July
 *   monthly  the months from the month of joining to December: joining on 15 March pays 10/12
 *   none     nothing in the year of joining, the fee from the next full year
 *
 * The rules are for the yearly interval; a type that invoices per month, quarter or half year charges the months from the
 * month of joining in its first period (MembershipFees).
 */
final class FirstYearFees
{
    public const array RULES = ['full', 'cutoff', 'monthly', 'none'];

    /**
     * The yearly fee of the membership in $year, and the share as text when it is not the whole fee.
     *
     * @return array{amount: int, share: string|null}
     */
    public static function fee(MembershipType $type, Carbon $startsOn, int $year, ?string $locale = null): array
    {
        $fee = max(0, (int) $type->fee_cents);
        if ($fee === 0 || $startsOn->year !== $year) {
            return ['amount' => $fee, 'share' => null];
        }
        $rule = (string) $type->getAttribute('first_year');
        if ($rule === 'none') {
            return ['amount' => 0, 'share' => null];
        }
        if ($rule === 'cutoff') {
            $from = self::cutoff($type, $year);
            if ($from === null || $startsOn->copy()->startOfDay()->lt($from)) {
                return ['amount' => $fee, 'share' => null];
            }
            $percent = min(100, max(0, (int) $type->getAttribute('first_year_percent')));

            return ['amount' => (int) round($fee * $percent / 100), 'share' => (string) trans('memberships.share_percent', ['percent' => $percent, 'date' => $from->copy()->settings(['locale' => $locale ?? app()->getLocale()])->isoFormat((string) trans('memberships.day_format', [], $locale))], $locale)];
        }
        if ($rule === 'monthly' && $startsOn->month > 1) {
            $months = 13 - $startsOn->month;

            return ['amount' => (int) round($fee * $months / 12), 'share' => (string) trans('memberships.share_months', ['months' => $months], $locale)];
        }

        return ['amount' => $fee, 'share' => null];
    }

    /** The day of the year from which the share counts, or null for a value that is no day. */
    public static function cutoff(MembershipType $type, int $year): ?Carbon
    {
        $value = (string) $type->getAttribute('first_year_from');
        if (preg_match('/^(\d{2})-(\d{2})$/', $value, $m) !== 1 || ! checkdate((int) $m[1], (int) $m[2], 2024)) {
            return null;
        }

        // 29 February in a year without it: 1 March.
        return checkdate((int) $m[1], (int) $m[2], $year) ? Carbon::create($year, (int) $m[1], (int) $m[2]) : Carbon::create($year, 3, 1);
    }

    /**
     * The instalments of a joining fee: equal parts, the cents that do not divide in the first one. 2500.00 in 3 instalments:
     * 833.34, 833.33, 833.33.
     *
     * @return list<int>
     */
    public static function instalments(int $total, int $count): array
    {
        $count = max(1, $count);
        $total = max(0, $total);
        $part = intdiv($total, $count);
        $parts = array_fill(0, $count, $part);
        $parts[0] += $total - $part * $count;

        return $parts;
    }

    /**
     * The next instalment of the joining fee of the membership in $year that is not on a valid invoice yet (kind joining_fee),
     * at most one per year; null when none is owed. Independent of the membership fee (a joining fee has its own
     * switch).
     *
     * @param  callable(int $personId, int $typeId, int $year, ?string $kind, ?int $fromYear): int  $billed  number of lines already invoiced
     * @return array{person_id: int, membership_type_id: int, period: int, period_starts_on: null, period_ends_on: null, kind: string, amount_cents: int, description: string}|null
     */
    public static function joiningInstalment(Membership $membership, int $year, callable $billed, ?string $locale = null): ?array
    {
        $type = $membership->type;
        $person = $membership->person;
        $startsOn = $membership->getAttribute('starts_on');
        $joining = (int) $membership->getAttribute('joining_fee_cents');
        if (! $type instanceof MembershipType || ! $person instanceof Person || $startsOn === null || $joining <= 0 || $billed($person->id, $type->id, $year, 'joining_fee', null) > 0) {
            return null;
        }
        $startsOn = Carbon::parse($startsOn);
        $count = max(1, (int) $membership->getAttribute('joining_fee_installments'));
        $done = $billed($person->id, $type->id, $year, 'joining_fee', $startsOn->year);
        // "Fee paid until": the instalments of the years up to then were paid in the system used before (one per year from the
        // year of joining); after them only what Kasmin invoiced from the next year on counts.
        $paidUntil = $membership->fee_paid_until;
        if ($paidUntil !== null) {
            if ($year <= $paidUntil) {
                return null;
            }
            $done = min($count, max(0, $paidUntil - $startsOn->year + 1)) + $billed($person->id, $type->id, $year, 'joining_fee', max($startsOn->year, $paidUntil + 1));
        }
        if ($year < $startsOn->year || $done >= $count) {
            return null;
        }

        return ['person_id' => $person->id, 'membership_type_id' => $type->id, 'period' => $year, 'period_starts_on' => null, 'period_ends_on' => null, 'kind' => 'joining_fee',
            'amount_cents' => self::instalments($joining, $count)[$done],
            'description' => (string) ($count === 1 ? trans('memberships.line_joining', ['name' => $person->fullName()], $locale)
                : trans('memberships.line_joining_part', ['name' => $person->fullName(), 'number' => $done + 1, 'count' => $count], $locale))];
    }
}
