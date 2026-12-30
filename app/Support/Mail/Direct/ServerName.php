<?php

namespace App\Support\Mail\Direct;

use App\Support\Dns\DnsName;
use App\Support\Dns\Ip;
use App\Support\Install\NetworkLookup;

/**
 * The name this server introduces itself with (EHLO) as long as no name was found that leads to its address and back
 * (DirectReport::$names): its own full name, else the name of the website, which leads here, else its address. Never "localhost" or
 * 127.0.0.1, which many mail servers refuse.
 */
final class ServerName
{
    public static function fallback(?NetworkLookup $net = null): string
    {
        $net ??= app(NetworkLookup::class);
        $url = parse_url(config()->string('app.url', ''), PHP_URL_HOST);
        foreach ([$net->hostname(), is_string($url) ? $url : ''] as $name) {
            if (DnsName::isFullHostName($name)) {
                return (string) DnsName::normal($name);
            }
        }
        foreach ($net->interfaceAddresses() as $address) {
            if (Ip::isPublic($address)) {
                return $address; // Symfony writes it as [203.0.113.25]
            }
        }

        return $net->hostname() !== '' ? $net->hostname() : 'localhost';
    }
}
