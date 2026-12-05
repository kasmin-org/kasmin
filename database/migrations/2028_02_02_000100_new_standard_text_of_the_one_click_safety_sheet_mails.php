<?php

use App\Models\MailTemplate;
use App\Support\Mail\TemplateStandards;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/*
 * Package 12b (11B): since package 02c the safety sheet has no confirmation with one click any more, but the two templates
 * "request" and "yearly confirmation" of installations from before still promise it ("… mit einem Klick" / "… one click …").
 * A template whose text is still exactly one of these old standard texts (in German or English, with the older or the newer
 * list of names "Ann, Ben" / "Ann and Ben") gets the current standard text – as *Compare with standard → take it over* would do, with a new
 * version, so the old text can be restored. A template somebody changed stays as it is. Upgrade-only.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('mail_templates') || ! Schema::hasTable('mail_template_contents') || ! Schema::hasColumn('mail_templates', 'standard_hash')) {
            return;
        }
        foreach (['safety_sheet_request', 'safety_sheet_confirm'] as $key) {
            $template = MailTemplate::query()->where('key', $key)->first();
            if ($template !== null && $this->isOldStandard($template)) {
                app(TemplateStandards::class)->adopt($template);
            }
        }
    }

    /** Every text of the template (one, or one per language up to 0.27) is an old standard text of its language. */
    public function isOldStandard(MailTemplate $template): bool
    {
        $contents = $template->contents()->get();
        if ($contents->isEmpty()) {
            return false;
        }
        foreach ($contents as $content) {
            $old = $this->oldTexts($template->key, $content->locale);
            if (! in_array([trim($content->subject), self::plain($content->html)], $old, true)) {
                return false;
            }
        }

        return true;
    }

    /**
     * The shipped texts up to 0.53 (subject and HTML), with both forms of the list of names.
     *
     * @return list<array{0: string, 1: string}>
     */
    private function oldTexts(string $key, string $locale): array
    {
        $button = fn (string $label) => '<p><a href="{{ links.login }}" style="display:inline-block;background:#1da029;color:#fff;padding:10px 18px;border-radius:8px;text-decoration:none;font-weight:600;">'.$label.'</a></p>';
        $result = [];
        foreach ([false, true] as $withAnd) {
            $names = fn (string $and) => '{% for child in children %}{{ child.first_name }}'.($withAnd ? '{% if loop.revindex == 2 %} '.$and.' {% elseif not loop.last %}, {% endif %}' : '{% if not loop.last %}, {% endif %}').'{% endfor %}';
            $texts = [
                'safety_sheet_request' => [
                    'de' => ['Bitte Sicherheitsblatt ausfüllen oder bestätigen', '<p>{{ salutation }}</p><p>für {{ event.title }} brauchen wir das aktuelle Sicherheitsblatt{% if children|length > 0 %} von '.$names('und').'{% endif %}. Wenn sich nichts geändert hat, bestätigen Sie die Angaben im Portal mit einem Klick.</p>'.$button('Sicherheitsblatt öffnen').'<p>Die Angaben selbst stehen aus Datenschutzgründen nicht in dieser E-Mail.</p><p>Mit freundlichen Grüßen<br>{{ organisation.name }}</p>'],
                    'en' => ['Please fill in or confirm the safety sheet', '<p>{{ salutation }}</p><p>for {{ event.title }} we need the current safety sheet{% if children|length > 0 %} of '.$names('and').'{% endif %}. If nothing has changed, confirm the information in the portal with one click.</p>'.$button('Open the safety sheet').'<p>For data protection reasons the information itself is not included in this e-mail.</p><p>Kind regards<br>{{ organisation.name }}</p>'],
                ],
                'safety_sheet_confirm' => [
                    'de' => ['Bitte Sicherheitsblatt bestätigen', '<p>{{ salutation }}</p><p>vor {{ event.title }} brauchen wir die Bestätigung, dass das Sicherheitsblatt{% if children|length > 0 %} von '.$names('und').'{% endif %} noch stimmt. Wenn sich nichts geändert hat, genügt ein Klick im Portal.</p>'.$button('Sicherheitsblatt öffnen').'<p>Die Angaben selbst stehen aus Datenschutzgründen nicht in dieser E-Mail.</p><p>Mit freundlichen Grüßen<br>{{ organisation.name }}</p>'],
                    'en' => ['Please confirm the safety sheet', '<p>{{ salutation }}</p><p>before {{ event.title }} we need your confirmation that the safety sheet{% if children|length > 0 %} of '.$names('and').'{% endif %} is still correct. If nothing has changed, one click in the portal is enough.</p>'.$button('Open the safety sheet').'<p>For data protection reasons the information itself is not included in this e-mail.</p><p>Kind regards<br>{{ organisation.name }}</p>'],
                ],
            ];
            if (isset($texts[$key][$locale])) {
                [$subject, $html] = $texts[$key][$locale];
                $result[] = [$subject, self::plain($html)];
            }
        }

        return $result;
    }

    /** The style of a link comes from the layout (as in TemplateStandards), so an editor removing it changes nothing. */
    private static function plain(string $html): string
    {
        return trim((string) preg_replace('/(<a\s[^>]*?)\sstyle="[^"]*"/i', '$1', $html));
    }
};
