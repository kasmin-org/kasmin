<?php

namespace App\Filament\Pages;

use App\Filament\Support\InArea;
use App\Models\SystemNotification;
use App\Models\User;
use App\Support\Auth\Reconfirm;
use App\Support\Mail\MailDns;
use App\Support\System\Disclaimer;
use App\Support\System\KeyBackup;
use App\Support\System\SystemNotifications;
use App\Support\System\SystemStatus;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\ViewErrorBag;

/**
 * System status for administrators (ST01, ST02): checks, PHP configuration, mail DNS records, system notifications.
 * Backups and the update have their own pages since B11.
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
        $user = auth()->user();

        return $user instanceof User && app(SystemNotifications::class)->administrators()->contains('id', $user->id);
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $user = auth()->user();
        $status = app(SystemStatus::class);
        $status->notify(app(SystemNotifications::class));

        return [
            'checks' => $status->checks(),
            'dns' => app(MailDns::class)->report(),
            'notifications' => SystemNotification::query()->whereNull('resolved_at')->orderByDesc('id')->get(),
            'cronDocs' => SystemStatus::docsUrl('admin/hosting'),
            'aboutDocs' => SystemStatus::docsUrl('admin/installation'),
            'keyDocs' => SystemStatus::docsUrl('admin/system').'#saving-the-key',
            'keyBackup' => [
                'saved' => app(KeyBackup::class)->lastSaved(),
                'method' => $user instanceof User ? app(Reconfirm::class)->method($user) : 'mail',
                'canEncrypt' => KeyBackup::canEncrypt(),
                // Errors of the form, from the controller after the redirect (a Livewire page has a bag of its own).
                'errors' => ($bag = session('errors')) instanceof ViewErrorBag ? array_values(array_merge(...array_map(fn (string $key) => $bag->getBag('default')->get($key), ['how', 'password', 'code']))) : [],
            ],
            'disclaimer' => app(Disclaimer::class)->accepted(),
        ];
    }
}
