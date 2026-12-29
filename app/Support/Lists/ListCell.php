<?php

namespace App\Support\Lists;

use App\Models\FormField;
use App\Support\Forms\FormValue;

/** What an own list shows of a person in one column, and what it says about the person (OwnLists). */
final readonly class ListCell
{
    /**
     * @param  bool|null  $asked  whether the question or own field is for the person; null: no question, e.g. the phone number
     * @param  bool  $reports  has to be seen on a list of what there is to report – also an answer that is missing (FormValue::reports())
     * @param  bool  $missing  an answer is expected, but there is none
     * @param  bool  $changed  since the last event of the person
     */
    public function __construct(public string $text, public ?bool $asked = null, public bool $reports = false, public bool $missing = false, public bool $changed = false) {}

    public static function notAsked(): self
    {
        return new self('–', asked: false);
    }

    /** @param  bool  $none  the person has not answered the form at all: then nothing is known, also where a question may stay empty */
    public static function answer(FormField $question, mixed $value, string $text, bool $none = false, bool $changed = false): self
    {
        return new self($text, true, $none || FormValue::reports($question, $value), $none || FormValue::missing($question, $value), $changed);
    }
}
