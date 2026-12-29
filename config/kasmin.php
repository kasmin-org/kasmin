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
     * Token of the web cron only: /system/cron?token=… – the address that is given to a cron service. It opens no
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
     * Public keys of the release signatures (docs/development/signing.md): key id (16 hexadecimal digits, as
     * minisign prints it) => public key (the second line of minisign.pub). Never read from .env – the key is part of the
     * code, like the set-up script (KASMIN_RELEASE_KEYS in installer/kasmin-setup.php, the same list). The self-update
     * installs a package only with a valid signature of one of these keys (without any key: the SHA-256 checksum only). Key rotation: add the new key, release, sign with the new key from the next release on, then remove
     * the old key.
     */
    'release_keys' => [
        '6B8D7709B3A27C96' => 'RWSWfKKzCXeNaz0YdLbaHOSgLOQDd2wGEECZ2WVxv3vQKiJ3dFhUwdoT',
    ],

    /*
     * "docker" in the official image: the self-update is disabled there (update the image instead).
     */
    'runtime' => env('KASMIN_RUNTIME'),

    /*
     * Addresses of reverse proxies (IP addresses or ranges, comma-separated) whose forwarded headers are trusted, for
     * the container or a server without the admin interface. Combined with the proxy of the global settings:
     * docs/installation/technical/requirements.md, section "Reverse proxies and Cloudflare".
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
     * Time zone in which times are shown and entered: the setting of the global settings wins
     * (RuntimeSettings). PHP and the database always work in UTC (config/app.php), stored times are in UTC.
     */
    'timezone' => 'UTC',

    /*
     * Time of the daily notification digest (weekly digests go out on Mondays at the same time). The setting of the
     * global settings wins (RuntimeSettings).
     */
    'digest_time' => '07:00',

    // Spam protection of public forms.
    'proof_of_work' => (bool) env('KASMIN_PROOF_OF_WORK', true),

    // Days an approval request of an automation stays open; the setting of the global settings wins (RuntimeSettings).
    'approval_days' => 7,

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
