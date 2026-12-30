<?php

namespace App\Support\System;

use App\Support\Accounting\FourEyes;
use App\Support\Mail\Direct\DirectMonitor;
use App\Support\People\MembershipOverlaps;
use App\Support\Proxy\ProxyMonitor;

/**
 * Where every system notification leads. A notification has a button that names its goal – a setting or a page in
 * Kasmin ("Open the proxy settings", "Save the key") instead of "Learn more" –, and at most a second, small link: the guide
 * ("Guide"), or the system status where Kasmin has no page to fix the cause (the cron job, PHP, APP_DEBUG, the database
 * server, files that can be downloaded: "Open the guide" + "Open the system status").
 *
 * One place for all of them: SystemNotifications::raise() takes the links from here, and a test makes sure that every key
 * Kasmin raises has a target.
 *
 *   key                         button                                  second link
 *   proxy_cloudflare_*          Open the proxy settings                 Guide (reverse proxies)
 *   public_url_missing          Check the public address                Guide
 *   app_key_not_saved           Save the key                            Guide
 *   database_engine             Open the system status                  Guide
 *   expense_four_eyes           Open the accounting settings            Guide
 *   accounting_booking          Open the periods                        Guide
 *   membership_overlaps         Show the people concerned (filtered)    Open the system status
 *   mail_dkim_lost              Open e-mail sending                     Guide (DKIM)
 *   kasmin_update:*             Open the update (page in Kasmin)        –
 *   cron_*, php_lowest:*, app_debug, database_version, files_exposed
 *                               Open the guide                          Open the system status
 */
final class NotificationTargets
{
    /** The labels of the buttons, in lang/<locale>/system.php under "notification_actions". */
    public const array ACTIONS = ['proxy_settings', 'public_url', 'key_backup', 'system_status', 'accounting_settings', 'periods',
        'overlapping_people', 'mail_sending', 'update', 'guide', 'guide_open'];

    /**
     * The links of a notification by its key; null where no target is known.
     *
     * @return array{url: string|null, action: string|null, second_url: string|null, second_action: string|null}
     */
    public static function for(string $key): array
    {
        $status = url('/admin/system');
        $guide = fn (string $page): string => Docs::url($page);
        [$url, $action, $second, $secondAction] = match (true) {
            str_starts_with($key, 'proxy_cloudflare_') => [ProxyMonitor::settingsUrl(), 'proxy_settings', ProxyMonitor::docsUrl(), 'guide'],
            $key === 'public_url_missing' => [PublicUrl::settingsUrl(), 'public_url', $guide('administration/system'), 'guide'],
            $key === 'app_key_not_saved' => [KeyBackup::pageUrl(), 'key_backup', KeyBackup::docsUrl(), 'guide'],
            $key === 'database_engine' => [$status, 'system_status', $guide('installation/technical/database'), 'guide'],
            $key === FourEyes::NOTIFICATION => [url('/admin/settings/accounting'), 'accounting_settings', $guide('accounting/chart-of-accounts'), 'guide'],
            $key === 'accounting_booking' => [url('/admin/periods'), 'periods', $guide('accounting/bookings'), 'guide'],
            $key === MembershipOverlaps::NOTIFICATION => [MembershipOverlaps::peopleUrl(), 'overlapping_people', $status, 'system_status'],
            str_starts_with($key, 'kasmin_update:') => [url('/admin/updates'), 'update', null, null],
            str_starts_with($key, 'cron_') => [$guide('installation/cron'), 'guide_open', $status, 'system_status'],
            str_starts_with($key, 'php_lowest:') => [$guide('development/versioning'), 'guide_open', $status, 'system_status'],
            $key === DirectMonitor::NOTIFICATION => [url('/admin/mail-accounts'), 'mail_sending', $guide('installation/mail-server').'#dkim', 'guide'],
            $key === 'app_debug' => [$guide('installation/troubleshooting'), 'guide_open', $status, 'system_status'],
            $key === 'database_version' => [$guide('installation/technical/requirements'), 'guide_open', $status, 'system_status'],
            $key === 'files_exposed' => [$guide('installation/troubleshooting'), 'guide_open', $status, 'system_status'],
            default => [null, null, null, null],
        };

        return ['url' => $url, 'action' => $action, 'second_url' => $second, 'second_action' => $secondAction];
    }
}
