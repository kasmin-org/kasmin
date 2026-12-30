<?php

namespace App\Filament\Resources\MailAccounts\Pages;

use App\Models\MailAccount;
use App\Models\Person;
use App\Support\Auth\Permissions;
use App\Support\Mail\Direct\DirectChecks;
use App\Support\Mail\Direct\DirectMonitor;
use App\Support\Mail\Direct\DirectReport;
use App\Support\Mail\Direct\DirectSetup;
use App\Support\Mail\Direct\DkimKey;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Validation\ValidationException;

/**
 * Direct delivery on the page E-mail sending: checks what is entered in the form, before it is saved. The result stays on the server (session);
 * it decides whether direct delivery can be chosen. The private key never goes to the browser.
 */
trait ChecksDirectDelivery
{
    private const string REPORT = 'mail_check_report';

    /** The key of an account that is not saved yet, encrypted. */
    private const string KEY = 'mail_check_key';

    /** A result that is older is made anew before it decides anything. */
    private const int FRESH_SECONDS = 600;

    /** The account the page is about, null while it is created. */
    abstract protected function storedAccount(): ?MailAccount;

    /** The "check" buttons: one of DirectChecks::ALL, else everything. */
    public function checkMail(string $check = 'all'): void
    {
        abort_unless(Permissions::administrator(), 403);
        if ($this->mailField('delivery') !== 'direct') {
            return;
        }
        $this->makeReport(in_array($check, DirectChecks::ALL, true) ? [$check] : null);
    }

    /** The last result for the sender in the form, null when there is none yet. */
    public function mailReport(): ?DirectReport
    {
        $domain = (string) $this->directSetup()->domain;
        foreach ([DirectReport::fromArray(session(self::REPORT)), $this->storedAccount()?->directReport()] as $report) {
            if ($report !== null && $report->domain === $domain) {
                return $report;
            }
        }

        return null;
    }

    /** Whether the page checks by itself when it is opened: never checked, a day old, or about another key. */
    public function mailReportIsOld(): bool
    {
        $report = $this->mailReport();

        return $report === null || $report->at < time() - 86400 || $report->fingerprint !== $this->directSetup()->fingerprint();
    }

    /** Ticked, Kasmin makes the key at once, so that its record can be shown and entered – also before the account is saved, because it may be what
     * makes direct delivery possible. It signs only once the DNS has it. */
    public function dkimSwitched(bool $on): void
    {
        abort_unless(Permissions::administrator(), 403);
        $account = $this->storedAccount();
        if ($on && $account === null && $this->privateKey() === null) {
            session()->put(self::KEY, Crypt::encryptString(DkimKey::generate('')->private));
        } elseif ($on && $account !== null && $account->dkim_state === 'off') {
            $account->dkimKey() === null ? $account->generateDkimKey($this->selectorEntered()) : $account->forceFill(['dkim_state' => 'waiting'])->save();
        }
        if ($on && $this->mailField('dkim_selector') === '') {
            $this->data = ['dkim_selector' => $account->dkim_selector ?? DkimKey::proposedSelector()] + ($this->data ?? []);
        }
        $this->dkimChanged();
    }

    /** The selector or the domain of the key changed: look for the record under its new name. */
    public function dkimChanged(): void
    {
        if ($this->mailReport() !== null) {
            $this->checkMail('dkim');
        }
    }

    /**
     * Direct delivery can only be chosen where it works; the way out is a mail server. An installation that already sends directly can still save
     * everything else.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    protected function mustDeliver(array $data): void
    {
        $account = $this->storedAccount();
        if (($data['delivery'] ?? null) !== 'direct' || ($account !== null && $account->isDirect())) {
            return;
        }
        $report = $this->mailReport();
        if ($report === null || ! $report->canSend() || $report->at < time() - self::FRESH_SECONDS || $report->fingerprint !== $this->directSetup()->fingerprint()) {
            $report = $this->makeReport(null);
        }
        if (! $report->canSend()) {
            throw ValidationException::withMessages(['data.delivery' => __('mail_check.refused', ['why' => __('mail_check.summary.'.$report->summary())])]);
        }
    }

    /**
     * What the form says about DKIM as it is stored: another name of the key is another record, which has to be found first.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function takeDkim(array $data): array
    {
        if (array_key_exists('dkim_enabled', $data)) {
            $account = $this->storedAccount();
            $data['dkim_state'] = $data['dkim_enabled'] === true ? ($account !== null && $account->dkim_state === 'active' ? 'active' : 'waiting') : 'off';
            unset($data['dkim_enabled']);
        }

        return $data;
    }

    /** After saving: the result for the form is that of the account now, and the signature starts or stops with it. */
    protected function keepReport(MailAccount $account, ?string $signedAs): void
    {
        if (! $account->isDirect()) {
            return;
        }
        if ($account->dkim_state !== 'off' && $account->dkimKey() === null) {
            $account->forceFill(['dkim_private_key' => $this->privateKey()]);
            $account->dkimKey() === null ? $account->generateDkimKey() : $account->save();
        }
        if ($account->dkim_state === 'active' && $signedAs !== $account->dkimKey()?->recordName()) {
            $account->forceFill(['dkim_state' => 'waiting'])->save();
        }
        $monitor = app(DirectMonitor::class);
        $report = $this->mailReport();
        if ($report !== null && $report->at >= time() - self::FRESH_SECONDS && $report->fingerprint === $monitor->setup($account)->fingerprint()) {
            $monitor->keep($account, $report); // just checked
        } else {
            $monitor->refresh($account, $report === null ? null : ['dkim'], $this->ownAddress());
        }
        session()->forget([self::REPORT, self::KEY]);
    }

    protected function selectorEntered(): ?string
    {
        $selector = $this->mailField('dkim_selector');

        return DkimKey::validSelector($selector) ? $selector : null;
    }

    /** @param  list<string>|null  $only */
    private function makeReport(?array $only): DirectReport
    {
        $setup = $this->directSetup();
        $report = app(DirectChecks::class)->run($setup, $this->mailReport(), $only);
        session()->put(self::REPORT, $report->toArray());
        $account = $this->storedAccount();
        if ($account !== null && $account->isDirect()) {
            app(DirectMonitor::class)->keep($account, $report); // unless the form says something else than what is stored
        }

        return $report;
    }

    private function directSetup(): DirectSetup
    {
        $sender = $this->mailField('from_address');
        $ticked = $this->data['dkim_enabled'] ?? null;
        $private = is_bool($ticked) && $ticked ? $this->privateKey() : null;
        $key = $private !== null && $this->selectorEntered() !== null
            ? (new MailAccount(['from_address' => $sender, 'dkim_domain' => $this->mailField('dkim_domain'), 'dkim_selector' => $this->selectorEntered(), 'dkim_private_key' => $private]))->dkimKey() : null;

        return new DirectSetup($sender, $key, $this->ownAddress());
    }

    private function privateKey(): ?string
    {
        $account = $this->storedAccount();
        if ($account !== null && filled($account->dkim_private_key)) {
            return $account->dkim_private_key;
        }
        $kept = session(self::KEY);

        return is_string($kept) ? rescue(fn (): string => Crypt::decryptString($kept), report: false) : null;
    }

    private function ownAddress(): ?string
    {
        $person = auth()->user();

        return $person instanceof Person ? $person->loginEmail() : null;
    }

    private function mailField(string $name): string
    {
        $value = $this->data[$name] ?? null;

        return is_string($value) ? trim($value) : '';
    }
}
