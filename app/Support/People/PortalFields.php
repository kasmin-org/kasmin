<?php

namespace App\Support\People;

use App\Models\Person;
use App\Models\PersonField;
use App\Support\Fields\Choices;
use App\Support\Input\DateText;
use Illuminate\Validation\ValidationException;

/**
 * Custom fields in the portal (V8): per field "hidden" (default), "visible" or "editable". The person sees – and, where
 * the field allows it, changes – its own values under "My data"; a legal guardian those of its children on the page of
 * the child, like the address. Automatic numbers are never changed in the portal. What the browser sends for a field
 * that is not editable is ignored.
 */
class PortalFields
{
    public function __construct(private readonly PersonFields $fields) {}

    /**
     * The fields shown in the portal, with the values of the person, in the order of the person page: first those without a
     * section, then each section (P8, 0.43).
     *
     * @return list<array{field: PersonField, section: string, value: string|int|float|array{option: int, text?: string}|list<array{option: int, text?: string}>|null, text: string, editable: bool}>
     */
    public function for(Person $person): array
    {
        $fields = $this->fields->fields()->filter(fn (PersonField $f) => in_array($f->portal, ['visible', 'editable'], true))->values();
        // Only the fields that are for the person (P8): a field for some groups is missing for everybody else.
        $fields = $fields->isEmpty() ? $fields : $this->fields->applyingTo($person, $fields);
        if ($fields->isEmpty()) {
            return [];
        }
        $values = $this->fields->values($person, null, $fields->keyBy('id'));
        $items = [];
        foreach (PersonFields::bySection($fields) as [$heading, $part]) {
            foreach ($part as $field) {
                $value = $values[$field->id] ?? null;
                $items[] = ['field' => $field, 'section' => $heading, 'value' => $value, 'text' => PersonFields::display($field, $value), 'editable' => self::editable($field)];
            }
        }

        return $items;
    }

    public static function editable(PersonField $field): bool
    {
        return $field->active && $field->portal === 'editable' && $field->type !== 'auto_number';
    }

    /**
     * Stores the values of the editable fields (keys: ids of fields); all or none, like the person page.
     *
     * @param  array<int|string, mixed>  $values
     * @param  array<int|string, mixed>  $texts  the texts of choices, beside the values as the page sends them: id of the field => id of the choice => text
     * @param  array<array-key, mixed>  $filled  ids of the fields that fill themselves in and were not empty when the page was opened: only these can be emptied
     * @return list<string> internal keys of the fields that changed
     *
     * @throws ValidationException
     */
    public function save(Person $person, array $values, array $texts = [], array $filled = []): array
    {
        $allowed = [];
        foreach ($this->fields->applyingTo($person, $this->fields->fields()) as $field) {
            if (self::editable($field) && array_key_exists((string) $field->id, $values)) {
                $value = $values[(string) $field->id];
                if (blank($value) && $field->fillsItself() && ! in_array((string) $field->id, $filled, true)) {
                    continue; // what Kasmin has filled in meanwhile is not taken away by a page that was opened before
                }
                $allowed[$field->id] = match (true) {
                    $field->takesChoices() => Choices::fromPage($field->choices, $value, $texts[(string) $field->id] ?? null),
                    $field->type === 'date' && is_string($value) => DateText::parse($value) ?? $value, // as it is typed (N11, 33)
                    default => $value,
                };
            }
        }

        return $allowed === [] ? [] : $this->fields->setMany($person, $allowed, 'fields.');
    }
}
