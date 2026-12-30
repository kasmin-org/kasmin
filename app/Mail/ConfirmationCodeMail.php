<?php

namespace App\Mail;

use App\Support\Mail\Placeholders;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** The one-time code that confirms an administrator again before the key of the installation is shown. */
class ConfirmationCodeMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public string $name, public string $code, public int $minutes) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('system.key_backup.mail_subject', ['organisation' => Placeholders::organisationName()]));
    }

    public function content(): Content
    {
        return new Content(view: 'mail.simple', text: 'mail.simple-text', with: [
            'text' => __('system.key_backup.mail_text', ['name' => $this->name]), 'button' => '', 'url' => null,
            'codeLabel' => __('auth_link.code'), 'codeWhere' => __('system.key_backup.mail_where'), // the code itself is the property
            'note' => __('system.key_backup.mail_note', ['minutes' => $this->minutes]),
        ]);
    }
}
