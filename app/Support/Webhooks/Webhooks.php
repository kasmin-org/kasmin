<?php

namespace App\Support\Webhooks;

use App\Models\Automation;
use App\Models\Webhook;
use App\Models\WebhookDelivery;
use App\Support\LocalTime;
use App\Support\Settings;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Outgoing webhooks (I04): events are queued per subscribed webhook and delivered by the scheduler as HTTPS
 * POST with an HMAC-SHA256 signature over "<timestamp>.<body>" (header X-Kasmin-Signature: sha256=…). Failed
 * deliveries are retried with growing pauses (1 min … 12 h, 6 attempts). Certificates are always checked.
 *
 * Few organisations connect other programs: "Use webhooks" in the global settings is off by default. Off, nothing is queued or sent and
 * nothing about webhooks is shown; what is stored stays. Events meanwhile are not made up for; what was queued before goes out once it is on again.
 */
class Webhooks
{
    public const string SETTING = 'use_webhooks';

    /** Pauses in minutes before the 2nd, 3rd … attempt. */
    public const BACKOFF = [1, 5, 30, 120, 720];

    /** @var Collection<int, Webhook>|null active webhooks, cached per process */
    private static ?Collection $active = null;

    public static function flush(): void
    {
        self::$active = null;
    }

    public static function used(): bool
    {
        return Settings::bool(self::SETTING);
    }

    /** Whether an automation has a step that calls a webhook. */
    public static function calledBy(Automation $automation): bool
    {
        $steps = $automation->action === 'custom' ? $automation->setting('steps') : null;

        return is_array($steps) && in_array('webhook', array_column($steps, 'type'), true);
    }

    /** Why the switch cannot be turned off now: active automations that call a webhook, by name; or null. */
    public static function whyStays(): ?string
    {
        $calling = Automation::query()->where('active', true)->where('action', 'custom')->orderBy('name')->orderBy('id')->get()->filter(self::calledBy(...));

        return $calling->isEmpty() ? null : trans_choice('webhooks.switch.in_automations', $calling->count(), [
            'count' => $calling->count(), 'names' => $calling->map(fn (Automation $a): string => (string) __('webhooks.switch.name', ['name' => $a->label()]))->implode(', '),
        ]);
    }

    /**
     * While webhooks are off, no automation that calls one becomes active, whatever way it is changed: its step would do nothing.
     *
     * @throws ValidationException
     */
    public static function guard(Automation $automation): void
    {
        if ($automation->active && $automation->isDirty(['active', 'config']) && self::calledBy($automation) && ! self::used()) {
            throw ValidationException::withMessages(['active' => [(string) __('webhooks.switch.automation')]]);
        }
    }

    /** What switching off means while there are webhooks, or null. */
    public static function consequences(): ?string
    {
        $count = Webhook::query()->count();

        return $count > 0 ? trans_choice('webhooks.switch.off', $count, ['count' => $count]) : null;
    }

    /** Switches it, checked as whyStays(), with the old and the new value in the audit log. */
    public static function set(bool $on, string $section): void
    {
        if (! $on && self::used() && ($why = self::whyStays()) !== null) {
            throw new RuntimeException($why);
        }
        Settings::setSwitch(self::SETTING, $on, $section);
    }

    /** @param  array<string, mixed>|(Closure(): array<string, mixed>)  $data  a closure is asked only when a webhook wants the event */
    public function emit(string $event, array|Closure $data): int
    {
        if (! self::used()) {
            return 0;
        }
        $count = 0;
        try {
            self::$active ??= Webhook::query()->where('active', true)->get();
        } catch (\Throwable) {
            return 0; // before installation
        }
        foreach (self::$active as $hook) {
            if (! $hook->wants($event)) {
                continue;
            }
            $data = $data instanceof Closure ? $data() : $data;
            $hook->deliveries()->create([
                'uuid' => (string) Str::uuid(), 'event' => $event, 'status' => 'pending', 'next_attempt_at' => now(),
                'payload' => ['event' => $event, 'occurred_at' => LocalTime::iso(now()), 'data' => $data],
            ]);
            $count++;
        }

        return $count;
    }

    /** Sends due deliveries; returns the number of successful ones. */
    public function deliver(int $limit = 50): int
    {
        if (! self::used()) {
            return 0;
        }
        $sent = 0;
        $due = WebhookDelivery::query()->where('status', 'pending')->where('next_attempt_at', '<=', now())->with('webhook')->orderBy('id')->limit($limit)->get();
        foreach ($due as $delivery) {
            $hook = $delivery->webhook;
            if ($hook === null || ! $hook->active) {
                $delivery->forceFill(['status' => 'failed', 'error' => 'webhook inactive'])->save();

                continue;
            }
            $body = (string) json_encode($delivery->payload + ['delivery' => $delivery->uuid], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $timestamp = (string) now()->timestamp;
            $attempt = $delivery->attempts + 1;
            try {
                if (! str_starts_with($hook->url, 'https://')) {
                    throw new RuntimeException('Only https URLs are allowed.');
                }
                $response = Http::timeout(10)->withoutRedirecting()->withHeaders([
                    'Content-Type' => 'application/json', 'User-Agent' => 'Kasmin-Webhooks/'.config('kasmin.version'),
                    'X-Kasmin-Event' => $delivery->event, 'X-Kasmin-Delivery' => $delivery->uuid, 'X-Kasmin-Timestamp' => $timestamp,
                    'X-Kasmin-Signature' => 'sha256='.self::signature($hook->secret, $timestamp, $body),
                ])->withBody($body, 'application/json')->post($hook->url);
                $ok = $response->successful();
                $delivery->forceFill(['attempts' => $attempt, 'response_code' => $response->status(), 'error' => $ok ? null : Str::limit($response->body(), 480)])->save();
            } catch (\Throwable $e) {
                $ok = false;
                $delivery->forceFill(['attempts' => $attempt, 'response_code' => null, 'error' => Str::limit($e->getMessage(), 480)])->save();
            }
            if ($ok) {
                $delivery->forceFill(['status' => 'sent', 'sent_at' => now(), 'next_attempt_at' => null])->save();
                $sent++;
            } elseif ($attempt > count(self::BACKOFF)) {
                $delivery->forceFill(['status' => 'failed', 'next_attempt_at' => null])->save();
            } else {
                $delivery->forceFill(['next_attempt_at' => now()->addMinutes(self::BACKOFF[$attempt - 1])])->save();
            }
        }

        return $sent;
    }

    public static function signature(string $secret, string $timestamp, string $body): string
    {
        return hash_hmac('sha256', $timestamp.'.'.$body, $secret);
    }
}
