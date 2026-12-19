<?php

namespace Tests\Support;

use App\Models\FormField;
use App\Models\PersonField;

/**
 * Choices in tests (N11, 47): given by their labels, as REST and MCP take them; what is stored holds ids.
 */
trait AnswersChoices
{
    /**
     * "Yes, namely: …" of the standard safety sheet (English).
     *
     * @return array{option: string, text: string}
     */
    protected static function yes(string $text): array
    {
        return ['option' => 'Yes, namely:', 'text' => $text];
    }

    /**
     * The answer as it is stored.
     *
     * @return array{option: int, text?: string}
     */
    protected static function chosen(FormField|PersonField $field, string $label, ?string $text = null): array
    {
        return ['option' => $field->choices()->where('label', $label)->sole()->id] + ($text === null ? [] : ['text' => $text]);
    }
}
