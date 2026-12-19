<?php

namespace App\Support;

use App\Models\MailAccount;
use App\Support\Mail\MailEncryption;
use App\Support\Mail\MailLinks;
use App\Support\Mail\Sender;
use App\Support\System\PublicUrl;
use Illuminate\Database\QueryException;

/**
 * Applies settings from the database to the running application: public URL, time zone, digest time, approval days, and the default
 * mail account for mails sent directly (login links). The database wins over environment variables (DK02).
 */
class RuntimeSettings
{
    /** How long a page waits for each answer of the mail server when it sends a mail itself, e.g. a login link. */
    public const int WEB_MAIL_SECONDS = 15;

    /** The same for the web cron: nobody waits, but the request has a limit; some servers keep a sender waiting on purpose. */
    public const int CRON_MAIL_SECONDS = 30;

    public static function apply(): void
    {
        try {
            // 02e: the public address wins over APP_URL (kept as kasmin.app_url for the system status). Until it is confirmed,
            // links of commands and mails go to APP_URL (never to the proposal), and the system status shows a red line.
            config(['kasmin.app_url' => config('kasmin.app_url', config('app.url'))]);
            $url = PublicUrl::get();
            if ($url !== null) {
                config(['app.url' => $url]);
            }
            // Links in mails and commands go to the address of the installation (the public address, else APP_URL – never an
            // unconfirmed proposal), with its scheme; web requests use their own address (review after 0.52, 02e).
            if (app()->runningInConsole()) {
                MailLinks::useInstallationAddress();
            }
            // Package 11 (P07): PHP and the database work in UTC; the time zone of the settings is the one times are shown and
            // entered in (LocalTime), and the one of the scheduler (daily times such as 05:00 are local).
            $zone = Settings::get('timezone');
            if ($zone === null || $zone === '' || LocalTime::valid($zone)) {
                $zone = $zone === null || $zone === '' ? 'UTC' : $zone;
                config(['kasmin.timezone' => $zone, 'app.schedule_timezone' => $zone]);
            }
            foreach (['digest_time' => 'kasmin.digest_time', 'approval_days' => 'kasmin.approval_days'] as $key => $config) {
                $value = Settings::get($key);
                if ($value !== null && $value !== '') {
                    config([$config => $key === 'approval_days' ? (int) $value : $value]);
                }
            }
            // Test mode (MS08) for mails sent directly, e.g. login links; the queue does the same in Sender.
            if (Sender::testAddress() !== null) {
                config(['mail.to' => ['address' => Sender::testAddress(), 'name' => 'Kasmin test mode']]);
            }
            $account = MailAccount::main();
            $account = $account !== null && $account->usesSmtp() && $account->smtp_host ? $account : null;
            if ($account !== null) {
                $from = $account->senderProfiles()->orderBy('id')->first();
                config([
                    'mail.default' => 'smtp',
                    'mail.mailers.smtp' => [
                        'transport' => 'smtp', 'scheme' => MailEncryption::scheme($account->smtp_encryption), ...MailEncryption::mailerOptions($account->smtp_encryption),
                        'host' => $account->smtp_host, 'port' => $account->smtp_port, 'username' => $account->smtp_username, 'password' => $account->smtp_password,
                        // Somebody waits for the page: a server that says nothing is given up after some seconds, not after the 60 of PHP.
                        'timeout' => match (true) {
                            app()->runningInConsole() => null,
                            request()->is('system/cron', 'system/hooks/*') => self::CRON_MAIL_SECONDS,
                            default => self::WEB_MAIL_SECONDS,
                        },
                    ],
                ]);
                if ($from !== null) {
                    config(['mail.from' => ['address' => $from->from_address, 'name' => $from->from_name]]);
                }
            }
        } catch (QueryException) {
            // Not installed yet, or an older database that needs the upgrade first.
        } catch (\Throwable $e) {
            report($e); // e.g. an unreadable password after a changed APP_KEY: keep the environment's settings
        }
    }
}
