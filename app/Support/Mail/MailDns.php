<?php

namespace App\Support\Mail;

use App\Models\MailAccount;
use App\Models\SenderProfile;
use Illuminate\Support\Str;
use Symfony\Component\Mime\Crypto\DkimSigner;

/**
 * DNS check of the sender domains (ST02): SPF and DMARC for every account, with concrete suggestions; warning if DMARC
 * is not "p=reject". DKIM only where Kasmin signs itself (02e: SMTP relay without signature, direct delivery): whether
 * PHP can sign and whether the TXT record at <selector>._domainkey.<domain> holds exactly the public key of the account.
 * The server of a provider signs with its own key and selector, which Kasmin neither knows nor needs: no DKIM line.
 */
class MailDns
{
    /** @var (callable(string, int): array<int, array<string, mixed>>)|null */
    private $resolver;

    /** @param (callable(string, int): array<int, array<string, mixed>>)|null $resolver for tests */
    public function __construct(?callable $resolver = null)
    {
        $this->resolver = $resolver;
    }

    /**
     * @return list<array{domain: string, account: string, direct: bool, delivery: string, checks: list<array{record: string, status: string, found: ?string, suggestion: ?string, detail: string}>}>
     */
    public function report(): array
    {
        $rows = [];
        $sender = SenderProfile::main();
        $pairs = $sender === null ? [] : [[Str::lower(Str::after($sender->from_address, '@')), MailAccount::main()]];
        $default = (string) config('mail.from.address');
        if ($default !== '' && str_contains($default, '@')) {
            $pairs[] = [Str::lower(Str::after($default, '@')), MailAccount::main()];
        }
        $seen = [];
        foreach ($pairs as [$domain, $account]) {
            $key = $domain.'|'.($account->id ?? 0);
            if ($domain === '' || isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $rows[] = $this->check($domain, $account);
        }

        return $rows;
    }

    /**
     * @return array{domain: string, account: string, direct: bool, delivery: string, checks: list<array{record: string, status: string, found: ?string, suggestion: ?string, detail: string}>}
     */
    public function check(string $domain, ?MailAccount $account): array
    {
        $direct = $account?->isDirect() ?? false;
        $checks = [];

        // SPF
        $spf = $this->txt($domain, fn ($v) => str_starts_with(strtolower($v), 'v=spf1'));
        $sender = $direct ? 'a:'.(gethostname() ?: 'your-server') : ($account?->smtp_host ? 'a:'.$account->smtp_host : 'mx');
        $checks[] = [
            'record' => 'SPF', 'status' => $spf ? (str_contains($spf, '-all') || str_contains($spf, '~all') ? 'ok' : 'warning') : 'error',
            'found' => $spf, 'suggestion' => $spf ? null : "{$domain}. TXT \"v=spf1 ".($sender === 'mx' ? 'mx' : 'mx '.$sender).' -all"',
            'detail' => $spf ? '' : __('system.dns.spf_missing'),
        ];

        // DKIM: only where Kasmin signs (02e). The record of exactly the configured selector, compared with the key.
        if ($account !== null && $account->signsDkim()) {
            $checks[] = $this->dkim($domain, $account);
        }

        // DMARC
        $dmarc = $this->txt('_dmarc.'.$domain, fn ($v) => str_starts_with(strtolower($v), 'v=dmarc1'));
        $policy = $dmarc && preg_match('/\bp=(\w+)/i', $dmarc, $m) ? strtolower($m[1]) : null;
        $suggested = "_dmarc.{$domain}. TXT \"v=DMARC1; p=reject; adkim=s; aspf=s; rua=mailto:dmarc@{$domain}\"";
        $checks[] = [
            'record' => 'DMARC', 'status' => $policy === 'reject' ? 'ok' : ($dmarc ? 'warning' : 'error'),
            'found' => $dmarc, 'suggestion' => $policy === 'reject' ? null : $suggested,
            'detail' => $dmarc ? ($policy === 'reject' ? '' : __('system.dns.dmarc_not_reject', ['policy' => $policy ?? '–'])) : __('system.dns.dmarc_missing'),
        ];

        return ['domain' => $domain, 'account' => $account->name ?? __('system.dns.server_settings'), 'direct' => $direct, 'delivery' => $account->delivery ?? 'smtp', 'checks' => $checks];
    }

    /** @return array{record: string, status: string, found: ?string, suggestion: ?string, detail: string} */
    private function dkim(string $senderDomain, MailAccount $account): array
    {
        $line = ['record' => 'DKIM', 'status' => 'error', 'found' => null, 'suggestion' => null, 'detail' => ''];
        if (! self::canSignDkim()) {
            return ['detail' => __('system.dns.dkim_unsupported')] + $line;
        }
        $expected = $account->dkim_private_key ? $account->dkimRecord() : null;
        $selector = (string) $account->dkim_selector;
        if ($expected === null || $selector === '') {
            return ['detail' => __('system.dns.dkim_no_key')] + $line;
        }
        $name = $selector.'._domainkey.'.$account->dkimDomain($senderDomain);
        $found = $this->txt($name, fn ($v) => str_contains($v, 'p='));
        $normalise = fn (string $v) => preg_replace('/[\s"]+/', '', $v);
        $ok = $found !== null && $normalise($found) === $normalise($expected);

        return [
            'record' => 'DKIM', 'status' => $ok ? 'ok' : 'error',
            'found' => $found !== null ? $selector.'._domainkey: '.Str::limit($found, 80) : null,
            'suggestion' => $ok ? null : "{$name}. TXT \"{$expected}\"",
            'detail' => $ok ? __('system.dns.dkim_signs', ['name' => $name])
                : __($found === null ? 'system.dns.dkim_missing' : 'system.dns.dkim_mismatch', ['name' => $name]),
        ];
    }

    public static function canSignDkim(): bool
    {
        return extension_loaded('openssl') && class_exists(DkimSigner::class);
    }

    /** First TXT record of a name matching the filter. */
    private function txt(string $name, callable $filter): ?string
    {
        $records = $this->resolver !== null ? ($this->resolver)($name, DNS_TXT) : (@dns_get_record($name, DNS_TXT) ?: []);
        foreach ($records as $record) {
            $value = (string) ($record['txt'] ?? implode('', (array) ($record['entries'] ?? [])));
            if ($filter($value)) {
                return $value;
            }
        }

        return null;
    }
}
