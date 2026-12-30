<?php

namespace App\Support\Mail\Direct;

use App\Support\Dns\DnsName;
use App\Support\Dns\DnsResolver;
use App\Support\Dns\Ip;
use App\Support\Install\NetworkLookup;
use Throwable;

/**
 * Whether this server reaches other mail servers (port 25), and from which addresses. Connects to the mail server of a recipient up to the
 * encryption and says goodbye – no mail, no address. When it does not answer, or not as it should, one or two large providers are asked as well:
 * they tell a closed port from a server that is down.
 */
final class PortCheck
{
    /** Domains of large providers whose mail servers always answer; Google also names the address it is called from. */
    private const array LARGE = ['gmail.com', 'outlook.com'];

    /** Seconds that stay for the large providers. */
    private const float FOR_LARGE = 4.5;

    /** @var array<int, string> 4 or 6 => address of this server */
    public array $addresses = [];

    /** @var array<int, string> address of the website's server found without a connection, when none tells it */
    private array $own = [];

    public function __construct(private readonly DnsResolver $dns, private readonly SmtpConnector $connector, private readonly NetworkLookup $net, private readonly string $name, private readonly float $until) {}

    public function result(?string $recipient): CheckResult
    {
        foreach ($this->net->interfaceAddresses() as $address) {
            if (Ip::isPublic($address)) {
                $this->own[(int) Ip::family($address)] ??= $address;
            }
        }
        $domain = $recipient === null ? null : DnsName::ofAddress($recipient);
        // Nine seconds: many servers let a stranger wait for the greeting on purpose, usually six seconds. But always enough is left for the large
        // providers, without which a closed port cannot be told from a server that is down.
        $theirs = $domain === null ? null : $this->try($domain, 4, 2, min(9, $this->until - microtime(true) - self::FOR_LARGE));
        $large = null;
        foreach ($theirs === 'fine' && isset($this->addresses[4]) ? [] : self::LARGE as $provider) {
            $answer = $this->try($provider, 4, 1, 4);
            $large = $large === null || $answer === 'fine' ? $answer : $large;
            if ($answer === 'fine' && isset($this->addresses[4])) {
                break;
            }
        }
        $ipv6 = $this->try(self::LARGE[0], 6, 1, 4);
        $open = in_array('fine', [$theirs, $large, $ipv6], true);
        if ($open && $this->addresses === []) {
            $this->addresses = $this->own;
        }
        [$status, $code] = match (true) {
            $theirs === 'fine' => [CheckResult::OK, 'open'],
            $open => $theirs === null || $theirs === 'none' ? [CheckResult::OK, 'open'] : [CheckResult::WARNING, 'only_'.$theirs],
            in_array('certificate', [$theirs, $large], true), in_array('unencrypted', [$theirs, $large], true) => [CheckResult::ERROR, 'redirected'],
            in_array('refused', [$theirs, $large], true) => [CheckResult::ERROR, 'refused'],
            $large === 'silent' => [CheckResult::ERROR, 'closed'],
            default => [CheckResult::ERROR, 'unknown'], // no large provider was called: the DNS does not answer, or there was no time
        };
        if ($status === CheckResult::ERROR) {
            $this->addresses = []; // nothing goes out from here
        }

        return new CheckResult('port', $status, $code, ['addresses' => implode(', ', $this->addresses), 'domain' => (string) $domain]);
    }

    /**
     * @return 'fine'|'silent'|'refused'|'unencrypted'|'certificate'|'none' none: the domain has no such server
     */
    private function try(string $domain, int $family, int $most, float $seconds): string
    {
        $until = min($this->until, microtime(true) + $seconds);
        $state = 'none';
        $tries = 0;
        foreach (array_slice(MailServers::of($domain, $this->dns)->hosts, 0, $most) as $host) {
            foreach (array_slice(MailServers::addresses($host, [$family], $this->dns), 0, 1) as [$address]) {
                $left = $until - microtime(true);
                if ($left < 3 || $tries++ >= $most || ! $this->connector->allowed($address)) {
                    continue;
                }
                $connection = $this->connector->open($host, $address, $this->name, min(3, $left), $left, $left);
                try {
                    $connection->start();
                    $state = 'fine';
                } catch (Throwable $e) {
                    $state = match (DirectDeliveryFailed::from($e, $domain, $host, false)->kind) {
                        'certificate' => 'certificate', 'no_starttls' => 'unencrypted', 'no_answer' => 'silent', default => 'refused',
                    };
                }
                $this->learn($connection, $address, $family);
                $connection->close();
                if ($state === 'fine') {
                    return 'fine';
                }
            }
        }

        return $state;
    }

    /** The address the connection goes out from: the one of this computer, else – behind a router – the one the other server names. */
    private function learn(SmtpConnection $connection, string $theirs, int $family): void
    {
        $own = $connection->ownAddress();
        preg_match_all('/(?<![\w.:])(?:\d{1,3}(?:\.\d{1,3}){3}|[0-9a-f]{0,4}(?::[0-9a-f]{0,4}){2,7})(?![\w.:])/i', explode("\n", $connection->greeting)[0], $named);
        foreach ([$own, ...$named[0]] as $address) {
            $address = $address === null ? null : Ip::normal($address);
            if ($address !== null && Ip::family($address) === $family && Ip::isPublic($address) && $address !== Ip::normal($theirs)) {
                $this->addresses[$family] ??= $address;

                return;
            }
        }
    }
}
