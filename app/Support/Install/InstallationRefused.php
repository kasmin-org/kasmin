<?php

namespace App\Support\Install;

use RuntimeException;

/**
 * N2 (B): Installer::complete() did not install – with the field or topic it is about (database, requirements, installed) and a
 * message that says what to do.
 */
final class InstallationRefused extends RuntimeException
{
    public function __construct(public readonly string $topic, string $message)
    {
        parent::__construct($message);
    }
}
