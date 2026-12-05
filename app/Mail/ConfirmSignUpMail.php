<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Confirmation of a sign-up (RG02). Since 02b like the login mail: a link that works anywhere and – for a sign-up made in a
 * browser – a code in the subject and in a large block, valid only in that browser (SignUps). A sign-up without a browser (the
 * API) gets only the link; its subject names the host the same way (30B): "Confirmation link for demo.example.org".
 */
class ConfirmSignUpMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public string $name, public string $url, public int $days, public ?string $code = null) {}

    /** The address the link opens, e.g. demo-de.kasmin.org. */
    public function host(): string
    {
        $host = parse_url($this->url, PHP_URL_HOST);

        return is_string($host) && $host !== '' ? $host : (string) config('app.name');
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->code !== null
            ? __('portal.mail_sign_up_subject_code', ['code' => $this->code, 'host' => $this->host()])
            : __('portal.mail_sign_up_subject_link', ['host' => $this->host()]));
    }

    public function content(): Content
    {
        return new Content(view: 'mail.simple', text: 'mail.simple-text', with: [
            'text' => __('portal.mail_sign_up_text', ['name' => $this->name]), 'button' => __('public.confirm'), 'url' => $this->url, 'note' => __('portal.mail_sign_up_note', ['days' => $this->days]),
            'code' => $this->code, 'codeLabel' => __('portal.mail_sign_up_code_label'), 'codeWhere' => __('portal.mail_sign_up_code_where'),
        ]);
    }
}
