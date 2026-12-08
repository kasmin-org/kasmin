<?php

namespace App\Filament\Resources\MailAccounts\Pages;

use App\Models\MailAccount;
use App\Models\SenderProfile;
use App\Support\Audit\Audit;
use App\Support\Auth\Permissions;
use App\Support\Mail\Sender;
use App\Support\Settings;

/**
 * The form shows the mail account and the sender together; the sender (name, address, reply-to) lives in its own
 * table. These helpers move the three fields between the form and that table – and, since the feedback round 02e, the
 * mail test mode (a toggle and the address, the setting mail_test_address: empty = off; mail_test_address_last keeps the
 * address when it is switched off, 46B).
 */
trait SavesSender
{
    /** @var array{from_name?: string, from_address?: string, reply_to?: string|null} */
    protected array $sender = [];

    /** The address of the test mode to store ('' = off), null = not on the form (only administrators see it). */
    protected ?string $testAddress = null;

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function takeSender(array $data): array
    {
        $this->sender = ['from_name' => (string) ($data['from_name'] ?? ''), 'from_address' => (string) ($data['from_address'] ?? ''), 'reply_to' => filled($data['reply_to'] ?? null) ? (string) $data['reply_to'] : null];
        if (array_key_exists('mail_test_mode', $data) && Permissions::administrator()) {
            $this->testAddress = $data['mail_test_mode'] ? trim(is_string($data['mail_test_address'] ?? null) ? $data['mail_test_address'] : '') : '';
        }
        unset($data['from_name'], $data['from_address'], $data['reply_to'], $data['mail_test_mode'], $data['mail_test_address']);

        return $data + ['name' => 'Standard', 'is_default' => true];
    }

    protected function storeSender(MailAccount $account): void
    {
        $sender = SenderProfile::main() ?? new SenderProfile(['name' => 'Standard']);
        $sender->fill($this->sender + ['mail_account_id' => $account->id])->save();
        MailAccount::query()->whereKeyNot($account->id)->update(['is_default' => false]);
        if ($this->testAddress !== null) {
            self::storeTestAddress($this->testAddress);
        }
    }

    /** Stores the address of the test mode ('' = off) with the old and the new one in the audit log. */
    public static function storeTestAddress(string $address): void
    {
        if ($address === (string) Settings::get('mail_test_address')) {
            return;
        }
        $before = Sender::testAddress();
        Settings::set('mail_test_address', $address);
        // 46B: switched off, the address is remembered and offered again when the test mode is switched on.
        $remember = $address !== '' ? $address : $before;
        if ($remember !== null) {
            Settings::set('mail_test_address_last', $remember);
        }
        Audit::record('settings.updated', null, ['mail_test_address' => ['old' => $before, 'new' => $address !== '' ? $address : null]], ['section' => 'mail']);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function withSender(array $data): array
    {
        $sender = SenderProfile::main();

        return $data + ['from_name' => $sender->from_name ?? (string) Settings::get('organisation_name'), 'from_address' => $sender->from_address ?? (string) Settings::get('organisation_email'), 'reply_to' => $sender?->reply_to]
            // An address stored before (global settings) is the test mode switched on with that address; switched off, the address
            // last used waits in the field for switching it on again (46B). Only for administrators: the state of the form goes
            // to the browser, also that of a hidden section.
            + (Permissions::administrator() ? ['mail_test_mode' => Sender::testAddress() !== null, 'mail_test_address' => Sender::testAddress() ?? (filled(Settings::get('mail_test_address_last')) ? Settings::get('mail_test_address_last') : null)] : []);
    }
}
