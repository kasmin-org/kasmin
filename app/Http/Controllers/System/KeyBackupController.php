<?php

namespace App\Http\Controllers\System;

use App\Http\Controllers\Controller;
use App\Models\Person;
use App\Support\Auth\Base32H;
use App\Support\Auth\FreshLogin;
use App\Support\Auth\Permissions;
use App\Support\Auth\Reconfirm;
use App\Support\Mail\Direct\DirectDeliveryFailed;
use App\Support\System\KeyBackup;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

/**
 * "Save the key" on the backups page, for administrators only: who has logged in with a mail within the last ten minutes (FreshLogin) gets the key at
 * once, everybody else confirms with a code by mail (Reconfirm). That is decided here for every request, whatever the page showed. The key goes
 * out as a file – encrypted if a password was chosen – or as text for the screen, in the answer to the script of the page
 * (resources/js/key-backup.js) and nowhere else: neither the key nor the password is stored, logged or put into the session, and no answer is cached.
 */
class KeyBackupController extends Controller
{
    public const PURPOSE = 'key_backup';

    private const array HEADERS = ['Cache-Control' => 'no-store, private', 'Pragma' => 'no-cache', 'X-Robots-Tag' => 'noindex'];

    public function __construct(private readonly Reconfirm $reconfirm, private readonly KeyBackup $backup) {}

    /** Sends the code by mail. */
    public function code(Request $request): JsonResponse|RedirectResponse
    {
        $person = $this->administrator($request);
        try {
            $this->reconfirm->sendCode($person, self::PURPOSE);
        } catch (TransportExceptionInterface $e) {
            report($e);
            throw ValidationException::withMessages(['mail' => trim(__('auth_link.unconfirmed_failed', ['address' => $person->loginEmail()]).' '.($e instanceof DirectDeliveryFailed ? $e->sentence() : ''))]);
        }

        return $request->expectsJson() ? response()->json(['to' => $person->loginEmail()], 200, self::HEADERS) : redirect(KeyBackup::pageUrl());
    }

    public function store(Request $request): JsonResponse|RedirectResponse
    {
        $person = $this->administrator($request);
        if (! $request->expectsJson()) {
            return redirect(KeyBackup::pageUrl()); // a page from before an update: nothing is given out that the browser would show as raw text
        }
        $password = $this->password($request);
        $file = $request->input('how') === 'file';
        $confirmed = $this->confirmed($request, $person);

        // First what goes out: the key counts as saved only once the file exists.
        $answer = $file ? ['file' => $this->backup->file($password)] : ['lines' => KeyBackup::envLines()];
        $this->backup->markSaved($person, $file ? ($password !== null ? 'file' : 'plain') : 'shown', $confirmed);

        return response()->json($answer + ['saved' => $this->backup->lastSavedText()], 200, self::HEADERS);
    }

    /** The password for the file, null without one. A file without encryption is made only for somebody who has left both fields empty. */
    private function password(Request $request): ?string
    {
        $data = $request->validate([
            'how' => ['required', 'in:shown,file'],
            'password' => ['exclude_unless:how,file', 'nullable', 'string', 'min:'.KeyBackup::MIN_PASSWORD, 'max:'.KeyBackup::MAX_PASSWORD],
            'password_confirmation' => ['exclude_unless:how,file', 'nullable', 'string'],
            'code' => ['nullable', 'string', 'max:'.Base32H::LONGEST_TEXT],
        ], [], ['how' => __('system.key_backup.how'), 'password' => __('system.key_backup.password_name'), 'code' => __('system.key_backup.code')]);
        $password = $data['password'] ?? null;
        if ($password !== ($data['password_confirmation'] ?? null)) {
            throw ValidationException::withMessages(['password' => __('check.password.different')]);
        }
        if ($password !== null && ! KeyBackup::canEncrypt()) {
            throw ValidationException::withMessages(['password' => __('system.key_backup.no_sodium')]);
        }

        return is_string($password) ? $password : null;
    }

    /** @return 'login'|'code' how the person has confirmed that it is the one who is logged in */
    private function confirmed(Request $request, Person $person): string
    {
        if (FreshLogin::secondsLeft($request->session(), $person) > 0) {
            return 'login';
        }
        $code = $request->string('code')->toString();
        if ($code === '') {
            throw ValidationException::withMessages(['confirm' => __('system.key_backup.confirm_first', ['minutes' => FreshLogin::MINUTES])]);
        }
        if ($this->reconfirm->lockedOut($person, self::PURPOSE)) {
            throw ValidationException::withMessages(['code' => __('system.key_backup.locked')]);
        }
        if (Base32H::code($code) === null) {
            throw ValidationException::withMessages(['code' => __('check.code.incomplete')]); // no guess, so it does not count as one
        }
        if (! $this->reconfirm->verify($person, self::PURPOSE, $code)) {
            throw ValidationException::withMessages(['code' => __('system.key_backup.wrong_code')]);
        }

        return 'code';
    }

    private function administrator(Request $request): Person
    {
        abort_unless(Permissions::administrator(), 403);
        /** @var Person $person */
        $person = $request->user();

        return $person;
    }
}
