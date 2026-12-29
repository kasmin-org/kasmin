<?php

/* The classes of the nightly dependency updates, without Composer: they have to work before any package is installed. */

declare(strict_types=1);

foreach (['Json', 'Secrets', 'Locks', 'PullRequests', 'Advisories', 'Outcome', 'ReleaseNotes', 'Guard', 'Baseline', 'Text', 'Trees', 'PackageScan', 'Sessions', 'Review', 'Answer', 'Verdict', 'Clearance', 'Report', 'Logs'] as $class) {
    require_once __DIR__."/{$class}.php";
}
