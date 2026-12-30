<?php

namespace App\Filament\Resources\MailAccounts\Pages;

use App\Models\MailAccount;
use App\Support\Audit\Audit;
use App\Support\Auth\Permissions;
use App\Support\Mail\Sender;
use App\Support\Settings;

/**
 * The form shows the mail account and the sender together; the sender (name, address, reply-to) is part of the account.
 * These helpers fill the sender with a proposal while it is empty, and keep the
 * mail test mode (a toggle and the address, the setting mail_test_address: empty = off; mail_test_address_last keeps the
 * address when it is switched off).
 */
trait SavesSender
{
    /** The address of the test mode to store ('' = off), null = not on the form (only administrators see it). */
    protected ?string $testAddress = null;

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function takeSender(array $data): array
    {
        $data['reply_to'] = filled($data['reply_to'] ?? null) ? $data['reply_to'] : null;
        if (array_key_exists('mail_test_mode', $data) && Permissions::administrator()) {
            $this->testAddress = $data['mail_test_mode'] ? trim(is_string($data['mail_test_address'] ?? null) ? $data['mail_test_address'] : '') : '';
        }
        unset($data['mail_test_mode'], $data['mail_test_address']);

        return $data + ['name' => 'Standard'];
    }

    protected function storeSender(MailAccount $account): void
    {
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
        // Switched off, the address is remembered and offered again when the test mode is switched on.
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
        $dkim = ['dkim_enabled' => ($data['dkim_state'] ?? 'off') !== 'off'];
        $data['dkim_selector'] = filled($data['dkim_next_selector'] ?? null) ? $data['dkim_next_selector'] : ($data['dkim_selector'] ?? null);
        unset($data['direct_checks'], $data['dkim_state'], $data['dkim_next_selector']); // not for the browser

        return array_merge($data, $dkim, [
            'from_name' => filled($data['from_name'] ?? null) ? $data['from_name'] : (string) Settings::get('organisation_name'),
            'from_address' => filled($data['from_address'] ?? null) ? $data['from_address'] : (string) Settings::get('organisation_email'),
            'reply_to' => $data['reply_to'] ?? null,
        ])
            // An address stored before (global settings) is the test mode switched on with that address; switched off, the address
            // last used waits in the field for switching it on again. Only for administrators: the state of the form goes
            // to the browser, also that of a hidden section.
            + (Permissions::administrator() ? ['mail_test_mode' => Sender::testAddress() !== null, 'mail_test_address' => Sender::testAddress() ?? (filled(Settings::get('mail_test_address_last')) ? Settings::get('mail_test_address_last') : null)] : []);
    }
}
