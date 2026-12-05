<?php

namespace App\Mail;

use App\Support\Mail\Placeholders;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * P27: somebody asked for a login with an address Kasmin knows that does not open a login (e.g. an address taken over from a
 * merged duplicate, which never brings "login" along). The mail says so without naming the right address or the person; it
 * goes only to the address itself, at most once a day (Logins::noticeWithoutLogin).
 */
class NoLoginWithAddressMail extends Mailable
{
    use Queueable, SerializesModels;

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('auth_link.no_login_subject', ['organisation' => Placeholders::organisationName()]));
    }

    public function content(): Content
    {
        return new Content(view: 'mail.simple', text: 'mail.simple-text', with: [
            'text' => __('auth_link.no_login_text', ['organisation' => Placeholders::organisationName()]), 'button' => '', 'url' => null,
            'note' => __('auth_link.no_login_note'),
        ]);
    }
}
