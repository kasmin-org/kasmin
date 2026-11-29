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

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('public_minors.mail_subject', ['child' => $this->child, 'organisation' => Placeholders::organisationName()]));
    }

    public function content(): Content
    {
        return new Content(view: 'mail.public-guardian-consent', text: 'mail.public-guardian-consent-text');
    }
}
