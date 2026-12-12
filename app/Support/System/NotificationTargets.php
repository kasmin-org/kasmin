<?php

namespace App\Support\System;

use App\Support\Accounting\FourEyes;
use App\Support\Accounting\Retention;
use App\Support\Forms\FieldLabels;
use App\Support\People\MembershipOverlaps;
use App\Support\Proxy\ProxyMonitor;
use Illuminate\Support\Facades\DB;

/**
 * Package 16: where every system notification leads. A notification has a button that names its goal – a setting or a page in
 * Kasmin ("Open the proxy settings", "Save the key") instead of "Learn more" –, and at most a second, small link: the guide
 * ("Guide"), or the system status where Kasmin has no page to fix the cause (the cron job, PHP, APP_DEBUG, the database
 * server, files that can be downloaded: "Open the guide" + "Open the system status").
 *
 * One place for all of them: SystemNotifications::raise() takes the links from here, the update converts the open
 * notifications stored before (refresh()), and a test makes sure that every key Kasmin raises has a target.
 *
 *   key                         button                                  second link
 *   proxy_cloudflare_*          Open the proxy settings                 Guide (reverse proxies)
 *   public_url_missing          Check the public address                Guide
 *   app_key_not_saved           Save the key                            Guide
 *   database_engine             Open the system status                  Guide
 *   expense_four_eyes           Open the accounting settings            Guide
 *   retention_choose            Open the accounting settings            Guide
 *   accounting_booking          Open the periods                        Guide
 *   form_duplicate_labels       Open the forms                          Guide
 *   membership_overlaps         Show the people concerned (filtered)    Open the system status
 *   email_case_collisions       Open the duplicates (update to N6)      Guide (login)
 *   kasmin_update:*             Open the update (page in Kasmin)        –
 *   cron_*, php_lowest:*, app_debug, database_version, files_exposed
 *                               Open the guide                          Open the system status
 */
final class NotificationTargets
{
    /** The labels of the buttons, in lang/<locale>/system.php under "notification_actions". */
    public const array ACTIONS = ['proxy_settings', 'public_url', 'key_backup', 'system_status', 'accounting_settings', 'periods', 'forms',
        'overlapping_people', 'update', 'guide', 'guide_open', 'public_forms', 'events', 'people', 'duplicates'];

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
            $key === 'public_url_missing' => [PublicUrl::settingsUrl(), 'public_url', $guide('admin/system'), 'guide'],
            $key === 'app_key_not_saved' => [KeyBackup::pageUrl(), 'key_backup', KeyBackup::docsUrl(), 'guide'],
            $key === 'database_engine' => [$status, 'system_status', $guide('admin/hosting'), 'guide'],
            $key === FourEyes::NOTIFICATION, $key === Retention::CHOOSE => [url('/admin/settings/accounting'), 'accounting_settings', $guide('admin/accounting'), 'guide'],
            $key === 'accounting_booking' => [url('/admin/periods'), 'periods', $guide('admin/accounting'), 'guide'],
            $key === FieldLabels::NOTIFICATION => [url('/admin/forms'), 'forms', $guide('admin/forms'), 'guide'],
            $key === MembershipOverlaps::NOTIFICATION => [MembershipOverlaps::peopleUrl(), 'overlapping_people', $status, 'system_status'],
            str_starts_with($key, 'kasmin_update:') => [url('/admin/updates'), 'update', null, null],
            str_starts_with($key, 'cron_') => [$guide('admin/hosting'), 'guide_open', $status, 'system_status'],
            str_starts_with($key, 'php_lowest:') => [$guide('development/versioning'), 'guide_open', $status, 'system_status'],
            $key === 'app_debug' => [$guide('admin/system'), 'guide_open', $status, 'system_status'],
            $key === 'database_version' => [$guide('admin/hosting'), 'guide_open', $status, 'system_status'],
            $key === 'files_exposed' => [$guide('admin/installation-problems'), 'guide_open', $status, 'system_status'],
            // Raised once by an update of an earlier version (migrations).
            $key === 'signup_form_off' => [url('/admin/public-forms'), 'public_forms', $guide('admin/registration'), 'guide'],
            $key === 'expense_flat_rates_moved' => [url('/admin/events'), 'events', $guide('admin/expenses'), 'guide'],
            $key === 'one_legal_guardian_per_child' => [url('/admin/people'), 'people', $guide('admin/families'), 'guide'],
            $key === 'email_case_collisions' => [url('/admin/duplicates'), 'duplicates', $guide('admin/login'), 'guide'],
            default => [null, null, null, null],
        };

        return ['url' => $url, 'action' => $action, 'second_url' => $second, 'second_action' => $secondAction];
    }

    /**
     * The update (package 16): the open notifications stored before get the links of their key; the warning "no request through
     * Cloudflare" is resolved – no request at all is no fault any more (ProxyMonitor::checkDirect()).
     *
     * @return int how many notifications were changed
     */
    public static function refresh(): int
    {
        DB::table('system_notifications')->where('key', ProxyMonitor::UNUSED)->whereNull('resolved_at')->update(['resolved_at' => now(), 'updated_at' => now()]);
        $changed = 0;
        foreach (DB::table('system_notifications')->whereNull('resolved_at')->orderBy('id')->get(['id', 'key', 'url']) as $row) {
            $links = self::for(is_string($row->key) ? $row->key : '');
            if ($links['url'] === null) {
                // Unknown key (from a newer version or a plugin): its address stays; the button says where it leads in general.
                $links = ['url' => is_string($row->url) && $row->url !== '' ? $row->url : null, 'action' => null, 'second_url' => null, 'second_action' => null];
            }
            DB::table('system_notifications')->where('id', $row->id)->update($links + ['updated_at' => now()]);
            $changed++;
        }

        return $changed;
    }
}
