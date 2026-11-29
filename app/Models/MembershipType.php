<?php

namespace App\Models;

use App\Casts\OneText;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasInternalKey;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $key
 * @property int $fee_cents
 * @property string|null $name
 * @property int|null $revenue_account_id
 * @property int|null $cost_center_id
 * @property int $joining_fee_cents joining fee for new memberships (V18), 0 = none
 * @property int $joining_fee_installments in how many yearly runs the joining fee is charged
 * @property string $first_year full, cutoff or monthly: the fee in the year of joining (FirstYearFees)
 * @property string $first_year_from MM-DD, for cutoff
 * @property int $first_year_percent share for cutoff
 */
class MembershipType extends Model
{
    use Auditable;
    use HasInternalKey;

    protected $guarded = ['id'];

    protected $attributes = ['joining_fee_cents' => 0, 'joining_fee_installments' => 1, 'first_year' => 'full', 'first_year_from' => '07-01', 'first_year_percent' => 50];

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
