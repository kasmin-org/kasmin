<?php

namespace App\Support;

use App\Models\MailAccount;
use App\Support\Mail\Sender;
use App\Support\System\PublicUrl;
use Illuminate\Database\QueryException;

/**
 * Applies settings from the database to the running application: public URL, time zone, digest time, approval days, and the default
 * mail account for mails sent directly (login links). The database wins over environment variables (DK02).
 */
class RuntimeSettings
{
    public static function apply(): void
    {
        try {
            // 02e: the public address wins over APP_URL (kept as kasmin.app_url for the system status). Until it is confirmed,
            // links of commands and mails go to its proposal (the address an administrator used last, else APP_URL), and the
            // system status shows a red line.
            config(['kasmin.app_url' => config('kasmin.app_url') ?? config('app.url')]);
            $url = PublicUrl::get();
            if ($url !== null) {
                config(['app.url' => $url]);
            }
            // Links in mails and commands; web requests use their own address (the web cron: PublicUrl). Without a public address
            // a command uses APP_URL anyway – forced only when the proposal is another address.
            if (app()->runningInConsole() && ($url !== null || PublicUrl::forLinks() !== PublicUrl::normalize(PublicUrl::appUrl()))) {
                PublicUrl::useForLinks();
            }
            $zone = Settings::get('timezone');
            if ($zone !== null && in_array($zone, timezone_identifiers_list(), true)) {
                config(['app.timezone' => $zone]);
                date_default_timezone_set($zone);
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
            $account = $account !== null && $account->delivery === 'smtp' && $account->smtp_host ? $account : null;
            if ($account !== null) {
                $from = $account->senderProfiles()->orderBy('id')->first();
                config([
                    'mail.default' => 'smtp',
                    'mail.mailers.smtp' => [
                        'transport' => 'smtp', 'scheme' => $account->smtp_encryption === 'ssl' ? 'smtps' : 'smtp', 'require_tls' => true,
                        'host' => $account->smtp_host, 'port' => $account->smtp_port, 'username' => $account->smtp_username, 'password' => $account->smtp_password,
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
