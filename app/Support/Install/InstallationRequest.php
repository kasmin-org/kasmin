<?php

namespace App\Support\Install;

/**
 * N2 (B): what an installation needs, collected by one of its ways – the web installer (steps 4–7), `php artisan kasmin:install`
 * or the start of a container – and carried out by Installer::complete(), the same for all three.
 */
final readonly class InstallationRequest
{
    /**
     * @param  string  $defaults  'none' for no standard content, anything else installs it in the language of the installation
     * @param  array<string, bool>  $accounting  keys of Installer::ACCOUNTING
     * @param  array{host: string, port: int, encryption: string, username: ?string, password: ?string, from_address: string, from_name: ?string}|null  $mail
     * @param  ?string  $publicUrl  the public address to confirm (null: none – a container sets it with KASMIN_PUBLIC_URL)
     * @param  ?string  $prefix  the prefix of the tables to write to .env first (null: the one of the configuration)
     * @param  ?string  $disclaimer  how the disclaimer was confirmed (Disclaimer::VIA), null: not yet
     * @param  ?string  $country  the country of the organisation (AT), null: not said
     * @param  ?string  $currency  EUR or CHF (Currency::CODES), null: the one of the country
     */
    public function __construct(
        public string $organisation,
        public string $locale,
        public string $defaults,
        public string $adminName,
        public string $adminEmail,
        public string $template = 'camp',
        public array $accounting = [],
        public ?array $mail = null,
        public ?string $publicUrl = null,
        public ?string $prefix = null,
        public ?string $disclaimer = null,
        public ?string $country = null,
        public ?string $currency = null,
    ) {}
}
