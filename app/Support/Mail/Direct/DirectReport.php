<?php

namespace App\Support\Mail\Direct;

use Illuminate\Support\Carbon;

/**
 * What the checks for direct delivery have found out. SPF or DKIM must be right: alone, a wrong SPF record is an error, next to a right
 * DKIM signature a warning.
 */
final readonly class DirectReport
{
    /** @var array<string, CheckResult> in the order they are shown */
    public array $checks;

    /** When all checks were made; $at may be only that of one of them. */
    public int $whole;

    /**
     * @param  array<string, CheckResult>  $checks
     * @param  array<int, string>  $addresses  4 or 6 => address this server sends from
     * @param  array<int, string>  $names  4 or 6 => name that leads to this address and back
     * @param  array<int, bool>  $allowed  4 or 6 => whether SPF allows the address
     * @param  int|null  $whole  null: with this one
     */
    public function __construct(array $checks, public array $addresses, public array $names, public array $allowed, public string $domain, public string $fingerprint, public int $at, ?int $whole = null)
    {
        $this->whole = $whole ?? $at;
        $ordered = [];
        foreach (array_keys(CheckResult::ANCHORS) as $check) {
            if (isset($checks[$check])) {
                $ordered[$check] = $checks[$check];
            }
        }
        $this->checks = $ordered;
    }

    /** @return list<CheckResult> as they are shown: each with the state it has next to the others */
    public function results(): array
    {
        return array_values(array_map($this->settled(...), $this->checks));
    }

    public function result(string $check): ?CheckResult
    {
        return isset($this->checks[$check]) ? $this->settled($this->checks[$check]) : null;
    }

    /** SPF allows this server – at least over IPv4, or over the only kind of address it has. */
    public function spfRight(): bool
    {
        return $this->allowed[4] ?? $this->allowed[6] ?? false;
    }

    /** The DNS has the public key of Kasmin, so its signature counts. */
    public function dkimRight(): bool
    {
        return ($this->checks['dkim'] ?? null)?->code === 'right';
    }

    public function portOpen(): bool
    {
        return isset($this->checks['port']) && $this->checks['port']->status !== CheckResult::ERROR;
    }

    /** Whether direct delivery works here: the way out is open, and SPF or DKIM is right. */
    public function canSend(): bool
    {
        return $this->portOpen() && ($this->spfRight() || $this->dkimRight());
    }

    /** The state of all in one word, for a sentence below the list (mail_check.summary.…). */
    public function summary(): string
    {
        return match (true) {
            ($this->checks['port'] ?? null)?->code === 'unknown' => 'unknown',
            ! $this->portOpen() => 'port',
            $this->spfRight() && $this->dkimRight() => 'both',
            $this->spfRight() => 'spf',
            $this->dkimRight() => 'dkim',
            default => 'none',
        };
    }

    /**
     * The kinds of addresses Kasmin sends over. IPv6 only when it has a name and SPF allows it as it does IPv4: otherwise the big
     * providers refuse mails that arrive over IPv4.
     *
     * @return list<int>
     */
    public function families(): array
    {
        if (! isset($this->addresses[4])) {
            return isset($this->addresses[6]) ? [6] : [4, 6];
        }

        return isset($this->addresses[6], $this->names[6]) && (($this->allowed[6] ?? false) || ! ($this->allowed[4] ?? false)) ? [4, 6] : [4];
    }

    public function checkedAt(): Carbon
    {
        return Carbon::createFromTimestampUTC($this->at);
    }

    /** Of the list as a whole. */
    public function allCheckedAt(): Carbon
    {
        return Carbon::createFromTimestampUTC($this->whole);
    }

    /**
     * Whether a page checks anew when it is opened. While anything is yellow or red, somebody may just have put it right: then after ten minutes.
     *
     * @param  int  $seconds  how long a result counts with which all is right
     */
    public function isOld(int $seconds): bool
    {
        $toDo = array_filter($this->results(), fn (CheckResult $result): bool => in_array($result->status, [CheckResult::WARNING, CheckResult::ERROR], true)) !== [];

        return $this->whole < time() - ($toDo || $this->summary() !== 'both' ? min($seconds, 600) : $seconds);
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return ['checks' => array_map(fn (CheckResult $check): array => $check->toArray(), array_values($this->checks)), 'addresses' => $this->addresses, 'names' => $this->names,
            'allowed' => $this->allowed, 'domain' => $this->domain, 'fingerprint' => $this->fingerprint, 'at' => $this->at, 'whole' => $this->whole];
    }

    /** Null for what toArray() did not write. */
    public static function fromArray(mixed $data): ?self
    {
        if (! is_array($data) || ! is_array($data['checks'] ?? null) || ! is_string($data['domain'] ?? null) || ! is_string($data['fingerprint'] ?? null) || ! is_int($data['at'] ?? null)) {
            return null;
        }
        $checks = [];
        foreach (array_filter(array_map(CheckResult::fromArray(...), $data['checks'])) as $check) {
            $checks[$check->check] = $check;
        }
        $addresses = $names = $allowed = [];
        foreach ([4, 6] as $family) {
            if (is_array($data['addresses'] ?? null) && is_string($data['addresses'][$family] ?? null)) {
                $addresses[$family] = $data['addresses'][$family];
            }
            if (is_array($data['names'] ?? null) && is_string($data['names'][$family] ?? null)) {
                $names[$family] = $data['names'][$family];
            }
            if (is_array($data['allowed'] ?? null) && is_bool($data['allowed'][$family] ?? null)) {
                $allowed[$family] = $data['allowed'][$family];
            }
        }

        return new self($checks, $addresses, $names, $allowed, $data['domain'], $data['fingerprint'], $data['at'], is_int($data['whole'] ?? null) ? $data['whole'] : null);
    }

    private function settled(CheckResult $check): CheckResult
    {
        if ($check->check === 'port' && $this->addresses !== []) {
            return $check->with(values: ['addresses' => implode(', ', array_intersect_key($this->addresses, array_flip($this->families())))]);
        }
        if ($check->check === 'spf' && $check->status === CheckResult::ERROR && $this->dkimRight()) {
            return $check->with(CheckResult::WARNING, notes: ['dkim_is_enough']);
        }
        if ($check->check === 'dkim' && $check->status === CheckResult::WARNING && ! $this->spfRight()) {
            return $check->with(CheckResult::ERROR);
        }
        // Whether the mails of Kasmin fit a DMARC record follows from the two others: SPF is always for the domain of the sender.
        if ($check->check === 'dmarc' && isset($check->values['policy'])) {
            if ($this->spfRight() || ($this->dkimRight() && ($check->values['aligned'] ?? '') === '1')) {
                return $check->with(notes: ['dmarc_fits', ...$check->notes], without: $check->notes);
            }

            return $check->values['policy'] === 'none' ? $check : $check->with(CheckResult::WARNING, $this->dkimRight() ? 'fits_not_signed' : 'fits_not', without: ['dmarc_stricter']);
        }

        return $check;
    }
}
