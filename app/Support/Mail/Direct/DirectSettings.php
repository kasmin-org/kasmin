<?php

namespace App\Support\Mail\Direct;

/** How a mail is delivered directly: the name of this server for each kind of address, over which of them it sends, and the key it signs with. */
final readonly class DirectSettings
{
    /**
     * @param  array<int, string>  $names  4 or 6 => name that leads to the address of this server and back
     * @param  list<int>  $families  4, 6 or both; IPv4 always comes first
     * @param  DkimKey|null  $dkim  null: the mail goes out unsigned
     */
    public function __construct(public array $names = [], public array $families = [4, 6], public ?DkimKey $dkim = null) {}

    /** What the checks have found out about this server. */
    public static function of(?DirectReport $report, ?DkimKey $dkim = null): self
    {
        return $report === null ? new self(dkim: $dkim) : new self($report->names, $report->families(), $dkim);
    }

    public function name(int $family): string
    {
        return $this->names[$family] ?? array_values($this->names)[0] ?? ServerName::fallback();
    }
}
