<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * The login mail: a link that works in every browser and – if a browser asked for it – a code for that browser only
 * (LoginLinks). The code stands in the subject, so it shows in the notification on a phone (02b); the host is the one of
 * the link, i.e. the public address of the installation.
 */
class LoginLinkMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public string $name, public string $url, public ?string $code, public int $minutes, public ?string $intro = null) {}

    /** The address the link opens, e.g. demo-de.kasmin.org. */
    public function host(): string
    {
        $host = parse_url($this->url, PHP_URL_HOST);

        return is_string($host) && $host !== '' ? $host : (string) config('app.name');
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->code !== null
            ? __('auth_link.mail_subject_code', ['code' => $this->code, 'host' => $this->host()])
            : __('auth_link.mail_subject_link', ['host' => $this->host()]));
    }

    public function content(): Content
    {
        return new Content(view: 'mail.simple', text: 'mail.simple-text', with: [
            'text' => [__('auth_link.mail_greeting', ['name' => $this->name]), $this->intro ?? __('auth_link.mail_intro')], 'button' => __('auth_link.mail_button'), 'url' => $this->url,
            'code' => $this->code, 'codeLabel' => __('auth_link.mail_code_label'), 'codeWhere' => __('auth_link.mail_code_where'),
            'note' => __('auth_link.mail_validity', ['minutes' => $this->minutes]),
        ]);
    }
}
