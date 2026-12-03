<?php

namespace App\Filament\Pages;

use App\Filament\Support\InArea;
use App\Models\Person;
use App\Models\SystemNotification;
use App\Support\Mail\MailDns;
use App\Support\System\CronBudget;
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
            'cronDocs' => SystemStatus::docsUrl('admin/hosting'),
            'aboutDocs' => SystemStatus::docsUrl('admin/installation'),
            'disclaimer' => app(Disclaimer::class)->accepted(),
            'cronBudget' => CronBudget::report(),
        ];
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
