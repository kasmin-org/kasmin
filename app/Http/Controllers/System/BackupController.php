<?php

namespace App\Http\Controllers\System;

use App\Http\Controllers\Controller;
use App\Models\Person;
use App\Support\Audit\Audit;
use App\Support\Auth\Permissions;
use App\Support\Backup\BackupCrypt;
use App\Support\Backup\Backups;
use App\Support\Backup\DatabaseRestore;
use App\Support\Backup\RemoteBackup;
use Filament\Notifications\Notification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/**
 * Backups in the browser, for administrators: make one now, download one (plain or encrypted with the
 * passphrase), send one to the storage outside the server, and open an encrypted one again. No shell is needed.
 */
class BackupController extends Controller
{
    public function create(Backups $backups): RedirectResponse
    {
        $this->authorizeAdministrator();
        $name = $backups->daily();
        Audit::record('backup.created', null, null, ['file' => $name]);
        $sent = RemoteBackup::configured() ? app(RemoteBackup::class)->upload($this->path($backups, $name)) : null;

        $note = Notification::make()->title(__('system.backup.created', ['name' => $name]))->body($sent === null ? null : (string) __($sent ? 'system.backup.sent' : 'system.backup.send_failed', ['error' => (string) RemoteBackup::state()['error']]));
        ($sent === false ? $note->warning() : $note->success())->send();

        return back();
    }

    public function download(Request $request, Backups $backups, string $name): Response
    {
        $this->authorizeAdministrator();
        $path = $this->path($backups, $name);
        $encrypted = $request->boolean('encrypted') && RemoteBackup::secret('backup_passphrase') !== '';
        Audit::record('backup.downloaded', null, null, ['file' => $name, 'encrypted' => $encrypted]);
        $data = (string) Storage::disk('local')->get($path);

        return response($encrypted ? BackupCrypt::encrypt($data, RemoteBackup::secret('backup_passphrase')) : $data, 200, [
            'Content-Type' => 'application/octet-stream', 'Content-Disposition' => 'attachment; filename="'.$name.($encrypted ? '.enc' : '').'"', 'Cache-Control' => 'private, no-store',
        ]);
    }

    /** Opens an encrypted backup again: upload the file, get the database backup that can be imported. */
    public function decrypt(Request $request): Response|RedirectResponse
    {
        $this->authorizeAdministrator();
        $data = $request->validateWithBag('decrypt', ['file' => ['required', 'file', 'max:204800'], 'passphrase' => ['nullable', 'string', 'max:200']],
            ['file.required' => __('system.backup.file_needed')], self::names());
        $passphrase = (string) ($data['passphrase'] ?? '') !== '' ? (string) $data['passphrase'] : RemoteBackup::secret('backup_passphrase');
        $plain = BackupCrypt::decrypt((string) file_get_contents($request->file('file')->getRealPath()), $passphrase);
        if ($plain === null) {
            Notification::make()->title(__('system.backup.wrong_passphrase'))->danger()->send();

            return back();
        }
        Audit::record('backup.decrypted');

        return response($plain, 200, [
            'Content-Type' => 'application/gzip', 'Cache-Control' => 'private, no-store',
            'Content-Disposition' => 'attachment; filename="'.preg_replace('/[^A-Za-z0-9_.-]+/', '-', (string) preg_replace('/\.enc$/', '', $request->file('file')->getClientOriginalName())).'"',
        ]);
    }

    /**
     * Brings a backup back: one of the list, or an uploaded file (also an encrypted one). Replaces everything in the
     * database; the state before is saved as a backup first. Afterwards everybody has to log in again.
     */
    public function restore(Request $request, Backups $backups, DatabaseRestore $restore): RedirectResponse
    {
        $this->authorizeAdministrator();
        abort_unless(DatabaseRestore::available(), 404);
        $data = $request->validateWithBag('restore', [
            'name' => ['nullable', 'string', 'max:200', 'required_without:file'], 'file' => ['nullable', 'file', 'max:204800', 'required_without:name'],
            'passphrase' => ['nullable', 'string', 'max:200'], 'confirm' => ['required', 'in:'.__('system.restore.word')],
        ], array_fill_keys(['confirm.required', 'confirm.in'], __('system.restore.word_needed', ['word' => __('system.restore.word')])) + ['name.required_without' => __('system.restore.choose'), 'file.required_without' => __('system.restore.choose')], self::names());
        $temporary = null;
        try {
            if ($request->hasFile('file')) {
                $bytes = (string) file_get_contents($request->file('file')->getRealPath());
                if (BackupCrypt::isEncrypted($bytes)) {
                    $passphrase = (string) ($data['passphrase'] ?? '') !== '' ? (string) $data['passphrase'] : RemoteBackup::secret('backup_passphrase');
                    $bytes = BackupCrypt::decrypt($bytes, $passphrase) ?? throw new \RuntimeException((string) __('system.backup.wrong_passphrase'));
                }
                $temporary = (string) tempnam(sys_get_temp_dir(), 'kasmin-restore');
                file_put_contents($temporary, $bytes);
                $file = $temporary;
            } else {
                $file = Storage::disk('local')->path($this->path($backups, (string) $data['name']));
            }
            $person = $request->user();
            $before = $restore->restore($file);
            Audit::record('backup.restored', null, null, ['before' => $before, 'by' => $person instanceof Person ? $person->loginEmail() : null], 'system');
        } catch (\RuntimeException $e) {
            Notification::make()->title(__('system.restore.refused'))->body($e->getMessage())->danger()->persistent()->send();

            return back();
        } finally {
            if ($temporary !== null) {
                @unlink($temporary);
            }
        }
        // The logins of the backup count now: this session is gone with the old database.
        auth()->guard()->logout();
        $request->session()->invalidate();

        return to_route('login')->with('status', __('system.restore.done', ['backup' => $before]));
    }

    /**
     * The configuration of PHP on this server, for administrators (hosters ask for it, and it answers "is … switched
     * on?"). Without the environment and the variables of the request: they hold the keys and passwords of the installation.
     */
    public function phpinfo(): Response
    {
        $this->authorizeAdministrator();
        Audit::record('system.phpinfo_viewed');
        ob_start();
        // Wanted: hosters ask for it and there is no shell. Administrators only, logged, and without the environment
        // and the variables, which hold keys and passwords.
        // nosemgrep: php.lang.security.phpinfo-use.phpinfo-use
        phpinfo(INFO_GENERAL | INFO_CONFIGURATION | INFO_MODULES);
        $html = (string) ob_get_clean();

        return response($html, 200, ['Content-Type' => 'text/html; charset=utf-8', 'Cache-Control' => 'private, no-store', 'X-Robots-Tag' => 'noindex']);
    }

    /** @return array<string, string> the names of the fields in the messages, as the page shows them */
    private static function names(): array
    {
        return ['name' => __('system.restore.from_list'), 'file' => __('system.backup.file'), 'passphrase' => __('system.backup.passphrase')];
    }

    private function path(Backups $backups, string $name): string
    {
        foreach ($backups->all() as $backup) {
            if ($backup['name'] === $name) {
                return $backup['path'];
            }
        }
        abort(404);
    }

    private function authorizeAdministrator(): void
    {
        abort_unless(Permissions::administrator(), 403);
    }
}
