<?php

namespace App\Support\Input;

/** A rule that never complains about what is stored already; the browser gets these values as well, so that somebody can type one in again. */
interface KeepsStored
{
    /** @return list<mixed> the stored values that break the rule, as the browser compares them */
    public function kept(): array;
}
