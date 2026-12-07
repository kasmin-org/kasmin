<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Support\Accounting\AccountingDefaults;
use App\Support\Accounting\Chart;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Schema;

/**
 * A group of the chart of accounts (package 19): one level under the five fixed types – e.g. Expenses → "Events" →
 * Accommodation, Food, Travel. Every account belongs to exactly one group of its type; the overview adds up every group. The
 * standard groups carry an internal key (never shown) so that an update can put the accounts of Kasmin into them; their
 * names can be changed like any other.
 *
 * @property int $id
 * @property string $type asset, liability, equity, income, expense
 * @property string $name
 * @property int $sort
 * @property string|null $system_key
 */
class AccountGroup extends BaseModel
{
    use Auditable;

    protected $guarded = ['id'];


    protected function casts(): array
    {
        return ['sort' => 'integer'];
    }

    /**
     * Whether the table exists already (migrations of earlier versions create accounts before it). Asked every time (review of
     * package 19): kept once true, a process that builds the database anew – the installer, restoring an older backup, a test of
     * the migrations – queried the table in the migrations of earlier versions before it was there.
     */
    public static function ready(): bool
    {
        return Schema::hasTable('account_groups');
    }

    /** @return HasMany<Account, $this> */
    public function accounts(): HasMany
    {
        return $this->hasMany(Account::class, 'account_group_id');
    }

    /**
     * The group a new account of the type goes into when none is given: the first one of the type, or a new group "General" when
     * the type has none (only when a group was deleted by mistake: the last group of a type cannot be deleted).
     */
    public static function firstOf(string $type): self
    {
        return self::query()->where('type', $type)->orderBy('sort')->orderBy('id')->first()
            ?? self::query()->create(['type' => $type, 'name' => AccountingDefaults::freeGroupName($type, AccountingDefaults::groupName('general')),
                'sort' => Chart::int(self::query()->max('sort')) + 10]);
    }
}
