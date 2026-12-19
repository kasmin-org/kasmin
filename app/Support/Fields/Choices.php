<?php

namespace App\Support\Fields;

use App\Models\FieldChoice;
use App\Support\Input\TrimInput;
use App\Support\Records\Records;
use Illuminate\Support\Collection;
use InvalidArgumentException;

/**
 * What people chose (N11, 47) – in questions of forms and in custom fields alike: the one place that reads it, checks it and shows it, whether
 * it comes from the portal, a public form, the admin interface, REST, MCP or an import.
 *
 *   one choice          {"option": 12}      with the text it asks for   {"option": 12, "text": "Nuts"}
 *   several choices     [{"option": 12}, {"option": 15, "text": "Nuts"}]   in the order of their ids, whatever was ticked first
 *
 * Only the id is stored, never the label. The choices passed in are always all of the field, the ones no longer offered included.
 * The messages never repeat what was given: an answer can be health data.
 *
 * @phpstan-type Entry array{option: int, text?: string}
 * @phpstan-type Answer Entry|list<Entry>
 */
final class Choices
{
    /** The longest text of a choice that asks for one. */
    public const int MAX_TEXT = 2000;

    /**
     * What is given as it is stored; null for nothing. A choice is named by its id (a number) or its exact label (upper and lower case do not
     * count; a text of digits that is no label is taken as an id), with its text as {"option": …, "text": …}. A "label" beside them, as
     * the API shows it, is ignored.
     *
     * @param  Collection<int, FieldChoice>  $choices
     * @param  mixed  $before  the answer so far: a choice that is no longer offered stays possible for who has it
     * @return Answer|null
     *
     * @throws InvalidArgumentException with a message for people
     */
    public static function read(Collection $choices, mixed $given, bool $multiple = false, mixed $before = null): ?array
    {
        $chosen = [];
        foreach (self::parts($given) as $part) {
            $entry = self::entry($choices, $part, self::entries($before));
            if ($entry !== null && ! isset($chosen[$entry['option']]['text'])) {
                $chosen[$entry['option']] = $entry;
            }
        }
        if ($chosen === []) {
            return null;
        }
        if (! $multiple && count($chosen) > 1) {
            throw new InvalidArgumentException((string) __('fields.errors.only_one'));
        }
        ksort($chosen); // ticked in another order it is the same answer
        $chosen = array_values($chosen);

        return $multiple ? $chosen : $chosen[0];
    }

    /**
     * What the page of a choice sends, for read(): the ids arrive as text, and the texts apart from them, each under the id of its choice; those of
     * choices of other fields are left out. A text that was filled in while its choice is not chosen is kept without a choice: read() then asks
     * to choose it, so that it is never lost without a word (without JavaScript every text field is there).
     *
     * @param  Collection<int, FieldChoice>  $choices
     * @return list<mixed>
     */
    public static function fromPage(Collection $choices, mixed $chosen, mixed $texts): array
    {
        $texts = array_filter(is_array($texts) ? $texts : [], fn (mixed $text): bool => is_string($text) && trim($text) !== '');
        $texts = array_intersect_key($texts, $choices->keyBy('id')->all());
        $given = [];
        foreach (self::parts($chosen) as $part) {
            if (! is_string($part) || ! ctype_digit($part)) {
                if (filled($part)) {
                    $given[] = $part;
                }

                continue;
            }
            $given[] = ['option' => (int) $part] + (isset($texts[$part]) ? ['text' => $texts[$part]] : []);
            unset($texts[$part]);
        }
        foreach ($texts as $text) {
            $given[] = ['option' => null, 'text' => $text];
        }

        return $given;
    }

    /**
     * A cell of a table as it is given to read(): a label, or "Label: text" for a choice with a text; several as the export writes them, divided by ";" – what
     * is no label then belongs to the text before it –, or as a list of labels with commas. Only labels: a number in a table is never the id of a
     * choice.
     *
     *   Yes, namely: nuts; milk; Pollen   ──►  "Yes, namely:" with "nuts; milk", and "Pollen"
     *
     * @param  Collection<int, FieldChoice>  $choices
     * @return list<array{option: int, text?: string}>
     *
     * @throws InvalidArgumentException when a part fits no choice
     */
    public static function fromCell(Collection $choices, string $cell, bool $multiple = false): array
    {
        $exact = self::byLabel($choices, $cell);
        if ($exact !== null || ! $multiple) {
            return [$exact !== null ? ['option' => $exact->id] : (self::labelled($choices, $cell) ?? throw self::unknown($choices))];
        }
        $entries = [];
        foreach (explode(';', $cell) as $part) {
            $entry = self::labelled($choices, $part);
            $last = array_key_last($entries);
            if ($entry !== null) {
                $entries[] = $entry;
            } elseif ($last !== null && isset($entries[$last]['text'])) {
                $entries[$last]['text'] .= ';'.$part;
            } elseif (trim($part) !== '') {
                // Commas only between whole labels: in a text they are part of it.
                foreach (explode(',', $part) as $label) {
                    $entries[] = ['option' => self::byLabel($choices, $label)->id ?? throw self::unknown($choices)];
                }
            }
        }

        return $entries;
    }

