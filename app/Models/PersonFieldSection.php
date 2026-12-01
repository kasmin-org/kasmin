<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A section of custom fields (P8, 0.43): a heading and an order, e.g. "For the camp" with car and T-shirt size. The
 * person page and the portal show the fields of a section together under its heading; fields without a section come
 * first under "More details". Deleting a section keeps its fields (they lose the section).
 *
 * @property int $id
 * @property string $name
 * @property int $sort
 */
class PersonFieldSection extends Model
{
    use Auditable;

    protected $guarded = ['id'];

    protected $attributes = ['sort' => 0];

    protected function casts(): array
    {
        return ['sort' => 'integer'];
    }

    /** @return HasMany<PersonField, $this> */
    public function fields(): HasMany
    {
        return $this->hasMany(PersonField::class, 'section_id');
    }

    public function label(): string
    {
        return $this->name;
    }
}
