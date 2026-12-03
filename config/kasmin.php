<?php

return [
    /*
     * Version of the installed code. Release builds replace the VERSION file with the tag (e.g. 0.1.0).
     */
    'version' => trim((string) @file_get_contents(base_path('VERSION'))) ?: '0.0.0-dev',

    /*
     * Directory for automatic database backups before upgrades (relative to storage/app).
     */
    'backup_path' => env('KASMIN_BACKUP_PATH', 'backups'),

    /*
     * Token for the HTTP hooks (upgrade after deployment, web cron, demo set-up). Hooks are disabled when empty.
     */
    'hook_token' => env('KASMIN_HOOK_TOKEN'),

    /*
     * One-time token of the web installer /install (0.46.2): written by the set-up script, or the variable of the
     * container. Empty: Kasmin creates one in storage/app/private/install-token.txt (App\Support\Install\InstallToken).
     */
    'install_token' => env('KASMIN_INSTALL_TOKEN'),

    /*
     * "docker" in the official image: the self-update is disabled there (update the image instead).
     */
    'runtime' => env('KASMIN_RUNTIME'),

    /*
     * Addresses of reverse proxies (IP addresses or ranges, comma-separated) whose forwarded headers are trusted, for
     * the container or a server without the admin interface (02g). Combined with the proxy of the global settings:
     * docs/admin/hosting.md, section "Reverse proxies and Cloudflare".
     */
    'trusted_proxies' => env('KASMIN_TRUSTED_PROXIES'),

    /*
     * Large PDFs ask PHP for 256 MB for their request where the hoster allows it (Requirements::moreMemory()). false
     * behaves like a hoster that fixes the limit of the package: the CI job "Webhoster limits" proves 128 MB this way.
     */
    'memory_raise' => (bool) env('KASMIN_MEMORY_RAISE', true),
    // 0.48: how the cron job runs its commands – "auto" (each as its own PHP command where proc_open() and a PHP for the
    // command line exist, otherwise in the call itself) or "in_process" (always in the call itself).
    'cron_mode' => env('KASMIN_CRON_MODE', 'auto'),

    /*
     * Time of the daily notification digest (weekly digests go out on Mondays at the same time), NT04.
     */
    'digest_time' => env('KASMIN_DIGEST_TIME', '07:00'),

    // Spam protection of public forms (RG08).
    'proof_of_work' => (bool) env('KASMIN_PROOF_OF_WORK', true),

    // Second factor for administrative roles (authenticator app). Off: login only with the token sent by e-mail (LG01).
    'second_factor' => (bool) env('KASMIN_SECOND_FACTOR', false),

    // Days an approval request of an automation stays open (AT04, AT05).
    // API key for `kasmin:import:people --webling` (read permission), only needed during a migration.
    'webling_key' => env('KASMIN_WEBLING_KEY'),

    'approval_days' => (int) env('KASMIN_APPROVAL_DAYS', 7),

    /*
     * Demo instances (APP_ENV=demo): language of the demo data, first administrator and e-mail domain of the
     * fictitious people (a catch-all mailbox makes their login links readable).
     */
    'demo' => [
        'locale' => env('KASMIN_DEMO_LOCALE', 'en'),
        'admin_email' => env('KASMIN_DEMO_ADMIN_EMAIL', 'admin@example.org'),
        'email_domain' => env('KASMIN_DEMO_EMAIL_DOMAIN', 'example.org'),
    ],
];
