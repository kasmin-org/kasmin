<?php

namespace App\Support\Documents;

use App\Support\Mail\TemplateProblems;
use Twig\Environment;
use Twig\Error\Error as TwigError;
use Twig\Extension\SandboxExtension;
use Twig\Loader\ArrayLoader;
use Twig\Sandbox\SecurityPolicy;

/**
 * Package 20: the texts of a template with placeholders ("{{ invoice.number }}", "{% if invoice.overdue %}…{% endif %}").
 * Like the mail templates they go through a sandboxed Twig: only if/for/set and a few filters, no functions, no methods or
 * properties of objects – the context is plain arrays (DocumentContext). A text is never HTML: everything outside the
 * placeholders is escaped before Twig sees it, and the values are escaped by Twig, so a template cannot bring HTML, CSS,
 * images or links into the PDF.
 */
final class DocumentText
{
    private const array TAGS = ['if', 'for', 'set'];

    private const array FILTERS = ['escape', 'e', 'upper', 'lower', 'capitalize', 'title', 'default', 'join', 'length', 'first', 'last', 'trim'];

    /** @var array<string, string> */
    private static array $cache = [];

    /**
     * The text as HTML (newlines kept as they are, the blocks show them with white-space: pre-line).
     *
     * @param  array<string, mixed>  $context
     *
     * @throws DocumentException when the text is not a valid template
     */
    public static function html(string $text, array $context, bool $removeEmptyLines = false): string
    {
        if ($text === '') {
            return '';
        }
        if (! str_contains($text, '{{') && ! str_contains($text, '{%')) {
            $html = e($text);
        } else {
            // "1..100000000" is Twig's range(), which the sandbox does not check: a loop over it would fill the memory.
            if (preg_match('/(\{\{|\{%)(?:(?!%\}|\}\}).)*\.\./s', $text) === 1) {
                throw new DocumentException('Ranges ("..") are not allowed in templates.');
            }
            try {
                $twig = new Environment(new ArrayLoader(['text' => self::escapeOutside($text)]), ['autoescape' => 'html', 'strict_variables' => true, 'cache' => false]);
                $twig->addExtension(new SandboxExtension(new SecurityPolicy(self::TAGS, self::FILTERS, [], [], []), true));
                $html = $twig->render('text', $context);
            } catch (TwigError $e) {
                throw new DocumentException($e->getRawMessage());
            }
        }
        $html = str_replace(["\r\n", "\r"], "\n", $html);

        return $removeEmptyLines ? implode("\n", array_filter(explode("\n", $html), fn (string $line) => trim($line) !== '')) : $html;
    }

    /**
     * The problems of a text against a context of sample data: the usual slips in plain words, then what Twig finds.
     *
     * @param  array<string, mixed>  $context
     * @return list<string>
     */
    public static function problems(string $text, array $context): array
    {
        $problems = TemplateProblems::find($text);
        if ($problems !== []) {
            return $problems;
        }
        try {
            self::html($text, $context);

            return [];
        } catch (DocumentException $e) {
            return [TemplateProblems::translate($e->getMessage(), null, $text)];
        }
    }

    /** Escapes the text between the placeholders and tags; the placeholders stay for Twig. */
    private static function escapeOutside(string $text): string
    {
        if (isset(self::$cache[$text])) {
            return self::$cache[$text];
        }
        $parts = preg_split('/(\{\{.*?\}\}|\{%.*?%\})/s', $text, -1, PREG_SPLIT_DELIM_CAPTURE);
        $parts = $parts === false ? [$text] : $parts;
        $escaped = '';
        foreach ($parts as $i => $part) {
            // Odd parts are the placeholders; "{#" outside of them would start a Twig comment, so it is broken up.
            $escaped .= $i % 2 === 1 ? $part : str_replace('{#', '{&#35;', e($part));
        }
        if (count(self::$cache) > 200) {
            self::$cache = [];
        }

        return self::$cache[$text] = $escaped;
    }
}
