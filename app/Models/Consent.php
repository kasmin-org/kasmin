<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Lang;

/**
 * Consent or opt-out with proof (CO05).
 *
 * @property int $person_id
 * @property string $kind
 * @property string|null $subject_type
 * @property int|null $subject_id
 * @property bool $granted
 */
class Consent extends BaseModel
{
    use Auditable;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['granted' => 'boolean'];
    }

    /** The kind in words; a kind without a text of its own stays as it is stored. */
    public static function kindLabel(string $kind): string
    {
        return Lang::has('privacy.kinds.'.$kind) ? (string) __('privacy.kinds.'.$kind) : $kind;
    }

    /** Where it came from, in words (portal, a link in a mail …). */
    public static function sourceLabel(?string $source): ?string
    {
        return $source === null || ! Lang::has('privacy.sources.'.$source) ? $source : (string) __('privacy.sources.'.$source);
    }

    /**
     * What the person said yes or no to, for a page: the kind in words, with the event series or the group an opt-out is for
     * ("Messages of the group Choir"). People never see a stored key such as optout_all.
     */
    public function label(): string
    {
        $text = is_string($text = $this->getAttribute('text')) ? trim($text) : '';
        if ($text !== '' && ! Lang::has('privacy.kinds.'.$this->kind)) {
            return $text; // a kind without a name of its own: the words the person agreed to
        }

        return trim(self::kindLabel($this->kind).' '.(in_array($this->kind, ['optout_series', 'optout_group'], true) ? $text : ''));
    }

    /** @return BelongsTo<Person, $this> */
    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }
}
