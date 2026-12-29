<?php

// Kasmin has no queue: long work runs in blocks of the cron job and of the pages (docs/installation/cron.md). A job of a package
// runs at once; there are no tables for jobs.
return [

    'default' => 'sync',

    'connections' => [
        'sync' => [
            'driver' => 'sync',
        ],
    ],

    'failed' => [
        'driver' => 'null',
    ],

];