    /**
     * The choice somebody names: a number is its id, a text its exact label, or else its id in digits. Also one that is no longer offered – people
     * who have it are still found by it (filters, rules of groups).
     *
     * @param  Collection<int, FieldChoice>  $choices
     */
    public static function named(Collection $choices, mixed $ref): ?FieldChoice
    {
        if (is_int($ref)) {
            return self::byId($choices, $ref);
        }
        if (! is_string($ref)) {
            return null;
        }

        return self::byLabel($choices, $ref) ?? (ctype_digit(trim($ref)) ? self::byId($choices, (int) $ref) : null);
    }

    /**
     * The answer as people read it: "Vegetarian", "Yes, namely: nuts", several with "; " in the order of the choices. A choice that is gone is
     * named as such, with its text. Null for no answer.
     *
     * @param  Collection<int, FieldChoice>  $choices
     */
    public static function text(Collection $choices, mixed $answer): ?string
    {
        $parts = array_map(function (array $entry) use ($choices): string {
            // "Yes, namely:" and its text have one colon between them, and without a text none.
            $label = (string) preg_replace('/[\s:]+$/u', '', self::byId($choices, $entry['option'])->label ?? (string) __('fields.gone'));

            return isset($entry['text']) ? $label.': '.$entry['text'] : $label;
        }, self::inOrder($choices, $answer));

        return $parts === [] ? null : implode('; ', $parts);
    }

    /**
     * Whether the answer reports anything: not when nothing was chosen, and not when every choice means "nothing to report" ("None").
     *
     * @param  Collection<int, FieldChoice>  $choices
     */
    public static function reports(Collection $choices, mixed $answer): bool
    {
        foreach (self::entries($answer) as $entry) {
            if (isset($entry['text']) || self::byId($choices, $entry['option'])?->means_none !== true) {
                return true;
            }
        }

        return false;
    }

    /**
     * The answer as REST and MCP show it – {"option": 12, "label": "Yes, namely:", "text": "nuts"} – and take it back.
     *
     * @param  Collection<int, FieldChoice>  $choices
     * @return array<array-key, mixed>|null
     */
    public static function present(Collection $choices, mixed $answer): ?array
    {
        $shown = array_map(fn (array $entry): array => ['option' => $entry['option'], 'label' => self::byId($choices, $entry['option'])?->label] + $entry, self::inOrder($choices, $answer));
        if ($shown === []) {
            return null;
        }

        return is_array($answer) && array_is_list($answer) ? $shown : $shown[0];
    }

    /**
     * The single choices of a stored answer; none for an answer of another kind.
     *
     * @return list<Entry>
     */
    public static function entries(mixed $answer): array
    {
        $entries = [];
        foreach (self::parts($answer) as $part) {
            if (is_array($part) && is_int($part['option'] ?? null)) {
                $text = $part['text'] ?? null;
                $entries[] = ['option' => $part['option']] + (is_string($text) && $text !== '' ? ['text' => $text] : []);
            }
        }

        return $entries;
    }

    /**
     * The choices to offer: the active ones, and those of the answer so far that are no longer offered.
     *
     * @param  Collection<int, FieldChoice>  $choices
     * @return Collection<int, FieldChoice>
     */
    public static function offered(Collection $choices, mixed $before = null): Collection
    {
        $kept = array_column(self::entries($before), 'option');

        return $choices->filter(fn (FieldChoice $choice): bool => $choice->active || in_array($choice->id, $kept, true))->values();
    }

    /** Whether the choice asks for a text: it does, or the answer so far has one for it (nothing written is lost when the setting changes). */
    public static function asksText(FieldChoice $choice, mixed $before = null): bool
    {
        return $choice->with_text || collect(self::entries($before))->contains(fn (array $entry): bool => $entry['option'] === $choice->id && isset($entry['text']));
    }

