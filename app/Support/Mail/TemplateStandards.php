<?php

namespace App\Support\Mail;

use App\Models\MailTemplate;
use App\Support\Install\MailTemplateDefaults;
use App\Support\Language;
use Illuminate\Support\HtmlString;

/**
 * The shipped text of a mail template: whether the organisation's text differs from it, a preview of it as a mail, and
 * taking it over (the own text stays under "Versions"). A new standard is never written over the own text.
 */
class TemplateStandards
{
    public function __construct(private readonly MailTemplateDefaults $defaults) {}

    /** A shipped text exists and differs from the text of the organisation. */
    public function differs(MailTemplate $template): bool
    {
        $standard = $this->standard($template);

        return $standard !== null && self::hash($standard) !== self::hash([$template->subject, $template->html]);
    }

    /**
     * The shipped text as a mail with example data, as the preview of a template shows it; null without a shipped text.
     *
     * @return array{subject: string, frame: HtmlString}|null
     */
    public function preview(MailTemplate $template): ?array
    {
        $standard = $this->standard($template);
        if ($standard === null) {
            return null;
        }
        $rendered = app(TemplateRenderer::class)->renderStrings($standard[0], $standard[1], Placeholders::sample($template->groupKey()));
        $html = app(Composer::class)->layout($rendered['subject'], $rendered['html'], Language::current(), '#');

        return ['subject' => $rendered['subject'], 'frame' => PreviewFrame::make($html, $rendered['subject'], 400)];
    }

    /** Takes over the shipped text; the text before stays as a version. */
    public function adopt(MailTemplate $template): void
    {
        $standard = $this->standard($template);
        if ($standard === null) {
            return;
        }
        $template->keepFirstVersion();
        $template->setContent(...$standard);
        $template->newVersion();
    }

    /**
     * The standard subject and HTML in the language of the text the template has (a template has one text).
     *
     * @return array{0: string, 1: string}|null
     */
    private function standard(MailTemplate $template): ?array
    {
        $all = $this->defaults->contents($template->key);
        if ($all === null) {
            return null;
        }

        return $all[$template->locale ?? ''] ?? $all[array_key_first($all)];
    }

    /** @param  array{0: string, 1: string}  $contents */
    private static function hash(array $contents): string
    {
        // The style of links comes from the layout, so the editor removing it is no difference.
        return hash('sha256', (string) json_encode([$contents[0], TemplateHtml::toEditor($contents[1])]));
    }
}
