<?php

namespace App\Support\Mail;

use App\Models\Event;
use App\Models\Form;
use App\Models\Group;
use App\Models\Invoice;
use App\Models\MailTemplate;
use App\Models\Membership;
use App\Models\Organisation;
use App\Models\OutgoingMail;
use App\Models\Participation;
use App\Models\Person;
use App\Support\Language;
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
     * @param  array{event?: Event|null, participation?: Participation|null, participations?: list<Participation>, invoice?: Invoice|null, children?: list<Person>, login?: bool, group?: Group|null, offer_until?: Carbon|null, membership?: Membership|null, membership_end?: array{invoice?: string, cancelled?: list<string>}, form?: Form|null}  $about
     * @param  list<array<string, mixed>>|null  $attachments  generated attachments, e.g. [['invoice_id' => 1, 'paid' => false]] (MT08)
     */
    public function queue(string|MailTemplate $template, Person $recipient, array $about = [], string $kind = 'transactional', string $status = 'queued', ?int $mailingId = null, ?array $attachments = null, ?bool $letter = null): ?OutgoingMail
    {
        $template = is_string($template) ? MailTemplate::query()->where('key', $template)->where('active', true)->first() : $template;
        $address = $recipient->primaryEmail();
        // By post (V10): the mail becomes a letter of the print queue instead – also without an e-mail address. A newsletter is
        // never a letter (it is subscribed to with an address and unsubscribed by its link).
        // A mailing decides the way itself (package 21: e-mail, post or both) and passes it.
        $letter = Letters::used() && ($letter ?? $recipient->postal_mail) && $kind !== 'newsletter' && $recipient->getAttribute('anonymised_at') === null;
        if ($template === null || ($address === null && ! $letter)) {
            return null;
        }
        $static = array_map(fn (string $path) => ['file' => $path, 'name' => basename($path)], array_values($template->attachments ?? []));
        $attachments = [...$static, ...($attachments ?? [])] ?: null;
        $locale = Language::current();
        $context = $this->placeholders->for($recipient, $locale, $letter ? ['login' => false] + $about : $about); // no personal link on paper
        $rendered = $this->renderer->render($template, $context, strict: $mailingId === null);
        if ($letter) {
            return $this->letter($template, $rendered, ['person_id' => $recipient->id, 'to_name' => $recipient->fullName(),
                'event_id' => $about['event']->id ?? $about['participation']->event_id ?? $about['invoice']->event_id ?? null], $kind, $status, $mailingId, $attachments);
        }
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
     * e-mail address – or a letter of the print queue when it gets them by post or has no address (V10). Null without an
     * active template.
     *
     * @param  array{event?: Event|null, invoice?: Invoice|null}  $about
     * @param  list<array<string, mixed>>|null  $attachments
     */
    public function queueToOrganisation(string $template, Organisation $recipient, array $about = [], ?array $attachments = null): ?OutgoingMail
    {
        $model = MailTemplate::query()->where('key', $template)->where('active', true)->first();
        $address = trim((string) $recipient->email);
        $letter = Letters::used() && ($recipient->postal_mail || $address === ''); // by post, or without an e-mail address (V10)
        if ($model === null || ($address === '' && ! $letter)) {
            return null;
        }
        $static = array_map(fn (string $path) => ['file' => $path, 'name' => basename($path)], array_values($model->attachments ?? []));
        $attachments = [...$static, ...($attachments ?? [])] ?: null;
        $locale = app()->getLocale();
        $rendered = $this->renderer->render($model, $this->placeholders->forOrganisation($recipient, $locale, $about));
        if ($letter) {
            return $this->letter($model, $rendered, ['organisation_id' => $recipient->id, 'to_name' => $recipient->name,
                'event_id' => $about['event']->id ?? $about['invoice']->event_id ?? null], 'transactional', 'queued', null, $attachments);
        }

        return OutgoingMail::query()->create([
            'sender_profile_id' => $model->sender_profile_id, 'mail_template_id' => $model->id, 'template_version' => $model->version,
            'event_id' => $about['event']->id ?? $about['invoice']->event_id ?? null, 'organisation_id' => $recipient->id,
            'to_address' => $address, 'to_name' => $recipient->name, 'subject' => $rendered['subject'],
            'html' => $this->layout($rendered['subject'], $rendered['html'], $locale, null),
            'text' => $rendered['text']."\n\n-- \n".rtrim(self::textFooter()),
            'kind' => 'transactional', 'status' => 'queued', 'attachments' => $attachments, 'created_by_id' => auth()->id(),
        ]);
    }

    /**
     * A letter instead of a mail (V10): an entry of the mail log on the channel "post", waiting on the page "To print"
     * (held with its mailing until the mailing is sent). Its body is the body of the mail, without the frame, the links of
     * the footer and the link to unsubscribe – paper has none.
     *
     * @param  array{subject: string, html: string, text: string}  $rendered
     * @param  array{person_id?: int, organisation_id?: int, to_name: string, event_id: int|null}  $to
     * @param  list<array<string, mixed>>|null  $attachments
     */
    private function letter(MailTemplate $template, array $rendered, array $to, string $kind, string $status, ?int $mailingId, ?array $attachments): OutgoingMail
    {
        return OutgoingMail::query()->create($to + [
            'sender_profile_id' => $template->sender_profile_id, 'mail_template_id' => $template->id, 'template_version' => $template->version,
            'mailing_id' => $mailingId, 'to_address' => '', 'subject' => $rendered['subject'],
            'html' => TemplateHtml::buttons($rendered['html'], self::colour()), 'text' => $rendered['text'],
            'kind' => $kind, 'status' => $status === 'held' ? 'held' : 'print', 'channel' => 'post', 'attachments' => $attachments,
            'created_by_id' => auth()->id(),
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

    /**
     * The standard colour of the buttons (package 09): the dark green of the buttons of the portal (kasmin-600). White text on
     * it has a contrast of 5.1:1 – WCAG 2.2 AA needs 4.5:1; the Kasmin green of the logo (#1da029) has only 3.4:1.
     */
    public const string COLOUR = '#187f22';

    /** Colour of buttons and of the line on top (MT06). */
    public static function colour(): string
    {
        $colour = (string) Settings::get('mail_color');

        return preg_match('/^#[0-9a-f]{6}$/i', $colour) === 1 ? $colour : self::COLOUR;
    }

    public function layout(string $subject, string $body, string $locale, ?string $preferences, ?string $unsubscribe = null): string
    {
        return view('mail.layout', [
            'subject' => $subject, 'body' => TemplateHtml::buttons($body, self::colour()), 'locale' => $locale,
            'organisation' => Placeholders::organisationName(), 'preferences' => $preferences, 'unsubscribe' => $unsubscribe,
        ])->render();
    }
}
