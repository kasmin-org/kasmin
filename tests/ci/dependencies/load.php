<?php

/* The classes of the nightly dependency updates, without Composer: they have to work before any package is installed. */

declare(strict_types=1);

foreach (['Json', 'Secrets', 'Archive', 'Installation', 'Locks', 'PullRequests', 'Advisories', 'Outcome', 'ReleaseNotes', 'Guard', 'Baseline', 'PackageScan', 'PackageFiles', 'Diff', 'SourceReview', 'Verdict', 'Clearance', 'Report', 'Logs'] as $class) {
    require_once __DIR__."/{$class}.php";
}
