<?php

namespace App\Support\Mail;

use App\Models\AutomationRun;
use App\Models\Event;
use App\Models\OutgoingMail;
use App\Models\Person;
use App\Support\Auth\LoginLinks;
use App\Support\Auth\Logins;
use App\Support\Automations\Approvals;
use App\Support\Input\EmailAddress;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\URL;

/**
 * Personal login and approval links of mails (L02–L04, AT04). Stored mails only contain a placeholder; the link is made when the mail is
 * sent, so nobody can use the link of somebody else from the mail log, the review of a mailing or a backup.
 */
class MailLinks
{
    public const PLACEHOLDER = 'made-when-sending';

    /** Where the mail says until when its link is valid; replaced when the mail is sent. */
    public const UNTIL_PLACEHOLDER = '[[link-valid-until]]';

    /**
     * The address of a link in a mail sent during a request (review before 0.52): on the address of the installation (the public
     * address of the settings, else APP_URL – the one queued mails use as well), never on the host the request named. Whoever
     * asks for a login or confirmation mail chooses the Host header; on a server that answers for any host name the link would
     * otherwise lead to their server, with the token of the person in it.
     *
     * @param  array<int|string, mixed>|string  $parameters
     */
    public static function route(string $name, array|string $parameters = []): string
    {
        $base = rtrim((string) config('app.url'), '/');

        return $base !== '' ? $base.route($name, $parameters, false) : route($name, $parameters);
    }

    /**
     * Every address built from now on is on the address of the installation, with its scheme (review after 0.52): for the command
     * line and the web cron, whose own host and scheme are not the public ones. useOrigin() alone keeps the scheme of the request,
     * so "https://camp.example.org" became "http://camp.example.org" when APP_URL or the cron service said http.
     */
    public static function useInstallationAddress(): void
    {
        $base = rtrim((string) config('app.url'), '/');
        $scheme = parse_url($base, PHP_URL_SCHEME);
        if ($base === '' || ! in_array($scheme, ['http', 'https'], true)) {
            return;
        }
        URL::useOrigin($base);
        URL::forceScheme($scheme);
    }

    /**
     * An address of this installation that was built from the request (url(), route()) moved onto the address of the installation
     * (review after 0.52): links that others get by mail – the notifications of the administrators, written during the request of
     * whoever confirmed a sign-up or sent a form – never lead to the host that request named. Other addresses stay as they are.
     */
    public static function absolute(string $url): string
    {
        $base = rtrim((string) config('app.url'), '/');
        $root = rtrim(url('/'), '/');
        if ($base === '' || $root === $base) {
            return $url;
        }

        return $url === $root || str_starts_with($url, $root.'/') || str_starts_with($url, $root.'?') || str_starts_with($url, $root.'#')
            ? $base.substr($url, strlen($root)) : $url;
    }

    public static function placeholder(): string
    {
        return route('login.link', self::PLACEHOLDER);
    }

    public static function has(string $content): bool
    {
        return str_contains($content, '/login/link/'.self::PLACEHOLDER);
    }

    /**
     * Contents of the mail with the personal link.
     *
     * @return array{html: string, text: string}
     */
    public static function resolve(OutgoingMail $mail): array
    {
        $html = $mail->html;
        $text = $mail->text;
        if (self::has($html.$text)) {
            [$link, $until] = self::link($mail);
            [$html, $text] = [self::replace($html, $link), self::replace($text, $link)];
            $date = $until !== null ? Carbon::parse($until)->settings(['locale' => self::locale($mail)])->isoFormat('LL') : null;
            [$html, $text] = [self::until($html, $date), self::until($text, $date)];
        }
        // A summary holds several requests: each one has its own placeholder with the number of the run.
        if (preg_match_all('#/approvals/'.preg_quote(self::PLACEHOLDER, '#').'-(\d+)#', $html.$text, $m) > 0) {
            foreach (array_unique($m[1]) as $runId) {
                $link = self::approvalLink($mail, (int) $runId);
                $pattern = '#https?://[^\s"\'<>]*?/approvals/'.preg_quote(self::PLACEHOLDER, '#').'-'.$runId.'(?!\d)#';
                [$html, $text] = [(string) preg_replace($pattern, $link, $html), (string) preg_replace($pattern, $link, $text)];
            }
        }
        if (str_contains($html.$text, '/approvals/'.self::PLACEHOLDER)) {
            $link = self::approvalLink($mail);
            [$html, $text] = [self::replace($html, $link, 'approvals'), self::replace($text, $link, 'approvals')];
        }

        return ['html' => $html, 'text' => $text];
    }

