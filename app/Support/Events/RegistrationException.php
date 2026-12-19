<?php

namespace App\Support\Events;

use RuntimeException;

/** Why a registration or an offer is refused: $reason is the key of the text in events.errors. */
class RegistrationException extends RuntimeException
{
    private function __construct(public readonly string $reason)
    {
        parent::__construct((string) __('events.errors.'.$reason));
    }

    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
