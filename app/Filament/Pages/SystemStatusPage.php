<?php

namespace App\Filament\Pages;

use App\Filament\Support\InArea;
use App\Models\Person;
use App\Models\SystemNotification;
use App\Support\Mail\MailDns;
use App\Support\RequestMemo;
use App\Support\System\CronBudget;
use App\Support\System\CronCommands;
use App\Support\System\Disclaimer;
use App\Support\System\SystemNotifications;
use App\Support\System\SystemStatus;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

/**
 * System status for administrators (ST01, ST02): checks, PHP configuration, mail DNS records, system notifications.
 * Backups and the update have their own pages since B11; saving the key of the installation is on the backups page
 * (02e), next to what it is needed for.
 */
class SystemStatusPage extends Page
{
    use InArea;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedHeart;

    protected static ?string $slug = 'system';

    protected string $view = 'filament.pages.system-status';

    public static function getNavigationLabel(): string
    {
        return __('system.status.title');
    }

    public function getTitle(): string
    {
        return __('system.status.title');
    }

    /** Package 16: how many open notifications the person has dismissed – they are still open (counter at the menu item). */
    public static function getNavigationBadge(): ?string
    {
        $person = auth()->user();
        $count = RequestMemo::count('badge|'.self::class.'|'.($person instanceof Person ? $person->id : 0), fn (): int => $person instanceof Person ? app(SystemNotifications::class)->hiddenCount($person) : 0);

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): string
    {
        return 'warning';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        $count = (int) static::getNavigationBadge();

        return $count > 0 ? trans_choice('system.notifications.badge', $count, ['count' => $count]) : null;
    }

    public static function canAccess(): bool
    {
        $person = auth()->user();

        return $person instanceof Person && app(SystemNotifications::class)->administrators()->contains('id', $person->id);
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $status = app(SystemStatus::class);
        $status->notify(app(SystemNotifications::class));

        return [
            'checks' => $status->checks(),
            'dns' => app(MailDns::class)->report(),
            'notifications' => SystemNotification::query()->whereNull('resolved_at')->orderByDesc('id')->get(),
            'dismissed' => $this->dismissedIds(),
            'cronDocs' => SystemStatus::docsUrl('admin/hosting'),
            'aboutDocs' => SystemStatus::docsUrl('admin/installation'),
            'disclaimer' => app(Disclaimer::class)->accepted(),
            'cronBudget' => CronBudget::report(),
        ];
    }

    /** Package 16: "Dismiss" on this page – hides the card for the person itself; the notification stays open. */
    public function dismissNotification(int $id): void
    {
        abort_unless(self::canAccess(), 403);
        $person = auth()->user();
        if ($person instanceof Person) {
            app(SystemNotifications::class)->dismiss(SystemNotification::query()->findOrFail($id), $person);
        }
    }

    /** Package 16: "Show again" – a normal card for the person itself again. */
    public function restoreNotification(int $id): void
    {
        abort_unless(self::canAccess(), 403);
        $person = auth()->user();
        if ($person instanceof Person) {
            app(SystemNotifications::class)->restore(SystemNotification::query()->findOrFail($id), $person);
        }
    }

    /** @return list<int> the open notifications the person has dismissed */
    private function dismissedIds(): array
    {
        $person = auth()->user();

        return $person instanceof Person ? array_values(array_map(fn (SystemNotification $n): int => $n->id, app(SystemNotifications::class)->hiddenFor($person)->all())) : [];
    }

    /** "Create the address": the web cron gets its token (KASMIN_CRON_TOKEN in .env) where none is set yet. */
    public function createCronAddress(): void
    {
        abort_unless(self::canAccess(), 403);
        CronCommands::ensureToken()
            ? Notification::make()->title(__('system.cron_commands.web_created'))->success()->send()
            : Notification::make()->title(__('system.cron_commands.web_not_created'))->body(__('system.cron_commands.web_by_hand'))->danger()->send();
    }

    /** "Measure now" (0.48): the next call of the cron job measures how long the hoster lets it run. */
    public function measureCron(): void
    {
        abort_unless(self::canAccess(), 403);
        $person = auth()->user();
        CronBudget::requestMeasurement($person instanceof Person ? $person->fullName() : '');
        Notification::make()->title(__('system.cron_budget.requested'))->success()->send();
    }
}
