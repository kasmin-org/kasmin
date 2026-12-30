<?php

namespace App\Support\Mail\Direct;

use App\Models\MailAccount;
use App\Support\System\TimeBudget;

/** Direct delivery with the mail account of the installation: the mailer "direct" of Laravel and the queue use the same transport. */
final class DirectDelivery
{
    /** A page is answered before the web server gives up (usually after 30 seconds). */
    private const float REQUEST_SECONDS = 25.0;

    /** @param  MailAccount|null  $account  null: the one of the installation, read when a mail goes out */
    public static function transport(?MailAccount $account = null): DirectTransport
    {
        return new DirectTransport(fn (): DirectSettings => ($account ?? MailAccount::main())?->directSettings() ?? new DirectSettings, seconds: self::seconds(...));
    }

    /**
     * How long the delivery of the next mail may take: in a request what is left of 25 seconds, at most 20; the cron job may take longer, up to
     * its own end. A few seconds always, so that a late mail is at least tried.
     */
    public static function seconds(): float
    {
        $end = TimeBudget::deadline();
        $left = $end === null ? 60.0 : $end - microtime(true);
        if (! app()->runningInConsole()) {
            $started = request()->server('REQUEST_TIME_FLOAT');
            $left = min($left, 20.0, self::REQUEST_SECONDS - (microtime(true) - (is_numeric($started) ? (float) $started : microtime(true))));
        }

        return max(4.0, min(60.0, $left));
    }
}