    /** Puts in the date the link is valid until; without a personal link the sentence is left out. */
    public static function until(string $content, ?string $date): string
    {
        if ($date !== null) {
            return str_replace(self::UNTIL_PLACEHOLDER, $date, $content);
        }

        return (string) preg_replace(['#<p[^>]*>[^<]*'.preg_quote(e(self::UNTIL_PLACEHOLDER), '#').'[^<]*</p>#', '#\n\n[^\n]*'.preg_quote(self::UNTIL_PLACEHOLDER, '#').'[^\n]*#'], '', $content);
    }

    /** For previews and the log: the link becomes the given address, the date a hint that it is set when sending. */
    public static function preview(string $content, string $link = '#'): string
    {
        return str_replace([self::UNTIL_PLACEHOLDER, e(self::UNTIL_PLACEHOLDER)], __('mail.link_valid_until_preview'), self::replace($content, $link));
    }

    private static function locale(OutgoingMail $mail): string
    {
        $locale = $mail->person_id !== null ? (string) Person::query()->whereKey($mail->person_id)->value('locale') : '';

        return $locale !== '' ? $locale : app()->getLocale();
    }

    /** Replaces the placeholder, e.g. by the address of the portal where the mail is only shown. */
    public static function replace(string $content, string $link, string $path = 'login/link'): string
    {
        return (string) preg_replace('#https?://[^\s"\'<>]*?/'.$path.'/'.preg_quote(self::PLACEHOLDER, '#').'#', $link, $content);
    }

    /** Link to decide about a run; without the right receiver only the page in the admin interface, which needs a login. */
    private static function approvalLink(OutgoingMail $mail, ?int $runId = null): string
    {
        $ids = collect($mail->attachments ?? [])->pluck('approval_run_id')->filter()->map(fn ($id) => (int) $id);
        $id = $runId !== null ? ($ids->contains($runId) ? $runId : 0) : (int) ($ids->first() ?? 0);
        $run = $id > 0 ? AutomationRun::query()->with('automation')->find($id) : null;
        $person = $mail->person_id !== null ? Person::query()->find($mail->person_id) : null;
        $approvals = app(Approvals::class);
        // Only to a login address of an approver who may log in (not locked).
        if ($run === null || $person === null || ! $run->isPending() || Sender::testAddress() !== null || ! $person->mayLogIn()
            || Logins::addresses($person)->doesntContain('value', EmailAddress::normalise($mail->to_address)) || $approvals->approvers($run)->doesntContain('id', $person->id)) {
            return self::absolute(url('/admin/automation-runs'.($run !== null ? '/'.$run->id : '')));
        }

        return $approvals->link($run, $person);
    }

    /** @return array{0: string, 1: Carbon|null} the link and until when it is valid */
    private static function link(OutgoingMail $mail): array
    {
        $person = $mail->person_id !== null ? Person::query()->find($mail->person_id) : null;
        // In the test mode all mails go to somebody else, and an address may have been removed since the mail was made.
        // Only for people who may log in (not locked, not anonymised, old enough), and only in a mail to an address the person
        // logs in with: a mail to an address only for invoices or information (an accounting department, a relative) opens
        // nobody's portal.
        if ($person === null || ! $person->mayLogIn() || Sender::testAddress() !== null
            || Logins::find($mail->to_address)?->is($person) !== true) {
            return [self::route('login'), null];
        }
        $links = app(LoginLinks::class);
        $event = $mail->event_id !== null ? Event::query()->find($mail->event_id) : null;
        ['token' => $token, 'model' => $model] = $links->issue($person, 'mail_link', 'limited', $links->mailLinkMinutes($person, $event), $event?->id, $mail->to_address);

        return [self::route('login.link', $token), $model->expires_at];
    }
}
