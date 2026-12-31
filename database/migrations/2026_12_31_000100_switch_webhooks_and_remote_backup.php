<?php

use App\Support\System\UpgradeReport;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/*
 * Two new switches of the global settings begin as the installation works today:
 * - "Use webhooks" is on where there is a webhook or an automation with a step that calls one, else off;
 * - "Copy outside the server" is on where a copy is sent, with an address and a passphrase; an address alone never sent anything.
 *
 * A switch that is stored already stays (the update was stopped in the middle, or somebody has flipped it since).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! $this->stored('use_webhooks')) {
            $webhooks = DB::table('webhooks')->count();
            if ($webhooks > 0 || $this->automationCallsWebhook()) {
                $this->store('use_webhooks', true);
                UpgradeReport::add('webhooks_on', ['count' => $webhooks]);
            }
        }
        if (! $this->stored('backup_remote_enabled') && $this->value('backup_remote_url') !== '') {
            $works = $this->hasPassphrase();
            $this->store('backup_remote_enabled', $works);
            if (! $works) {
                UpgradeReport::add('backup_remote_without_passphrase', []);
            }
        }
    }

    private function automationCallsWebhook(): bool
    {
        foreach (DB::table('automations')->where('action', 'custom')->orderBy('id')->pluck('config') as $json) {
            $config = is_string($json) ? json_decode($json, true) : null;
            $steps = is_array($config) ? ($config['steps'] ?? null) : null;
            if (is_array($steps) && in_array('webhook', array_column($steps, 'type'), true)) {
                return true;
            }
        }

        return false;
    }

    private function hasPassphrase(): bool
    {
        try {
            $value = $this->value('backup_passphrase');

            return $value !== '' && Crypt::decryptString($value) !== '';
        } catch (Throwable) {
            return false; // encrypted with another key: no copy could be sent
        }
    }

    private function stored(string $key): bool
    {
        return DB::table('system_meta')->where('key', $key)->whereNotNull('value')->exists();
    }

    private function value(string $key): string
    {
        $value = DB::table('system_meta')->where('key', $key)->value('value');

        return is_scalar($value) ? trim((string) $value) : '';
    }

    private function store(string $key, bool $on): void
    {
        DB::table('system_meta')->updateOrInsert(['key' => $key], ['value' => $on ? '1' : '0', 'created_at' => now(), 'updated_at' => now()]);
    }
};
