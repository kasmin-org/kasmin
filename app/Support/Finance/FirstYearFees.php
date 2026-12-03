<?php

namespace App\Support\Finance;

use App\Models\Membership;
use App\Models\MembershipType;
use App\Models\Person;
use Illuminate\Support\Carbon;

/**
 * What a membership costs in a year (V18): the yearly fee, in the year of joining by the rule of the membership type, and the
 * joining fee in yearly instalments. Only the first day of the membership counts; the last day changes nothing (a fee is per
 * started year). All amounts in cents.
 *
 * Rules for the year of joining (membership_types.first_year):
 *   full     the whole fee
 *   cutoff   joining on or after a day of the year (first_year_from, MM-DD) pays first_year_percent of it, e.g. half from 1 July
 *   monthly  the months from the month of joining to December: joining on 15 March pays 10/12
 */
final class FirstYearFees
{
    public const array RULES = ['full', 'cutoff', 'monthly'];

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
     * The lines a membership owes in $year that are not on a valid invoice yet: the yearly fee (kind null) and the next
     * instalment of the joining fee (kind joining_fee), at most one of each per year.
     *
     * @param  callable(int $personId, int $typeId, int $year, ?string $kind, ?int $fromYear): int  $billed  number of lines already invoiced
     * @return list<array{person_id: int, membership_type_id: int, period: int, kind: string|null, amount_cents: int, description: string}>
     */
    public static function due(Membership $membership, int $year, callable $billed, ?string $locale = null): array
    {
        $type = $membership->type;
        $person = $membership->person;
        $startsOn = $membership->getAttribute('starts_on');
        if (! $type instanceof MembershipType || ! $person instanceof Person || $startsOn === null || ! (bool) $type->getAttribute('pays_fee')) {
            return [];
        }
        $startsOn = Carbon::parse($startsOn);
        $lines = [];
        $fee = self::fee($type, $startsOn, $year, $locale);
        if ($fee['amount'] > 0 && $billed($person->id, $type->id, $year, null, null) === 0) {
            $lines[] = ['person_id' => $person->id, 'membership_type_id' => $type->id, 'period' => $year, 'kind' => null, 'amount_cents' => $fee['amount'],
                'description' => (string) ($fee['share'] === null ? trans('finance.membership_line', ['year' => $year, 'name' => $person->fullName()], $locale)
                    : trans('memberships.line_fee_part', ['year' => $year, 'name' => $person->fullName(), 'share' => $fee['share']], $locale))];
        }
        $joining = (int) $membership->getAttribute('joining_fee_cents');
        $count = max(1, (int) $membership->getAttribute('joining_fee_installments'));
        if ($joining > 0 && $billed($person->id, $type->id, $year, 'joining_fee', null) === 0) {
            $done = $billed($person->id, $type->id, $year, 'joining_fee', $startsOn->year);
            if ($done < $count) {
                $lines[] = ['person_id' => $person->id, 'membership_type_id' => $type->id, 'period' => $year, 'kind' => 'joining_fee', 'amount_cents' => self::instalments($joining, $count)[$done],
                    'description' => (string) ($count === 1 ? trans('memberships.line_joining', ['name' => $person->fullName()], $locale)
                        : trans('memberships.line_joining_part', ['name' => $person->fullName(), 'number' => $done + 1, 'count' => $count], $locale))];
            }
        }

        return $lines;
    }
}
