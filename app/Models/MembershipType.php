<?php

namespace App\Models;

use App\Casts\OneText;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasInternalKey;

/**
 * @property string $key
 * @property int $fee_cents
 * @property string|null $name
 * @property int|null $revenue_account_id income account of the fees; package 16: required, Membership fees unless another one is chosen
 * @property int|null $cost_center_id
 * @property int $joining_fee_cents joining fee for new memberships (V18), 0 = none
 * @property int $joining_fee_installments in how many yearly runs the joining fee is charged
 * @property string $first_year full, cutoff or monthly: the fee in the year of joining (FirstYearFees)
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

    protected $attributes = ['joining_fee_cents' => 0, 'joining_fee_installments' => 1, 'first_year' => 'full', 'first_year_from' => '07-01', 'first_year_percent' => 50, 'validity' => 'year'];

    public const VALIDITIES = ['year', 'event'];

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
        return ['name' => OneText::class, 'pays_fee' => 'boolean', 'joining_fee_cents' => 'integer', 'joining_fee_installments' => 'integer', 'first_year_percent' => 'integer'];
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
