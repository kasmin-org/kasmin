<?php

namespace App\Support\Install;

use App\Support\Mail\Direct\DirectDelivery;
use App\Support\Mail\Direct\DirectReport;
use App\Support\Mail\Direct\DirectSettings;
use App\Support\Mail\Direct\DirectTransport;
use App\Support\Mail\Direct\DkimKey;

/** A new installation that delivers its mails directly: the sender, the key for DKIM when mails are to be signed, and what the checks found. */
final readonly class DirectMail
{
    public function __construct(public string $fromAddress, public ?string $fromName = null, public ?DkimKey $dkim = null, public ?DirectReport $report = null) {}

    /** The same delivery as later: signed only when the DNS has the key, over the kinds of addresses that are allowed. */
    public function transport(): DirectTransport
    {
        return new DirectTransport(DirectSettings::of($this->report, $this->report?->dkimRight() === true ? $this->dkim : null), seconds: DirectDelivery::seconds(...));
    }
}
