<?php

namespace App\Models;

use App\Casts\OneText;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasInternalKey;
use App\Support\Settings;

/**
 * @property string $key
 * @property int $fee_cents
 * @property string|null $name
 * @property int|null $revenue_account_id income account of the fees; package 16: required, Membership fees unless another one is chosen
 * @property int|null $cost_center_id
 * @property int $joining_fee_cents joining fee for new memberships (V18), 0 = none
 * @property int $joining_fee_installments in how many yearly instalments the joining fee is charged
 * @property int|null $joining_fee_due_days days until the invoice of a joining fee is due (package 17); null: the setting of the invoices
 * @property string $first_year full, cutoff, monthly or none: the fee in the year of joining (FirstYearFees), only for the yearly interval
 * @property string $fee_interval month, quarter, half_year or year: the period one fee is for (package 17, FeePeriod)
 * @property string $fee_run manual (only yearly: the run of a year is started by hand), start (on the first day of the period) or before (fee_run_days before it)
 * @property int $fee_run_days with fee_run before: how many days before the first day of the period the invoices are made
 * @property int|null $fee_due_days days until the invoice of the membership fee is due (package 17); null: the setting of the invoices
 * @property int|null $nonpayment_end_days package 18: the membership ends this many days after the last reminder of an unpaid fee
 *                                         invoice (with approval, NonPayment); null = off
 * @property string $first_period months or full: joining in the middle of a shorter period pays by months from the month of
 *                                joining, or the full first period (147C, package 17b)
 * @property bool $fee_approval package 17b (148B): the invoices Kasmin makes by itself for this type wait for the approvers
 * @property string $first_year_from MM-DD, for cutoff
 * @property int $first_year_percent share for cutoff
 * @property string $validity the duration: year (open-ended, a fee per calendar year in the yearly run) or event (the duration of an event, V3)
 * @property string|null $consent_text what people consent to when they become members for the duration of an event; null = the standard text
 */
class MembershipType extends BaseModel
{
    use Auditable;
    use HasInternalKey;

    protected $guarded = ['id'];

    protected $attributes = ['joining_fee_cents' => 0, 'joining_fee_installments' => 1, 'first_year' => 'full', 'first_year_from' => '07-01', 'first_year_percent' => 50, 'validity' => 'year',
        'fee_interval' => 'year', 'fee_run' => 'manual', 'fee_run_days' => 0, 'first_period' => 'months', 'fee_approval' => true];

    public const VALIDITIES = ['year', 'event'];

    /** Package 17: the period one fee is for (FeePeriod::INTERVALS). */
    public const INTERVALS = ['month', 'quarter', 'half_year', 'year'];

    /** Package 17: when the invoices of a period are made – by hand (only yearly), on its first day, or some days before. */
    public const RUNS = ['manual', 'start', 'before'];

    /** 147C (package 17b): joining in the middle of a shorter period – by months from the month of joining, or the full period. */
    public const FIRST_PERIODS = ['months', 'full'];

    protected static function booted(): void
    {
        // Package 16 (5b): every type has an income account – Membership fees unless another one is chosen.
        static::creating(function (MembershipType $type): void {
            $type->revenue_account_id ??= self::defaultRevenueAccountId();
        });
        // Valid for the duration of an event (V3): never a joining fee or a rule for the year of joining.
        static::saving(function (MembershipType $type): void {
            if ($type->validity === 'event') {
                $type->joining_fee_cents = 0;
                $type->joining_fee_installments = 1;
                $type->first_year = 'full';
                $type->fee_interval = 'year';
            }
            // Package 17: without a membership fee there is nothing to invoice per period; the joining fee does not need it.
            if (! (bool) $type->getAttribute('pays_fee')) {
                $type->fee_interval = 'year';
            }
            // Only the yearly fee can be started by hand for a chosen year; shorter periods are invoiced by Kasmin.
            if ($type->fee_interval !== 'year' && $type->fee_run === 'manual') {
                $type->fee_run = 'start';
            }
            if ($type->fee_run !== 'before') {
                $type->fee_run_days = 0;
            }
            // Package 18: ending on non-payment needs an open-ended type with a membership fee; 0 and empty both mean off. Only
            // touched when set: a type saved before the column exists (older migrations) does not name it.
            $days = $type->getAttributes()['nonpayment_end_days'] ?? null;
            if ($days !== null && ($type->validity === 'event' || ! (bool) $type->getAttribute('pays_fee') || ! is_numeric($days) || (int) $days <= 0)) {
                $type->setAttribute('nonpayment_end_days', null);
            }
        });
    }

    /** Package 16 (5b): the income account a new type gets – the system account Membership fees (null before the installation). */
    public static function defaultRevenueAccountId(): ?int
    {
        $id = Account::query()->where('system_key', 'membership_fees')->value('id');

        return is_numeric($id) ? (int) $id : null;
    }

    /** The consent to the membership for the duration of an event, as it is shown in the forms (V3). */
    public function consentText(): string
    {
        $text = trim((string) $this->consent_text);

        return $text !== '' ? $text : (string) __('event_memberships.consent_default', ['type' => $this->label()]);
    }

    protected function casts(): array
    {
        return ['name' => OneText::class, 'pays_fee' => 'boolean', 'fee_approval' => 'boolean', 'joining_fee_cents' => 'integer', 'joining_fee_installments' => 'integer', 'first_year_percent' => 'integer',
            'fee_run_days' => 'integer', 'fee_due_days' => 'integer', 'joining_fee_due_days' => 'integer', 'nonpayment_end_days' => 'integer'];
    }

    /** Package 17: days until an invoice of the membership fee is due – of the type, else the setting of the invoices. */
    public function feeDueDays(): int
    {
        return $this->fee_due_days ?? Settings::int('invoice_due_days');
    }

    /** Package 17: days until an invoice of the joining fee is due – of the type, else the setting of the invoices. */
    public function joiningFeeDueDays(): int
    {
        return $this->joining_fee_due_days ?? Settings::int('invoice_due_days');
    }

    /**
     * Review of package 17: the title of an event that has not ended whose payment plan has the fee of this type as an
     * instalment (kind "member"), or null. Such an instalment invoices the fee once as the fee of the whole year of the event –
     * only a yearly type can be one; with a shorter interval it would cover the year with the fee of one month.
     */
    public function eventInstalmentTitle(): ?string
    {
        $event = Event::query()->whereNotIn('status', ['cancelled'])->where('ends_at', '>=', now())
            ->whereHas('installments', fn ($q) => $q->where('kind', 'member')->where('membership_type_id', $this->getKey()))->oldest('starts_at')->first();

        return $event?->title;
    }

    /** Own records never take a key that a later version might ship. */
    protected function internalKeyPrefix(): string
    {
        return 'own_';
    }

    public function label(): string
    {
        return $this->name ?: $this->key;
    }
}
