<?php

namespace App\Support\Mail\Direct;

use App\Support\Dns\DnsName;
use App\Support\Dns\DnsResolver;
use Closure;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Message;
use Symfony\Component\Mime\RawMessage;
use Throwable;

/**
 * Direct delivery: hands each mail to the mail server of its recipient. The one way for all of them – login links (Mail::to), the queue
 * (Sender) and the test mail. Encrypted with a checked certificate and without a fallback, signed with DKIM when there is a key in the
 * settings, and never longer than the time it is given.
 */
class DirectTransport extends AbstractTransport
{
    /** At most this many connections for one mail. */
    private const int MOST_TRIES = 5;

    /**
     * @param  DirectSettings|(Closure(): DirectSettings)  $settings
     * @param  (Closure(): DnsResolver)|null  $dns  a new one for every mail: it keeps answers and has a time limit
     * @param  (Closure(): float)|float  $seconds  for the whole delivery of a mail
     */
    public function __construct(private readonly DirectSettings|Closure $settings, private readonly ?SmtpConnector $connector = null, private readonly ?Closure $dns = null, private readonly Closure|float $seconds = 20.0)
    {
        parent::__construct();
    }

    public function send(RawMessage $message, ?Envelope $envelope = null): ?SentMessage
    {
        $settings = $this->settings();
        if ($settings->dkim !== null && $message instanceof Message && DkimKey::supported()) {
            $envelope ??= Envelope::create($message);
            $message = $settings->dkim->signer()->sign($message);
        }

        return parent::send($message, $envelope);
    }

    public function __toString(): string
    {
        return 'direct://';
    }

    /** Each domain gets the mail once, for all of its recipients. One that fails does not keep it from the others. */
    protected function doSend(SentMessage $message): void
    {
        $until = microtime(true) + ($this->seconds instanceof Closure ? ($this->seconds)() : $this->seconds);
        $domains = [];
        foreach ($message->getEnvelope()->getRecipients() as $recipient) {
            $domains[DnsName::ofAddress($recipient->getAddress()) ?? ''][] = $recipient;
        }
        $failed = null;
        $mail = new RawMessage($message->toString()); // the parts of a message can be read only once, but a second server may have to get it
        foreach ($domains as $domain => $recipients) {
            try {
                $this->deliver($mail, $message->getEnvelope()->getSender(), $domain, $recipients, $until);
            } catch (DirectDeliveryFailed $e) {
                $failed ??= $e;
            }
        }
        if ($failed !== null) {
            throw $failed;
        }
    }

    /** @param  non-empty-list<Address>  $recipients */
    private function deliver(RawMessage $mail, Address $sender, string $domain, array $recipients, float $until): void
    {
        $to = $recipients[0]->getAddress();
        if ($domain === '') {
            throw new DirectDeliveryFailed('no_domain', 'Not a domain of the internet: '.$to, $to);
        }
        $settings = $this->settings();
        $connector = $this->connector ?? app(SmtpConnector::class);
        $dns = $this->dns !== null ? ($this->dns)() : app(DnsResolver::class);
        $servers = MailServers::of($domain, $dns);
        if ($servers->problem !== null) {
            throw new DirectDeliveryFailed($servers->problem, 'No mail server found for '.$domain, $to);
        }
        $failed = null;
        $tries = 0;
        foreach ($servers->hosts as $host) {
            foreach (array_slice(MailServers::addresses($host, $settings->families, $dns), 0, 2) as [$address, $family]) {
                $left = $until - microtime(true);
                if ($tries >= self::MOST_TRIES || $left < 0.5) {
                    break 2;
                }
                if (! $connector->allowed($address)) {
                    continue;
                }
                $tries++;
                // Half of the time at most for one server, so that a second one still gets its turn.
                $connection = $connector->open($host, $address, $settings->name($family), min(5, $left / 2), min(15, $left), $left);
                try {
                    $connection->start();
                } catch (Throwable $e) {
                    $connection->close();
                    $failed = DirectDeliveryFailed::from($e, $to, $host, false);

                    continue;
                }
                try {
                    $connection->send($mail, new Envelope($sender, $recipients));

                    return;
                } catch (Throwable $e) {
                    $failed = DirectDeliveryFailed::from($e, $to, $host, true, $connection->handedOver);
                    if ($failed->getCode() < 400 || $failed->getCode() >= 500) {
                        throw $failed; // refused for good; or it is not known whether the server has the mail: another one would send it twice
                    }

                    continue 2;
                } finally {
                    $connection->close();
                }
            }
        }

        throw $failed ?? new DirectDeliveryFailed($tries > 0 || $until - microtime(true) < 0.5 ? 'no_answer' : 'no_server', 'No mail server of '.$domain.' could be reached.', $to, $servers->hosts[0]);
    }

    private function settings(): DirectSettings
    {
        return $this->settings instanceof Closure ? ($this->settings)() : $this->settings;
    }
}
