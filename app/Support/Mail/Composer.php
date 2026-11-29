<?php

namespace App\Support\Mail;

use App\Models\Event;
use App\Models\Group;
use App\Models\Invoice;
use App\Models\MailTemplate;
use App\Models\Organisation;
use App\Models\OutgoingMail;
use App\Models\Participation;
use App\Models\Person;
use App\Support\Settings;
use Illuminate\Support\Carbon;

/**
 * Turns a template into queued mails for a recipient (MS01, MT03, MT06): placeholders, layout with the footer links
 * (CO03), plain-text part.
 */
class Composer
{
    public function __construct(private readonly TemplateRenderer $renderer, private readonly Placeholders $placeholders) {}

    /**
     * @param  array{event?: Event|null, participation?: Participation|null, invoice?: Invoice|null, children?: list<Person>, login?: bool, group?: Group|null, offer_until?: Carbon|null}  $about
     * @param  list<array<string, mixed>>|null  $attachments  generated attachments, e.g. [['invoice_id' => 1, 'paid' => false]] (MT08)
     */
    public function queue(string|MailTemplate $template, Person $recipient, array $about = [], string $kind = 'transactional', string $status = 'queued', ?int $mailingId = null, ?array $attachments = null): ?OutgoingMail
    {
        $template = is_string($template) ? MailTemplate::query()->where('key', $template)->where('active', true)->with('contents')->first() : $template;
        $address = $recipient->primaryEmail();
        if ($template === null || $address === null) {
            return null;
        }
        $static = array_map(fn (string $path) => ['file' => $path, 'name' => basename($path)], array_values($template->attachments ?? []));
        $attachments = [...$static, ...($attachments ?? [])] ?: null;
        $locale = $recipient->locale;
        $context = $this->placeholders->for($recipient, $locale, $about);
        $rendered = $this->renderer->render($template, $locale, $context);
        // A personal link says how long it is valid; the date is set when the mail is sent (B14).
        if (MailLinks::has($rendered['html'].$rendered['text'])) {
            $until = __('mail.link_valid_until', ['date' => MailLinks::UNTIL_PLACEHOLDER], $locale);
            $rendered['html'] .= '<p style="font-size:13px;color:#57534e;">'.e($until).'</p>';
            $rendered['text'] .= "\n\n".$until;
        }
        // Every newsletter carries its own link to unsubscribe, signed and without login (R26).
        $unsubscribe = $kind === 'newsletter' ? Newsletter::unsubscribeUrl($recipient) : null;

        return OutgoingMail::query()->create([
            'sender_profile_id' => $template->sender_profile_id,
            'mail_template_id' => $template->id,
            'template_version' => $template->version,
            'mailing_id' => $mailingId,
            'event_id' => $about['event']->id ?? $about['participation']->event_id ?? $about['invoice']->event_id ?? null,
            'person_id' => $recipient->id,
            'to_address' => $address,
            'to_name' => $recipient->fullName(),
            'subject' => $rendered['subject'],
            'html' => $this->layout($rendered['subject'], $rendered['html'], $locale, $context['links']['preferences'], $unsubscribe),
            'text' => $rendered['text']."\n\n-- \n".self::textFooter().($unsubscribe !== null ? __('newsletter.footer', [], $locale).' '.$unsubscribe."\n" : '')
                .__('mail.footer_preferences', [], $locale).': '.$context['links']['preferences'],
            'kind' => $kind,
            'status' => $status,
            'attachments' => $attachments,
            'created_by_id' => auth()->id(),
        ]);
    }

    /**
     * A mail to an organisation of the address book (V11): an invoice, a reminder or a payment confirmation, to its
     * e-mail address. Null without an active template or an address.
     *
     * @param  array{event?: Event|null, invoice?: Invoice|null}  $about
     * @param  list<array<string, mixed>>|null  $attachments
     */
    public function queueToOrganisation(string $template, Organisation $recipient, array $about = [], ?array $attachments = null): ?OutgoingMail
    {
        $model = MailTemplate::query()->where('key', $template)->where('active', true)->with('contents')->first();
        $address = trim((string) $recipient->email);
        if ($model === null || $address === '') {
            return null;
        }
        $static = array_map(fn (string $path) => ['file' => $path, 'name' => basename($path)], array_values($model->attachments ?? []));
        $attachments = [...$static, ...($attachments ?? [])] ?: null;
        $locale = app()->getLocale();
        $rendered = $this->renderer->render($model, $locale, $this->placeholders->forOrganisation($recipient, $locale, $about));

        return OutgoingMail::query()->create([
            'sender_profile_id' => $model->sender_profile_id, 'mail_template_id' => $model->id, 'template_version' => $model->version,
            'event_id' => $about['event']->id ?? $about['invoice']->event_id ?? null, 'organisation_id' => $recipient->id,
            'to_address' => $address, 'to_name' => $recipient->name, 'subject' => $rendered['subject'],
            'html' => $this->layout($rendered['subject'], $rendered['html'], $locale, null),
            'text' => $rendered['text']."\n\n-- \n".rtrim(self::textFooter()),
            'kind' => 'transactional', 'status' => 'queued', 'attachments' => $attachments, 'created_by_id' => auth()->id(),
        ]);
    }

    private static function textFooter(): string
    {
        $footer = trim((string) Settings::get('mail_footer'));

        return $footer === '' ? '' : $footer."\n\n";
    }

    /**
     * A mail without template (e.g. admin notifications).
     */
    public function queueRaw(string $to, ?string $toName, string $subject, string $html, string $locale, string $kind = 'notification', ?int $personId = null): OutgoingMail
    {
        return OutgoingMail::query()->create([
            'to_address' => $to, 'to_name' => $toName, 'subject' => $subject, 'person_id' => $personId,
            'html' => $this->layout($subject, $html, $locale, null), 'text' => TemplateRenderer::toText($html),
            'kind' => $kind, 'status' => 'queued',
        ]);
    }

    /** Colour of buttons and of the line on top (MT06). */
    public static function colour(): string
    {
        $colour = (string) Settings::get('mail_color');

        return preg_match('/^#[0-9a-f]{6}$/i', $colour) === 1 ? $colour : '#1da029';
    }

    public function layout(string $subject, string $body, string $locale, ?string $preferences, ?string $unsubscribe = null): string
    {
        return view('mail.layout', [
            'subject' => $subject, 'body' => TemplateHtml::buttons($body, self::colour()), 'locale' => $locale,
            'organisation' => Placeholders::organisationName(), 'preferences' => $preferences, 'unsubscribe' => $unsubscribe,
        ])->render();
    }
}
