<?php

namespace App\Support\Dashboard;

use Illuminate\Support\HtmlString;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

/**
 * The text of a block "text": simple formatting and links, nothing else. No pictures and nothing that is loaded from another server – the
 * text stands on the first page of everybody who works with Kasmin.
 */
final class BlockText
{
    private const array ELEMENTS = ['p', 'br', 'strong', 'b', 'em', 'i', 'u', 's', 'h2', 'h3', 'ul', 'ol', 'li', 'blockquote'];

    /** What may be stored; a text that is too long is refused, never cut off. */
    public static function clean(string $html, string $field = 'html'): string
    {
        $clean = trim(self::sanitiser()->sanitize($html));
        if (mb_strlen($clean) > BlockTypes::MAX_TEXT) {
            throw ValidationException::withMessages([$field => (string) __('validation.max.string', ['attribute' => __('dashboard.fields.html'), 'max' => BlockTypes::MAX_TEXT])]);
        }

        return trim(strip_tags($clean)) === '' ? '' : $clean;
    }

    /** For the page: made safe once more, whatever way the text came into the database. */
    public static function html(string $stored): HtmlString
    {
        return new HtmlString(self::sanitiser()->sanitize($stored));
    }

    private static function sanitiser(): HtmlSanitizer
    {
        $config = (new HtmlSanitizerConfig)->withMaxInputLength(4 * BlockTypes::MAX_TEXT)
            ->allowElement('a', ['href'])->allowLinkSchemes(['http', 'https', 'mailto', 'tel'])->allowRelativeLinks()
            ->forceAttribute('a', 'rel', 'noopener noreferrer')
            ->dropElement('script')->dropElement('style');
        foreach (self::ELEMENTS as $element) {
            $config = $config->allowElement($element);
        }
        // Everything else loses its tag and keeps its text, so nothing written disappears without a word.
        foreach (['div', 'span', 'h1', 'h4', 'h5', 'h6', 'table', 'tbody', 'thead', 'tr', 'td', 'th', 'mark', 'small', 'code', 'pre', 'details', 'summary'] as $element) {
            $config = $config->blockElement($element);
        }

        return new HtmlSanitizer($config);
    }
}