    /**
     * @param  Collection<int, FieldChoice>  $choices
     * @param  list<Entry>  $before
     * @return Entry|null null for an empty choice
     */
    private static function entry(Collection $choices, mixed $part, array $before): ?array
    {
        $text = '';
        if (is_array($part)) {
            $text = $part['text'] ?? '';
            if (! is_scalar($text) || array_diff(array_keys($part), ['option', 'label', 'text']) !== []) {
                throw new InvalidArgumentException((string) __('fields.errors.shape'));
            }
            $text = TrimInput::text((string) $text);
            $part = $part['option'] ?? null;
        }
        if ($part === null || (is_string($part) && trim($part) === '')) {
            return $text === '' ? null : throw new InvalidArgumentException((string) __('fields.errors.text_alone'));
        }
        $choice = self::named($choices, $part) ?? throw self::unknown($choices);
        if (! $choice->active && ! in_array($choice->id, array_column($before, 'option'), true)) {
            throw new InvalidArgumentException((string) __('fields.errors.retired', ['choice' => $choice->label]));
        }

        return match (true) {
            $text === '' && $choice->with_text => throw new InvalidArgumentException((string) __('fields.errors.text_missing', ['choice' => $choice->label])),
            $text === '' => ['option' => $choice->id],
            ! self::asksText($choice, $before) => throw new InvalidArgumentException((string) __('fields.errors.no_text', ['choice' => $choice->label])),
            mb_strlen($text) > self::MAX_TEXT => throw new InvalidArgumentException((string) __('fields.errors.text_long', ['max' => self::MAX_TEXT])),
            default => ['option' => $choice->id, 'text' => $text],
        };
    }

    /** @param  Collection<int, FieldChoice>  $choices */
    private static function byId(Collection $choices, int $id): ?FieldChoice
    {
        return $choices->first(fn (FieldChoice $choice): bool => $choice->id === $id);
    }

    /** @param  Collection<int, FieldChoice>  $choices */
    private static function byLabel(Collection $choices, string $label): ?FieldChoice
    {
        $wanted = Records::normalise($label);

        return $choices->first(fn (FieldChoice $choice): bool => Records::normalise($choice->label) === $wanted);
    }

    /**
     * "Label" or "Label: text" – the longest label that fits, as one can begin with another.
     *
     * @param  Collection<int, FieldChoice>  $choices
     * @return array{option: int, text?: string}|null
     */
    private static function labelled(Collection $choices, string $part): ?array
    {
        $choice = self::byLabel($choices, $part);
        if ($choice !== null) {
            return ['option' => $choice->id];
        }
        $fits = null;
        foreach ($choices as $choice) {
            $label = preg_quote((string) preg_replace('/[\s:]+$/u', '', $choice->label), '/');
            if (preg_match('/^\s*'.$label.'\s*:\s*(.+)$/isu', $part, $match) === 1 && mb_strlen($choice->label) > mb_strlen($fits[0]->label ?? '')) {
                $fits = [$choice, trim($match[1])];
            }
        }

        return $fits === null ? null : ['option' => $fits[0]->id, 'text' => $fits[1]];
    }

    /**
     * @param  Collection<int, FieldChoice>  $choices
     * @return list<Entry>
     */
    private static function inOrder(Collection $choices, mixed $answer): array
    {
        $entries = self::entries($answer);
        if (count($entries) > 1) {
            $place = array_flip($choices->map(fn (FieldChoice $choice): int => $choice->id)->values()->all());
            usort($entries, fn (array $a, array $b): int => ($place[$a['option']] ?? PHP_INT_MAX) <=> ($place[$b['option']] ?? PHP_INT_MAX));
        }

        return $entries;
    }

    /** @return list<mixed> what is given one by one: a list as it is, anything else as the only part */
    private static function parts(mixed $given): array
    {
        return match (true) {
            $given === null => [],
            is_array($given) && array_is_list($given) => $given,
            default => [$given],
        };
    }

    /** @param  Collection<int, FieldChoice>  $choices */
    private static function unknown(Collection $choices): InvalidArgumentException
    {
        return new InvalidArgumentException((string) __('fields.errors.unknown', ['choices' => $choices->where('active', true)->pluck('label')->implode(' · ')]));
    }
}
