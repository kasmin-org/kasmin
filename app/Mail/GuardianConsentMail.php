<?php

namespace App\Mail;

use App\Support\Mail\Placeholders;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** The legal guardian a minor named on a public form is asked to confirm (V9, double opt-in). */
class GuardianConsentMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public string $child, public string $form, public string $url, public int $days) {}

    /**
     * A neutral subject with the name of the organisation (F12): the name typed into the form is not in it – a stranger must
     * not choose the subject of a mail of the organisation.
     */
    public function envelope(): Envelope
    {
        return new Envelope(subject: __('public_minors.mail_subject', ['organisation' => Placeholders::organisationName()]));
    }

    /**
     * The name typed into a form as it is shown in the mail (F12): letters, spaces, apostrophes and hyphens only, at most 80
     * characters – no address or link a mail program would make clickable.
     */
    public static function defused(string $name): string
    {
        $clean = trim((string) preg_replace(['/[^\p{L}\p{M}\s\'’-]/u', '/\s+/u'], ['', ' '], $name));

        return mb_substr($clean, 0, 80);
    }

    public function content(): Content
    {
        return new Content(view: 'mail.public-guardian-consent', text: 'mail.public-guardian-consent-text');
    }
}
