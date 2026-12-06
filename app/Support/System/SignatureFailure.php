<?php

declare(strict_types=1);

namespace App\Support\System;

use RuntimeException;

/** A signature that does not verify; the code is one of the constants of ReleaseSignature. */
class SignatureFailure extends RuntimeException
{
    public function __construct(public readonly string $reason, public readonly ?string $keyId = null)
    {
        parent::__construct((string) __('system.signature.failed.'.$reason, ['id' => (string) $keyId]));
    }
}
