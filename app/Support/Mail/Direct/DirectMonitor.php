<?php

namespace App\Support\Mail\Direct;

use App\Models\MailAccount;
use App\Support\System\SystemNotifications;

/**
 * Checks direct delivery for the mail account and draws the consequences: Kasmin signs as soon as the DNS has its key. When the key is gone from
 * the DNS it sends unsigned instead of with a signature nobody can check, and tells the administrators.
 */
final readonly class DirectMonitor
{
    public const string NOTIFICATION = 'mail_dkim_lost';

    /** Results that say for sure that the record is not right; "unknown" and "spreading" change nothing. */
    private const array WRONG = ['missing', 'domain_twice', 'two', 'other', 'cut', 'quotes', 'changed'];

    public function __construct(private DirectChecks $checks, private SystemNotifications $notifications) {}

    /** What is checked for the account as it is stored. */
    public function setup(MailAccount $account, ?string $recipient = null): DirectSetup
    {
        return new DirectSetup((string) $account->from_address, $account->dkim_state === 'off' ? null : $account->dkimKey(), $recipient ?? $this->notifications->administrators()->first()?->loginEmail(), $account->signs() && $account->dkim_next_key !== null);
    }

    /** @param  list<string>|null  $only  some of DirectChecks::ALL; null: all */
    public function refresh(MailAccount $account, ?array $only = null, ?string $recipient = null): DirectReport
    {
        $report = $this->checks->run($this->setup($account, $recipient), $account->directReport(), $only);
        $this->keep($account, $report);
        // While a new key waits, the one before still signs: its record has to be there as well.
        if ($account->signs() && $account->dkim_next_key !== null) {
            $before = $this->checks->run(new DirectSetup((string) $account->from_address, $account->signingKey()), $report, ['dkim']);
            if (in_array($before->result('dkim')?->code, self::WRONG, true)) {
                $name = (string) $account->signingKey()?->recordName();
                $account->takeNextDkimKey();
                $account->dkim_state = 'waiting';
                $account->save();
                $this->notify($name);
            }
        }

        return $report;
    }

    /**
     * Keeps a result and switches the signature – only when it is about the sender and the key of the account as they are stored now: while the
     * checks ran, somebody else may have changed them.
     */
    public function keep(MailAccount $account, DirectReport $report): void
    {
        $account->refresh();
        if ($report->fingerprint !== $this->setup($account)->fingerprint()) {
            return;
        }
        $code = $report->result('dkim')?->code;
        $next = $account->dkim_next_key !== null;
        $lost = ! $next && $account->signs() && in_array($code, self::WRONG, true);
        if ($code === 'right') {
            $account->takeNextDkimKey();
            $account->dkim_state = 'active';
        } elseif ($lost) {
            $account->dkim_state = 'waiting';
        }
        $account->direct_checks = $report->toArray();
        $account->save();
        if ($lost) {
            $this->notify((string) $account->signingKey()?->recordName());
        } elseif ($code === 'right' || $code === 'off') {
            $this->notifications->resolve(self::NOTIFICATION);
        }
    }

    private function notify(string $name): void
    {
        $this->notifications->raise(self::NOTIFICATION, 'warning',
            ['de' => (string) __('mail_check.lost.title', [], 'de'), 'en' => (string) __('mail_check.lost.title', [], 'en')],
            ['de' => (string) __('mail_check.lost.text', ['name' => $name], 'de'), 'en' => (string) __('mail_check.lost.text', ['name' => $name], 'en')]);
    }
}
