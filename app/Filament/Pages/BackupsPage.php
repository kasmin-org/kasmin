<?php

namespace App\Filament\Pages;

use App\Filament\Support\InArea;
use App\Http\Controllers\System\KeyBackupController;
use App\Models\Person;
use App\Support\Auth\FreshLogin;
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
 * and saving the key of the installation (here, no longer on the system page): a backup alone does not open health forms, IBANs and the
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
        return [
            'backups' => array_slice(app(Backups::class)->all(), 0, 12),
            'remote' => RemoteBackup::configured() ? RemoteBackup::state() : null,
            'passphrase' => RemoteBackup::secret('backup_passphrase') !== '',
            'restore' => DatabaseRestore::available(),
            'keyDocs' => KeyBackup::docsUrl(),
            'keyBackup' => $this->keyBackup(),
            // Errors of the forms for restoring and opening a backup, from the controller after the redirect (a Livewire page has a bag of its own).
            'restoreErrors' => self::errors('restore'), 'decryptErrors' => self::errors('decrypt'),
        ];
    }

    /** @return array<string, string> the messages of one form, each once */
    private static function errors(string $form): array
    {
        $errors = session('errors');
        $said = [];
        foreach ($errors instanceof ViewErrorBag ? $errors->getBag($form)->all() : [] as $message) {
            if (is_string($message)) {
                $said[$message] = $message;
            }
        }

        return $said;
    }

    /**
     * What the part "Save the key" shows first: nothing more to confirm after a fresh login, the field for a code that is on its way, or the button that
     * sends one.
     *
     * @return array{saved: string|null, canEncrypt: bool, fresh: int, step: 'fresh'|'code'|'mail', address: string}
     */
    private function keyBackup(): array
    {
        /** @var Person $person */
        $person = auth()->user();
        $fresh = FreshLogin::secondsLeft(request()->session(), $person);

        return [
            'saved' => app(KeyBackup::class)->lastSavedText(), 'canEncrypt' => KeyBackup::canEncrypt(), 'fresh' => $fresh,
            'step' => $fresh > 0 ? 'fresh' : (app(Reconfirm::class)->waiting($person, KeyBackupController::PURPOSE) ? 'code' : 'mail'),
            'address' => (string) $person->loginEmail(),
        ];
    }
}
