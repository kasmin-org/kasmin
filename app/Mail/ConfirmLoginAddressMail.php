<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Asks the person who set Kasmin up to confirm the address it logs in with. The link is that of a login mail, but the person is logged in
 * already: the button says what it is for.
 */
class ConfirmLoginAddressMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public string $name, public string $url, public int $minutes) {}

    public function envelope(): Envelope
    {
        $host = parse_url($this->url, PHP_URL_HOST);

        return new Envelope(subject: __('auth_link.confirm_subject', ['host' => is_string($host) && $host !== '' ? $host : config()->string('app.name')]));
    }

    public function content(): Content
    {
        return new Content(view: 'mail.simple', text: 'mail.simple-text', with: [
            'text' => [__('auth_link.mail_greeting', ['name' => $this->name]), __('auth_link.unconfirmed_mail')], 'button' => __('auth_link.confirm_button'), 'url' => $this->url,
            'note' => __('auth_link.confirm_note', ['minutes' => $this->minutes]),
        ]);
    }
}
