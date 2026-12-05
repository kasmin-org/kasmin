<?php

namespace App\Http\Controllers\System;

use App\Http\Controllers\Controller;
use App\Models\Person;
use App\Support\Auth\Permissions;
use App\Support\Auth\Reconfirm;
use App\Support\LocalTime;
use App\Support\System\KeyBackup;
use Filament\Notifications\Notification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * "Save the key" on the backups page (S1; on the system page until 02e), for administrators only: after confirming once more (code of the
 * authenticator app, or a code by mail), the key is shown once on a page of its own or downloaded as a file encrypted
 * with a password of the administrator's choice. Neither the key nor the password is stored, logged or put into the
 * session; responses are not cached.
 */
class KeyBackupController extends Controller
{
    public const PURPOSE = 'key_backup';

    public function __construct(private readonly Reconfirm $reconfirm, private readonly KeyBackup $backup) {}

    /** Sends the code by mail (for administrators without a second factor). */
    public function code(Request $request): RedirectResponse
    {
        $person = $this->administrator($request);
        $this->reconfirm->sendCode($person, self::PURPOSE);
        Notification::make()->title(__('system.key_backup.code_sent', ['address' => $person->loginEmail()]))->success()->send();

        return redirect(KeyBackup::pageUrl());
    }

    public function store(Request $request): Response
    {
        $person = $this->administrator($request);
        $data = $request->validate([
            'how' => ['required', 'in:shown,file'],
            'password' => ['nullable', 'required_if:how,file', 'string', 'min:'.KeyBackup::MIN_PASSWORD, 'max:200', 'confirmed'],
            'code' => ['required', 'string', 'max:20'],
        ], [], ['password' => __('system.key_backup.password'), 'code' => __('system.key_backup.code')]);
        if ($data['how'] === 'file' && ! KeyBackup::canEncrypt()) {
            throw ValidationException::withMessages(['how' => __('system.key_backup.no_sodium')]);
        }
        if ($this->reconfirm->lockedOut($person, self::PURPOSE)) {
            throw ValidationException::withMessages(['code' => __('system.key_backup.locked')]);
        }
        if (! $this->reconfirm->verify($person, self::PURPOSE, (string) $data['code'])) {
            throw ValidationException::withMessages(['code' => __('system.key_backup.wrong_code')]);
        }

        $headers = ['Cache-Control' => 'no-store, private', 'Pragma' => 'no-cache', 'X-Robots-Tag' => 'noindex'];
        if ($data['how'] === 'file') {
            $name = 'kasmin-key-'.(preg_replace('/[^a-z0-9.-]+/', '-', strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST))) ?: 'installation').'-'.LocalTime::now()->format('Y-m-d').'.json';
            $file = $this->backup->encrypt((string) $data['password']); // first: the key counts as saved only once the file exists
            $this->backup->markSaved($person, $data['how']);

            return response($file, 200, $headers + [
                'Content-Type' => 'application/json', 'Content-Disposition' => 'attachment; filename="'.$name.'"',
            ]);
        }

        $this->backup->markSaved($person, $data['how']);

        return response()->view('system.key-shown', [
            'lines' => KeyBackup::envLines(), 'fingerprint' => KeyBackup::fingerprint(), 'back' => KeyBackup::pageUrl(),
        ], 200, $headers);
    }

    private function administrator(Request $request): Person
    {
        abort_unless(Permissions::administrator(), 403);
        /** @var Person $person */
        $person = $request->user();

        return $person;
    }
}
