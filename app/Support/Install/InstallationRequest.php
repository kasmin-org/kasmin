<?php

namespace App\Support\Install;

/**
 * What an installation needs, collected by one of its ways – the web installer (steps 4–7), `php artisan kasmin:install`
 * or the start of a container – and carried out by Installer::complete(), the same for all three.
 */
final readonly class InstallationRequest
{
    /**
     * @param  string  $template  the content to begin with, in the language of the installation (Defaults::TEMPLATES)
     * @param  array<string, bool>  $accounting  keys of Installer::ACCOUNTING
     * @param  array{host: string, port: int, encryption: string, username: ?string, password: ?string, from_address: string, from_name: ?string}|null  $mail
     * @param  ?string  $publicUrl  the public address to confirm (null: none – a container sets it with KASMIN_PUBLIC_URL)
     * @param  ?string  $prefix  the prefix of the tables to write to .env first (null: the one of the configuration)
     * @param  ?string  $disclaimer  how the disclaimer was confirmed (Disclaimer::VIA), null: not yet
     * @param  ?string  $country  the country of the organisation (AT), null: not said
     * @param  ?string  $currency  EUR or CHF (Currency::CODES), null: the one of the country
     * @param  bool  $placeDirectory  postal code and place offer each other in every address (Places)
     */
    public function __construct(
        public string $organisation,
        public string $locale,
        public string $adminFirstName,
        public string $adminLastName,
        public string $adminEmail,
        public string $template = 'camp',
        public array $accounting = [],
        public ?array $mail = null,
        public ?string $publicUrl = null,
        public ?string $prefix = null,
        public ?string $disclaimer = null,
        public ?string $country = null,
        public ?string $currency = null,
        public bool $placeDirectory = true,
    ) {}
}
