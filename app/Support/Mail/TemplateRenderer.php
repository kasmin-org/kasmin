<?php

namespace App\Support\Mail;

use App\Models\MailTemplate;
use App\Support\Mail\Twig\TwigLimits;
use Twig\Error\Error as TwigError;

/**
 * Renders mail templates with a sandboxed Twig (MT03, MT11): only if/for/set, a few filters, no functions, no method
 * or property access on objects – the context consists of plain arrays built by Placeholders, which never contains
 * confidential fields (MT04). Templates edited via the API therefore cannot execute code. What a template may cost (text,
 * memory, passes of its loops) is limited by TwigLimits (review of package 20).
 */
class TemplateRenderer
{
    private const array TAGS = ['if', 'for', 'set'];

    private const array FILTERS = ['escape', 'e', 'upper', 'lower', 'capitalize', 'title', 'default', 'join', 'length', 'nl2br', 'first', 'last', 'trim'];

    /**
     * @param  array<string, mixed>  $context
     * @param  bool  $strict  false for a mailing (N11, B3): whoever it has nothing to say about – no registration for the event – gets
     *                        an empty place; the template itself was checked when it was saved
     * @return array{subject: string, html: string, text: string}
     */
    public function render(MailTemplate $template, array $context, bool $strict = true): array
    {
        if (trim($template->html) === '') {
            throw new MailException("Template {$template->key} has no text.");
        }

        return $this->renderStrings($template->subject, $template->html, $template->text, $context, $strict);
    }

    /**
     * @param  array<string, mixed>  $context
     * @return array{subject: string, html: string, text: string}
     */
    public function renderStrings(string $subject, string $html, ?string $text, array $context, bool $strict = true): array
    {
        $twig = TwigLimits::environment(['subject' => $subject, 'html' => $html, 'text' => (string) $text], self::TAGS, self::FILTERS, $strict);
        try {
            $renderedHtml = TwigLimits::render($twig, 'html', $context);

            return [
                'subject' => trim(html_entity_decode(strip_tags(TwigLimits::render($twig, 'subject', $context)), ENT_QUOTES)),
                'html' => $renderedHtml,
                'text' => ($text !== null && trim($text) !== '') ? TwigLimits::render($twig, 'text', $context) : self::toText($renderedHtml),
            ];
        } catch (TwigError $e) {
            throw new MailException($e->getRawMessage());
        }
    }

    /**
     * Validates a template against a complete sample context; unknown placeholders or forbidden constructs block
     * saving (MT03).
     *
     * @return list<string> error messages, empty when valid
     */
    public function validate(string $subject, string $html, ?string $text, ?string $group = null): array
    {
        $problems = [...TemplateProblems::find($subject), ...TemplateProblems::find($html), ...TemplateProblems::find((string) $text)];
        if ($problems !== []) {
            return array_values(array_unique($problems));
        }
        try {
            $this->renderStrings($subject, $html, $text, Placeholders::sample($group));

            return [];
        } catch (MailException $e) {
            return [TemplateProblems::translate($e->getMessage(), $group, $subject.' '.$html.' '.$text)];
        }
    }

    public static function toText(string $html): string
    {
        $text = preg_replace(['/<br\s*\/?>/i', '/<\/(p|div|h[1-6]|li|tr)>/i', '/<li[^>]*>/i'], ["\n", "\n\n", '- '], $html) ?? $html;
        $text = preg_replace_callback('/<a\s[^>]*href="([^"]+)"[^>]*>(.*?)<\/a>/is', fn ($m) => trim(strip_tags($m[2])).' ('.$m[1].')', $text) ?? $text;
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5);

        return trim((string) preg_replace("/\n{3,}/", "\n\n", (string) preg_replace('/[ \t]+/', ' ', $text)));
    }
}
