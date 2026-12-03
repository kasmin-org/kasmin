<?php

namespace App\Support\People;

/**
 * The relation of an emergency contact (0.44 item 11, package 02c): a choice with suggestions and free text. The
 * suggestions are texts in the language of the installation; whatever is chosen or typed is stored as text, as before
 * (REST and MCP keep sending and reading a text). One place for the administration, the portal and the forms.
 */
class Relations
{
    public const SUGGESTIONS = ['legal_guardian', 'grandparents', 'relative', 'acquaintance', 'neighbour'];

    /** @return list<string> the suggested texts, in this order */
    public static function suggestions(): array
    {
        return array_map(fn (string $key) => (string) __('forms.relations.'.$key), self::SUGGESTIONS);
    }
}
