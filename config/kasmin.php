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
     * Token of the web cron only (N2, review): /system/cron?token=… – the address that is given to a cron service. It opens no
     * other hook (update, upgrade), unlike KASMIN_HOOK_TOKEN, which the web cron accepts as well. Written by the installation on
     * web hosting (App\Support\System\CronCommands).
     */
    'cron_token' => env('KASMIN_CRON_TOKEN'),

    /*
     * One-time token of the web installer /install (0.46.2): written by the set-up script, or the variable of the
     * container. Empty: Kasmin creates one in storage/app/private/install-token.txt (App\Support\Install\InstallToken).
     */
    'install_token' => env('KASMIN_INSTALL_TOKEN'),

    /*
     * Public keys of the release signatures (package 10, docs/development/signing.md): key id (16 hexadecimal digits, as
     * minisign prints it) => public key (the second line of minisign.pub). Never read from .env – the key is part of the
     * code, like the set-up script (KASMIN_RELEASE_KEYS in installer/kasmin-setup.php, the same list). Empty: packages are
     * checked by their SHA-256 checksum only. Once a key is here, the self-update installs a package only with a valid
     * signature. Key rotation: add the new key, release, sign with the new key from the next release on, then remove
     * the old key.
     */
    'release_keys' => [
        // 'ABCDEF0123456789' => 'RW…',
    ],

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
     * Time zone in which times are shown and entered (package 11): the setting of the global settings wins
     * (RuntimeSettings). PHP and the database always work in UTC (config/app.php), stored times are in UTC.
     */
    'timezone' => 'UTC',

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
