<?php

namespace App\Models;

use App\Support\LocalTime;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Carbon;

/**
 * The value of an own field for one person (V8). A choice has one row per choice of the person, with the id of the choice; its text_value is
 * only the text the choice asks for (N11, 47).
 *
 * @property int $id
 * @property int $person_id
 * @property int $person_field_id
 * @property int|null $choice_id
 * @property string|null $text_value
 * @property string|null $number_value
 * @property Carbon|null $date_value
 * @property string|null $unique_value
 * @property Carbon|null $reminded_for
 */
class PersonFieldValue extends BaseModel
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['date_value' => 'date', 'reminded_for' => 'date'];
    }

    /** @return BelongsTo<Person, $this> */
    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }

    /** @return BelongsTo<PersonField, $this> */
    public function field(): BelongsTo
    {
        return $this->belongsTo(PersonField::class, 'person_field_id');
    }

    /**
     * Only the values of fields that apply to their person (P8, 0.43): fields for everybody, and fields for groups of
     * which the person is a member today. The values of everybody else are kept, only hidden – on the person page, in the
     * portal, the lists, filters, mails and the API alike.
     *
     * @param  Builder<PersonFieldValue>  $query
     */
    public function scopeApplying(Builder $query): void
    {
        self::onlyApplying($query);
    }

    /**
     * The scope applying() for a query whose model type is not known to the analysis (relations of the list of people).
     *
     * @param  Builder<covariant Model>  $query
     */
    public static function onlyApplying(Builder $query): void
    {
        $table = 'person_field_values';
        $query->where(function (Builder $q) use ($table): void {
            $q->whereIn($table.'.person_field_id', PersonField::query()->select('id')->where('applies_to', '!=', 'groups'))
                ->orWhereExists(fn (QueryBuilder $members) => $members->selectRaw('1')->from('person_field_groups')
                    ->join('group_memberships', 'group_memberships.group_id', '=', 'person_field_groups.group_id')
                    ->whereColumn('person_field_groups.person_field_id', $table.'.person_field_id')
                    ->whereColumn('group_memberships.person_id', $table.'.person_id')
                    ->where(fn (QueryBuilder $now) => $now->whereNull('group_memberships.ends_on')->orWhereDate('group_memberships.ends_on', '>=', LocalTime::today()->toDateString())));
        });
    }
}
