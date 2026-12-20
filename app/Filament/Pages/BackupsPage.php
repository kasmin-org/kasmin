<?php

namespace App\Filament\Pages;

use App\Filament\Support\InArea;
use App\Models\Person;
use App\Support\Auth\Reconfirm;
use App\Support\Backup\Backups;
use App\Support\Backup\DatabaseRestore;
use App\Support\Backup\RemoteBackup;
use App\Support\System\KeyBackup;
use App\Support\System\SystemNotifications;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\ViewErrorBag;

/**
 * Backups for administrators: the nightly backups, a backup now, download, restore and decrypting a copy,
 * and saving the key of the installation (here, no longer on the system page): a backup alone does not open safety sheets, IBANs and the
 * passwords of the settings – they need the key, which is not part of any backup.
 */
class BackupsPage extends Page
{
    use InArea;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCircleStack;

    protected static ?string $slug = 'backups';

    protected string $view = 'filament.pages.backups';

    public static function getNavigationLabel(): string
    {
        return __('system.backup.title');
    }

    public function getTitle(): string
    {
        return __('system.backup.title');
    }

    public static function canAccess(): bool
    {
        $person = auth()->user();

        return $person instanceof Person && app(SystemNotifications::class)->administrators()->contains('id', $person->id);
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $person = auth()->user();

        return [
            'backups' => array_slice(app(Backups::class)->all(), 0, 12),
            'remote' => RemoteBackup::configured() ? RemoteBackup::state() : null,
            'passphrase' => RemoteBackup::secret('backup_passphrase') !== '',
            'restore' => DatabaseRestore::available(),
            'keyDocs' => KeyBackup::docsUrl(),
            'keyBackup' => [
                'saved' => app(KeyBackup::class)->lastSaved(),
                'method' => $person instanceof Person ? app(Reconfirm::class)->method($person) : 'mail',
                'canEncrypt' => KeyBackup::canEncrypt(),
                // Errors of the form, from the controller after the redirect (a Livewire page has a bag of its own).
                'errors' => ($bag = session('errors')) instanceof ViewErrorBag ? array_values(array_merge(...array_map(fn (string $key) => $bag->getBag('default')->get($key), ['how', 'password', 'code']))) : [],
            ],
        ];
    }
}
