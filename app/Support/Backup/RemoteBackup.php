<?php

namespace App\Support\Backup;

use App\Filament\Pages\GlobalSettingsPage;
use App\Filament\Support\SettingsSearch;
use App\Support\Audit\Audit;
use App\Support\Settings;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Copy of the daily backup outside the server: encrypted with the passphrase and sent by WebDAV (HTTPS PUT) to
 * a folder of a storage service, e.g. Nextcloud or a storage box. Nothing leaves the server unencrypted. Address and passphrase stay stored
 * while the switch is off; the passphrase also encrypts a backup that is downloaded, without any copy outside.
 */
class RemoteBackup
{
    /** "Copy outside the server" in the global settings. */
    public const string ENABLED = 'backup_remote_enabled';

    /** Whether a copy is sent: switched on, with an address and a passphrase. */
    public static function configured(): bool
    {
        return self::enabled() && self::url() !== '' && self::hasPassphrase();
    }

    /** Whether the copy is switched on – not yet that it is sent, see configured(). */
    public static function enabled(): bool
    {
        // Not stored before the upgrade of the database that brings the switch: on where a copy was sent.
        return Settings::get(self::ENABLED) === null ? self::url() !== '' && self::hasPassphrase() : Settings::bool(self::ENABLED);
    }

    public static function enable(bool $on, string $section): void
    {
        $before = self::enabled();
        Settings::set(self::ENABLED, $on ? '1' : '0');
        if ($before !== $on) {
            Audit::record('settings.switch_changed', null, [self::ENABLED => ['old' => $before, 'new' => $on]], ['section' => $section]);
        }
    }

    public static function hasPassphrase(): bool
    {
        return self::secret('backup_passphrase') !== '';
    }

    /**
     * Why there is no copy outside the server, in words: switched off, switched on without address or passphrase, or an address that is
     * stored while the copy is off, with the passphrase or without.
     */
    public static function whyNone(): string
    {
        return (string) __('system.backup.'.match (true) {
            self::enabled() => 'remote_incomplete_elsewhere',
            self::url() !== '' => self::hasPassphrase() ? 'remote_ready_elsewhere' : 'remote_no_passphrase_elsewhere',
            default => 'remote_off',
        });
    }

    public static function url(): string
    {
        return rtrim((string) Settings::get('backup_remote_url'), '/');
    }

    public static function secret(string $key): string
    {
        $value = (string) Settings::get($key);
        try {
            return $value === '' ? '' : Crypt::decryptString($value);
        } catch (Throwable) {
            return '';
        }
    }

    public static function storeSecret(string $key, string $value): void
    {
        Settings::set($key, $value === '' ? '' : Crypt::encryptString($value));
    }

    /** The section of the global settings where the copy is set up. */
    public static function settingsUrl(): string
    {
        return GlobalSettingsPage::getUrl().SettingsSearch::fragment((string) __('system.backup.section'), (string) __('system.backup.remote'));
    }

    /** @return array{ok: bool|null, at: string|null, error: string|null, files: list<string>} */
    public static function state(): array
    {
        $state = json_decode((string) Settings::get('backup_remote_state'), true);

        return (is_array($state) ? $state : []) + ['ok' => null, 'at' => null, 'error' => null, 'files' => []];
    }

    /** Sends one backup file; older copies beyond the number of daily backups are removed. */
    public function upload(string $path): bool
    {
        $state = self::state();
        $name = basename($path).'.enc';
        try {
            if (! str_starts_with(self::url(), 'https://')) {
                throw new \RuntimeException('Only https addresses are used.');
            }
            $body = BackupCrypt::encrypt((string) Storage::disk('local')->get($path), self::secret('backup_passphrase'));
            $response = $this->client()->withBody($body, 'application/octet-stream')->put(self::url().'/'.$name);
            if (! $response->successful()) {
                throw new \RuntimeException('The storage answered with status '.$response->status().'.');
            }
            $state['files'] = array_values(array_unique([...$state['files'], $name]));
            foreach (array_splice($state['files'], 0, max(0, count($state['files']) - max(1, Settings::int('backup_keep')))) as $old) {
                rescue(fn () => $this->client()->delete(self::url().'/'.$old), report: false);
            }
            $state = ['ok' => true, 'at' => now()->toIso8601String(), 'error' => null, 'files' => $state['files']];
        } catch (Throwable $e) {
            $state = ['ok' => false, 'at' => now()->toIso8601String(), 'error' => mb_substr($e->getMessage(), 0, 300), 'files' => $state['files']];
        }
        Settings::set('backup_remote_state', (string) json_encode($state));

        return $state['ok'];
    }

    private function client(): PendingRequest
    {
        $client = Http::timeout(120)->connectTimeout(15);
        $user = (string) Settings::get('backup_remote_user');

        return $user === '' ? $client : $client->withBasicAuth($user, self::secret('backup_remote_password'));
    }
}
