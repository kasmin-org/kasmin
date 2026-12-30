<?php

namespace App\Support\Mail\Direct;

use App\Models\MailAccount;
use App\Support\System\TimeBudget;
use Closure;

/** Direct delivery with the mail account of the installation: the mailer "direct" of Laravel and the queue use the same transport. */
final class DirectDelivery
{
    /** A page is answered before the web server gives up (usually after 30 seconds); the end of a mail may take a little longer (SmtpConnection). */
    private const float REQUEST_SECONDS = 22.0;

    /** A mail nobody waits for in the cron job. */
    private const float MOST_SECONDS = 120.0;

    /** Less than the usual time, see within(). */
    private static ?float $limit = null;

    /** @param  MailAccount|null  $account  null: the one of the installation, read when a mail goes out */
    public static function transport(?MailAccount $account = null): DirectTransport
    {
        return new DirectTransport(fn (): DirectSettings => ($account ?? MailAccount::main())?->directSettings() ?? new DirectSettings, seconds: self::seconds(...));
    }

    /**
     * How long the delivery of the next mail may take: in the cron job up to its own end, also when it is called over the web; in a request what is
     * left of it, at most 18 seconds. A few seconds always, so that a late mail is at least tried.
     */
    public static function seconds(): float
    {
        $end = TimeBudget::deadline();
        if ($end !== null) {
            $left = $end - microtime(true);
        } elseif (app()->runningInConsole()) {
            $left = 60.0;
        } else {
            $started = request()->server('REQUEST_TIME_FLOAT');
            $left = min(18.0, self::REQUEST_SECONDS - (microtime(true) - (is_numeric($started) ? (float) $started : microtime(true))));
        }

        return max(4.0, min(self::MOST_SECONDS, $left, self::$limit ?? INF));
    }

    /**
     * Mails sent in $work get at most this many seconds each: for addresses that anybody can type, so that a slow mail server does not hold PHP.
     *
     * @template T
     *
     * @param  Closure(): T  $work
     * @return T
     */
    public static function within(float $seconds, Closure $work): mixed
    {
        $before = self::$limit;
        self::$limit = $seconds;
        try {
            return $work();
        } finally {
            self::$limit = $before;
        }
    }
}
