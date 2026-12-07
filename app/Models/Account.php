<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Support\Accounting\Chart;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * An account of the chart of accounts (E1): what was booked. Bank and cash accounts are where the money is.
 *
 * @property int $id
 * @property string|null $number
 * @property string $name
 * @property string $type asset, liability, equity, income, expense
 * @property string|null $money bank, cash
 * @property string|null $iban
 * @property int|null $default_cost_center_id
 * @property string|null $system_key
 * @property bool $active
 * @property int $sort set from the order of the chart (package 19: never typed in)
 * @property int|null $account_group_id the group of the chart (package 19), always one of the type of the account
 */
class Account extends BaseModel
{
    use Auditable;

    public const TYPES = ['asset', 'liability', 'equity', 'income', 'expense'];

    /**
     * Listed, not guarded: Laravel learns the columns of a guarded model once per process, and the migrations of an update create
     * accounts before package 19 added the group (account_group_id would be dropped for the rest of that process).
     */
    protected $fillable = ['number', 'name', 'type', 'account_group_id', 'money', 'iban', 'default_cost_center_id', 'system_key', 'active', 'sort'];

    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }

    protected static function booted(): void
    {
        // Package 19: every account is in a group of its type – the first one of the type unless another one is given, at its
        // end. A change of the type takes it into the first group of the new type; the chart is numbered again after it.
        static::saving(function (Account $account): void {
            if (! AccountGroup::ready()) {
                return; // a migration of an earlier version, before the groups
            }
            $group = $account->account_group_id !== null ? AccountGroup::query()->find($account->account_group_id) : null;
            if ($group === null || $group->type !== $account->type) {
                $group = AccountGroup::firstOf($account->type);
                $account->account_group_id = $group->id;
            }
            if ((! $account->exists || $account->isDirty('account_group_id')) && ! $account->isDirty('sort')) {
                $account->sort = Chart::int(Account::query()->where('account_group_id', $group->id)->whereKeyNot($account->id ?? 0)->max('sort')) + 5;
            }
        });
        static::saved(function (Account $account): void {
            if (AccountGroup::ready() && ! Chart::holding() && ($account->wasRecentlyCreated || $account->wasChanged(['account_group_id', 'type']))) {
                Chart::renumber();
            }
        });
        // Review of package 16 (5b): every membership type has an income account. A deleted account (only one without bookings
        // can be) hands its types back to Membership fees – where their fees were booked anyway (DocumentBookings).
        static::deleted(function (Account $account): void {
            $fees = MembershipType::defaultRevenueAccountId();
            if ($fees !== null && $fees !== $account->id) {
                MembershipType::query()->where('revenue_account_id', $account->id)->get()
                    ->each(fn (MembershipType $type) => $type->update(['revenue_account_id' => $fees]));
            }
        });
    }

    /** Income and expense accounts: their lines need a cost centre and are closed at the end of a period. */
    public function isResult(): bool
    {
        return in_array($this->type, ['income', 'expense'], true);
    }

    public static function system(string $key): self
    {
        return self::query()->where('system_key', $key)->firstOrFail();
    }

    /** The name, with the number in front while "Use account numbers" is on (package 19). */
    public function label(): string
    {
        return trim(($this->number !== null && $this->number !== '' && Chart::numbers() ? $this->number.' ' : '').$this->name);
    }

    /** @return BelongsTo<AccountGroup, $this> */
    public function group(): BelongsTo
    {
        return $this->belongsTo(AccountGroup::class, 'account_group_id');
    }

    /** @return BelongsTo<CostCenter, $this> */
    public function defaultCostCenter(): BelongsTo
    {
        return $this->belongsTo(CostCenter::class, 'default_cost_center_id');
    }

    /** @return HasMany<JournalLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(JournalLine::class);
    }

    /** @return HasMany<Fund, $this> */
    public function funds(): HasMany
    {
        return $this->hasMany(Fund::class);
    }
}
