<?php

namespace Tests\Feature\System;

use App\Filament\Pages\GlobalSettingsPage;
use App\Models\AuditEvent;
use App\Models\Person;
use App\Models\Role;
use App\Models\SystemNotification;
use App\Support\Auth\LoginLinks;
use App\Support\Install\Defaults;
use App\Support\Proxy\CloudflareIps;
use App\Support\Proxy\Proxy;
use App\Support\Proxy\ProxyMonitor;
use App\Support\Settings;
use App\Support\System\CronTasks;
use App\Support\System\SystemStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * 02g: Kasmin behind a reverse proxy or Cloudflare – which headers are trusted from whom, the list of Cloudflare, the checks
 * of the setting, and the settings page.
 */
class ProxyTest extends TestCase
{
    use RefreshDatabase;

    /** Two ranges of Cloudflare as its API answers them. */
    private const array ANSWER = ['success' => true, 'errors' => [], 'messages' => [], 'result' => [
        'ipv4_cidrs' => ['173.245.48.0/20', '104.16.0.0/13'], 'ipv6_cidrs' => ['2400:cb00::/32'], 'etag' => 'abc',
    ]];

    private const string CLOUDFLARE = '173.245.48.10';

    private const string VISITOR = '203.0.113.7';

    private ?string $cache = null;

    /** What Cloudflare answers in this test (Http::fake keeps the first stub of an address, so the answer is swapped here). */
    private mixed $answer = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('kasmin:upgrade', ['--no-backup' => true])->run(); // @phpstan-ignore method.nonObject
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        $this->answer = Http::response(self::ANSWER);
        Http::fake([CloudflareIps::URL => fn () => $this->answer]);
        Http::preventStrayRequests();
        // What a controller sees of the request.
        Route::get('/proxy-probe', fn (Request $request) => response()->json([
            'ip' => $request->ip(), 'secure' => $request->isSecure(), 'host' => $request->getHost(), 'port' => $request->getPort(),
        ]));
    }

    protected function tearDown(): void
    {
        if ($this->cache !== null) {
            @unlink($this->cache);
            @unlink($this->cache.'.cloudflare');
            @rmdir(dirname($this->cache));
        }
        Request::setTrustedProxies([], 0);
        parent::tearDown();
    }

    private function useCacheFile(): string
    {
        $dir = sys_get_temp_dir().'/kasmin-proxy-'.bin2hex(random_bytes(4));
        mkdir($dir);
        $this->cache = $dir.'/kasmin-proxy.php';
        config(['kasmin.proxy_cache' => $this->cache]);

        return $this->cache;
    }

    private function proxy(string $type, string $addresses = ''): void
    {
        Settings::set(Proxy::ENABLED, '1');
        Settings::set(Proxy::TYPE, $type);
        Settings::set(Proxy::ADDRESSES, $addresses);
        app(Proxy::class)->refresh();
    }

    private function storeCloudflareList(): void
    {
        $this->answer = Http::response(self::ANSWER);
        $this->assertTrue(CloudflareIps::refresh());
    }

    /** @param  array<string, mixed>|string  $body */
    private function cloudflareAnswers(array|string $body, int $status = 200): void
    {
        $this->answer = Http::response($body, $status);
    }

    /**
     * With the full address: a relative one is completed with the host of the request before (which may be forwarded).
     *
     * @param  array<string, string>  $headers
     * @return array{ip: string, secure: bool, host: string, port: int}
     */
    private function probe(string $from, array $headers): array
    {
        /** @var array{ip: string, secure: bool, host: string, port: int} */
        return $this->flushHeaders()->withServerVariables(['REMOTE_ADDR' => $from])->withHeaders($headers)->get('http://localhost/proxy-probe')->assertOk()->json();
    }

    private function administrator(string $email = 'admin@example.org'): Person
    {
        $person = Person::factory()->create(['locale' => 'en']);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);

        return self::loginAddress($person->id, $email);
    }

    /** @return array<string, array{0: string, 1: string, 2: array<string, string>, 3: string, 4: bool}> type, from, headers, address, https */
    public static function requests(): array
    {
        $spoof = ['X-Forwarded-For' => '198.51.100.1', 'X-Real-IP' => '198.51.100.1', 'CF-Connecting-IP' => '198.51.100.1', 'X-Forwarded-Proto' => 'https'];

        return [
            'nginx: X-Forwarded-For and the scheme from the proxy' => ['nginx', '10.0.0.5', ['X-Forwarded-For' => self::VISITOR, 'X-Forwarded-Proto' => 'https'], self::VISITOR, true],
            'nginx: X-Real-IP without X-Forwarded-For' => ['nginx', '10.0.0.5', ['X-Real-IP' => self::VISITOR], self::VISITOR, false],
            'nginx: an address the browser put in front is not taken' => ['nginx', '10.0.0.5', ['X-Forwarded-For' => '198.51.100.1, '.self::VISITOR], self::VISITOR, false],
            // Review before 0.52: both headers must name the same visitor – one of them may come from the browser, past a proxy
            // that sets only the other.
            'nginx: X-Real-IP and X-Forwarded-For of the proxy agree' => ['nginx', '10.0.0.5', ['X-Forwarded-For' => '198.51.100.1, '.self::VISITOR, 'X-Real-IP' => self::VISITOR], self::VISITOR, false],
            'nginx: X-Forwarded-For of the browser past a proxy that sets X-Real-IP' => ['nginx', '10.0.0.5', ['X-Forwarded-For' => '198.51.100.1', 'X-Real-IP' => self::VISITOR], '10.0.0.5', false],
            'nginx: X-Real-IP of the browser past a proxy that sets X-Forwarded-For' => ['nginx', '10.0.0.5', ['X-Forwarded-For' => self::VISITOR, 'X-Real-IP' => '198.51.100.1'], '10.0.0.5', false],
            'nginx: a range of the setting' => ['nginx', '172.18.0.3', ['X-Forwarded-For' => self::VISITOR], self::VISITOR, false],
            'nginx: headers of anybody else are ignored' => ['nginx', '192.0.2.44', $spoof, '192.0.2.44', false],
            'nginx: CF-Connecting-IP is not an nginx header' => ['nginx', '10.0.0.5', ['CF-Connecting-IP' => self::VISITOR], '10.0.0.5', false],
            'apache: X-Forwarded-For' => ['apache', '10.0.0.5', ['X-Forwarded-For' => self::VISITOR, 'X-Forwarded-Proto' => 'https'], self::VISITOR, true],
            'apache: headers of anybody else are ignored' => ['apache', '192.0.2.44', $spoof, '192.0.2.44', false],
            'caddy' => ['caddy', '10.0.0.5', ['X-Forwarded-For' => self::VISITOR, 'X-Forwarded-Proto' => 'https'], self::VISITOR, true],
            'traefik' => ['traefik', '10.0.0.5', ['X-Forwarded-For' => self::VISITOR, 'X-Forwarded-Proto' => 'https'], self::VISITOR, true],
            'traefik: headers of anybody else are ignored' => ['traefik', '192.0.2.44', $spoof, '192.0.2.44', false],
            'haproxy' => ['haproxy', '10.0.0.5', ['X-Forwarded-For' => self::VISITOR, 'X-Forwarded-Proto' => 'https'], self::VISITOR, true],
            'haproxy: X-Real-IP is not taken' => ['haproxy', '10.0.0.5', ['X-Real-IP' => self::VISITOR], '10.0.0.5', false],
            'other' => ['other', '10.0.0.5', ['X-Forwarded-For' => self::VISITOR, 'X-Forwarded-Proto' => 'https'], self::VISITOR, true],
            'other: headers of anybody else are ignored' => ['other', '192.0.2.44', $spoof, '192.0.2.44', false],
            'cloudflare: CF-Connecting-IP, not X-Forwarded-For' => ['cloudflare', self::CLOUDFLARE, ['CF-Connecting-IP' => self::VISITOR, 'X-Forwarded-For' => '198.51.100.1', 'X-Forwarded-Proto' => 'https'], self::VISITOR, true],
            'cloudflare: IPv6 range' => ['cloudflare', '2400:cb00::1', ['CF-Connecting-IP' => self::VISITOR], self::VISITOR, false],
            'cloudflare: without CF-Connecting-IP the connection counts' => ['cloudflare', self::CLOUDFLARE, ['X-Forwarded-For' => '198.51.100.1'], self::CLOUDFLARE, false],
            'cloudflare: headers of anybody else are ignored' => ['cloudflare', '192.0.2.44', $spoof, '192.0.2.44', false],
            'cloudflare: the local proxy address of another kind is not trusted' => ['cloudflare', '10.0.0.5', $spoof, '10.0.0.5', false],
        ];
    }

    /** @param  array<string, string>  $headers */
    #[DataProvider('requests')]
    public function test_each_kind_of_proxy_is_trusted_with_its_headers_and_only_from_its_addresses(string $type, string $from, array $headers, string $address, bool $https): void
    {
        $this->storeCloudflareList();
        $this->proxy($type, $type === 'cloudflare' ? '' : '10.0.0.5, 172.18.0.0/16');

        $seen = $this->probe($from, $headers);

        $this->assertSame([$address, $https], [$seen['ip'], $seen['secure']]);
    }

    public function test_the_host_and_port_are_taken_only_from_the_kinds_that_send_them_and_with_the_value_of_the_nearest_proxy(): void
    {
        $headers = ['X-Forwarded-For' => self::VISITOR, 'X-Forwarded-Host' => 'evil.example, kasmin.example', 'X-Forwarded-Port' => '8443', 'X-Forwarded-Proto' => 'http, https'];
        $this->proxy('apache', '10.0.0.5');
        $seen = $this->probe('10.0.0.5', $headers);
        // Apache appends to what the browser sent: the last value is the one of the proxy.
        $this->assertSame(['kasmin.example', true, 443], [$seen['host'], $seen['secure'], $seen['port']]);

        $this->proxy('other', '10.0.0.5');
        $this->assertSame(['kasmin.example', 8443], [($seen = $this->probe('10.0.0.5', $headers))['host'], $seen['port']]);

        foreach (['haproxy', 'nginx'] as $type) {
            $this->proxy($type, '10.0.0.5');
            $this->assertSame('localhost', $this->probe('10.0.0.5', $headers)['host'], $type.' sends no X-Forwarded-Host');
        }
        $this->storeCloudflareList();
        $this->proxy('cloudflare');
        $this->assertSame('localhost', $this->probe(self::CLOUDFLARE, $headers + ['CF-Connecting-IP' => self::VISITOR])['host']);
    }

    public function test_without_a_list_of_cloudflare_no_header_of_cloudflare_is_trusted_and_the_status_says_so(): void
    {
        $this->proxy('cloudflare');

        $this->assertSame(self::CLOUDFLARE, $this->probe(self::CLOUDFLARE, ['CF-Connecting-IP' => self::VISITOR])['ip']);
        $check = collect(app(SystemStatus::class)->checks())->firstWhere('key', 'proxy');
        $this->assertSame('warning', $check['status'] ?? null);
        $this->assertStringContainsString('no list of its addresses yet', (string) ($check['detail'] ?? ''));
    }

    public function test_the_environment_alone_works_as_before_and_adds_its_addresses_to_the_setting(): void
    {
        config(['kasmin.trusted_proxies' => '10.0.0.9, not-an-address']);
        app(Proxy::class)->refresh();
        // No setting: every X-Forwarded-* header of these addresses, as before 02g.
        $seen = $this->probe('10.0.0.9', ['X-Forwarded-For' => self::VISITOR, 'X-Forwarded-Host' => 'kasmin.example', 'X-Forwarded-Proto' => 'https']);
        $this->assertSame([self::VISITOR, 'kasmin.example', true], [$seen['ip'], $seen['host'], $seen['secure']]);
        $this->assertSame('192.0.2.44', $this->probe('192.0.2.44', ['X-Forwarded-For' => self::VISITOR])['ip']);
        $check = collect(app(SystemStatus::class)->checks())->firstWhere('key', 'proxy');
        $this->assertSame('warning', $check['status'] ?? null);
        $this->assertStringContainsString('not-an-address', (string) ($check['detail'] ?? ''));

        // With the setting: the addresses of both, the headers of the chosen kind.
        $this->proxy('nginx', '10.0.0.5');
        $this->assertSame(self::VISITOR, $this->probe('10.0.0.5', ['X-Forwarded-For' => self::VISITOR])['ip']);
        $seen = $this->probe('10.0.0.9', ['X-Forwarded-For' => self::VISITOR, 'X-Forwarded-Host' => 'kasmin.example']);
        $this->assertSame([self::VISITOR, 'localhost'], [$seen['ip'], $seen['host']]);

        // Cloudflare behind a proxy of the container: CF-Connecting-IP also from the addresses of the environment – when that proxy
        // got the request from Cloudflare (the address it added to X-Forwarded-For).
        $this->storeCloudflareList();
        $this->proxy('cloudflare');
        $this->assertSame(self::VISITOR, $this->probe('10.0.0.9', ['CF-Connecting-IP' => self::VISITOR, 'X-Forwarded-For' => '198.51.100.1, '.self::CLOUDFLARE])['ip']);
        $this->assertTrue(app(Proxy::class)->viaCloudflare());
        $this->assertSame(self::VISITOR, $this->probe(self::CLOUDFLARE, ['CF-Connecting-IP' => self::VISITOR])['ip']);
    }

    /**
     * Review before 0.52: a proxy of the container passes CF-Connecting-IP on from anybody who reaches it past Cloudflare. Such a
     * header claims nothing: the address of the connection counts, and the request does not count as one through Cloudflare.
     */
    public function test_cf_connecting_ip_sent_to_the_proxy_of_the_container_past_cloudflare_is_ignored(): void
    {
        config(['kasmin.trusted_proxies' => '10.0.0.9']);
        $this->storeCloudflareList();
        $this->proxy('cloudflare');

        foreach (['X-Forwarded-For' => '192.0.2.44', 'none' => null, 'spoofed in front' => self::CLOUDFLARE.', 192.0.2.44'] as $case => $forwarded) {
            $headers = ['CF-Connecting-IP' => '198.51.100.1'] + ($forwarded !== null ? ['X-Forwarded-For' => $forwarded] : []);
            $this->assertSame('10.0.0.9', $this->probe('10.0.0.9', $headers)['ip'], $case);
            $this->assertFalse(app(Proxy::class)->viaCloudflare(), $case);
            $this->assertFalse(ProxyMonitor::throughCloudflare(Request::create('/', server: ['REMOTE_ADDR' => '10.0.0.9'])), $case);
        }
    }

    /**
     * The headers nginx sends with the configuration of docs/admin/proxies.md: what it got ($sent), X-Forwarded-For ending with the
     * address it got the request from ($connection), the scheme and the host.
     *
     * @param  array<string, string>  $sent
     * @return array<string, string>
     */
    private function nginx(string $connection, array $sent): array
    {
        return array_merge($sent, ['X-Forwarded-For' => isset($sent['X-Forwarded-For']) ? $sent['X-Forwarded-For'].', '.$connection : $connection,
            'X-Forwarded-Proto' => 'https', 'X-Forwarded-Host' => 'camp.example.org', 'Host' => 'camp.example.org']);
    }

    public function test_the_nginx_configuration_of_the_documentation_behind_cloudflare(): void
    {
        // Package 12c (35A), docs/admin/proxies.md: Cloudflare → nginx on the same server → Kasmin. nginx takes the visitor from
        // CF-Connecting-IP only from the ranges of Cloudflare (real_ip), passes CF-Connecting-IP on and ends X-Forwarded-For with
        // the address of the Cloudflare server ($realip_remote_addr). Kasmin: kind "Cloudflare", KASMIN_TRUSTED_PROXIES=127.0.0.1.
        config(['kasmin.trusted_proxies' => '127.0.0.1']);
        $this->storeCloudflareList();
        $this->proxy('cloudflare');

        // Through Cloudflare (it sets CF-Connecting-IP and X-Forwarded-For with the visitor): the visitor, https, "through Cloudflare".
        $seen = $this->probe('127.0.0.1', $this->nginx(self::CLOUDFLARE, ['CF-Connecting-IP' => self::VISITOR, 'X-Forwarded-For' => '198.51.100.1, '.self::VISITOR]));
        $this->assertSame([self::VISITOR, true], [$seen['ip'], $seen['secure']]);
        $this->assertTrue(app(Proxy::class)->viaCloudflare());
        // Straight to nginx, past Cloudflare, with a made-up CF-Connecting-IP: the address of nginx – the header is not believed.
        $seen = $this->probe('127.0.0.1', $this->nginx('192.0.2.44', ['CF-Connecting-IP' => '198.51.100.1', 'X-Forwarded-For' => self::CLOUDFLARE]));
        $this->assertSame('127.0.0.1', $seen['ip']);
        $this->assertFalse(app(Proxy::class)->viaCloudflare());
        // Straight to Kasmin past nginx (port open by mistake): nothing of it is believed.
        $this->assertSame('192.0.2.44', $this->probe('192.0.2.44', $this->nginx(self::CLOUDFLARE, ['CF-Connecting-IP' => self::VISITOR]))['ip']);
        // The explanation below the choice in the settings links to that page.
        foreach (Proxy::TYPES as $type) {
            $this->assertStringContainsString('/admin/proxies/" target="_blank"', GlobalSettingsPage::proxyExplanation($type)->toHtml(), $type);
        }
    }

    public function test_switched_off_the_settings_trust_nothing(): void
    {
        $this->proxy('nginx', '10.0.0.5');
        Settings::set(Proxy::ENABLED, '0');
        app(Proxy::class)->refresh();

        $this->assertSame('10.0.0.5', $this->probe('10.0.0.5', ['X-Forwarded-For' => self::VISITOR])['ip']);
    }

    public function test_the_settings_are_read_from_a_compiled_file_without_the_database(): void
    {
        $file = $this->useCacheFile();
        $this->proxy('nginx', '10.0.0.5');
        $this->assertFileExists($file);

        // Changed behind its back: a new request still reads the file – no query of the settings.
        DB::table('system_meta')->where('key', Proxy::ADDRESSES)->update(['value' => '10.0.0.6']);
        DB::enableQueryLog();
        $config = (new Proxy)->config();
        $this->assertSame(['10.0.0.5'], $config['addresses']);
        $this->assertSame([], array_filter(DB::getQueryLog(), fn (array $q) => str_contains($q['query'], 'system_meta')));

        // The cron job writes it again (e.g. after a restored backup); a missing file is compiled from the database.
        $this->artisan('kasmin:proxy:check')->assertSuccessful(); // @phpstan-ignore method.nonObject
        $this->assertSame(['10.0.0.6'], (new Proxy)->config()['addresses']);
        unlink($file);
        $compiled = (new Proxy)->config();
        $this->assertSame(['10.0.0.6'], $compiled['addresses']);
        $this->assertFileExists($file);
    }

    public function test_the_list_of_cloudflare_is_checked_and_a_failure_keeps_the_last_one(): void
    {
        $this->storeCloudflareList();
        $this->assertSame(['173.245.48.0/20', '104.16.0.0/13', '2400:cb00::/32'], CloudflareIps::ranges());
        Http::assertSentCount(1);

        $bad = [
            'an address without prefix' => ['ipv4_cidrs' => ['173.245.48.1'], 'ipv6_cidrs' => []],
            'everything' => ['ipv4_cidrs' => ['0.0.0.0/0'], 'ipv6_cidrs' => []],
            'too wide' => ['ipv4_cidrs' => ['10.0.0.0/7'], 'ipv6_cidrs' => []],
            'IPv6 in the IPv4 list' => ['ipv4_cidrs' => ['2400:cb00::/32'], 'ipv6_cidrs' => []],
            'text' => ['ipv4_cidrs' => ['<script>'], 'ipv6_cidrs' => []],
            'no IPv4 range' => ['ipv4_cidrs' => [], 'ipv6_cidrs' => ['2400:cb00::/32']],
            'too many' => ['ipv4_cidrs' => array_map(fn (int $i) => "10.{$i}.0.0/16", range(0, 200)), 'ipv6_cidrs' => []],
            // Review after 0.52: an internal range would trust every computer of the own network.
            'internal' => ['ipv4_cidrs' => ['173.245.48.0/20', '10.0.0.0/8'], 'ipv6_cidrs' => []],
            'internal inside' => ['ipv4_cidrs' => ['172.0.0.0/8'], 'ipv6_cidrs' => []],
            'internal IPv6' => ['ipv4_cidrs' => ['173.245.48.0/20'], 'ipv6_cidrs' => ['fd00::/16']],
        ];
        foreach ($bad as $why => $result) {
            $this->cloudflareAnswers(['success' => true, 'result' => $result]);
            $this->assertFalse(CloudflareIps::refresh(), $why);
            $this->assertCount(3, CloudflareIps::ranges(), $why);
        }
        // Review after 0.52: an answer far larger than the list is refused (the download stops at 64 KB).
        $this->cloudflareAnswers((string) json_encode(self::ANSWER + ['padding' => str_repeat('x', CloudflareIps::MAX_BYTES)]));
        $this->assertFalse(CloudflareIps::refresh(), 'too large');
        $this->assertSame('Answer too large', CloudflareIps::error());
        $this->cloudflareAnswers('', 500);
        $this->assertFalse(CloudflareIps::refresh());
        $this->assertSame('HTTP 500', CloudflareIps::error());
        $this->cloudflareAnswers(['success' => false, 'errors' => [['message' => 'no']]]);
        $this->assertFalse(CloudflareIps::refresh());
        $this->assertCount(3, CloudflareIps::ranges());
    }

    public function test_the_list_is_fetched_once_a_day_retried_after_a_failure_and_an_old_one_is_reported_after_three_days(): void
    {
        $this->travelTo('2027-03-01 04:00');
        $this->storeCloudflareList();
        $this->proxy('cloudflare');
        $this->cloudflareAnswers('', 503);
        $this->travel(2)->hours();
        $this->assertNull(CloudflareIps::refreshIfDue(), 'fetched less than a day ago');
        $this->travel(20)->hours();
        $this->assertFalse(CloudflareIps::refreshIfDue());
        $this->travel(30)->minutes();
        $this->assertNull(CloudflareIps::refreshIfDue(), 'Cloudflare chosen: again after an hour');
        $this->travel(31)->minutes();
        $this->assertFalse(CloudflareIps::refreshIfDue());

        app(ProxyMonitor::class)->checkList();
        $this->assertSame(0, SystemNotification::query()->where('key', ProxyMonitor::STALE)->count(), 'two days old: no warning yet');
        $this->travelTo('2027-03-04 05:00');
        $this->artisan('kasmin:proxy:check')->assertSuccessful(); // @phpstan-ignore method.nonObject
        $warning = SystemNotification::query()->where('key', ProxyMonitor::STALE)->whereNull('resolved_at')->sole();
        $this->assertSame('warning', $warning->level);
        $this->assertStringContainsString('no newer one for 3 days', $warning->text('message', 'en'));
        $this->assertSame(self::VISITOR, $this->probe(self::CLOUDFLARE, ['CF-Connecting-IP' => self::VISITOR])['ip'], 'the old list stays in use');

        $this->storeCloudflareList();
        $this->artisan('kasmin:proxy:check')->assertSuccessful(); // @phpstan-ignore method.nonObject
        $this->assertNotNull($warning->refresh()->resolved_at);
    }

    public function test_the_cron_job_has_the_task_and_without_cloudflare_it_retries_after_six_hours(): void
    {
        $this->assertNotNull(CronTasks::find('kasmin:proxy:check'));
        $this->travelTo('2027-03-01 04:00');
        $this->cloudflareAnswers('', 503);
        $this->assertFalse(CloudflareIps::refreshIfDue());
        $this->travel(5)->hours();
        $this->assertNull(CloudflareIps::refreshIfDue());
        $this->travel(1)->hours();
        $this->assertFalse(CloudflareIps::refreshIfDue());
        $this->assertSame([], CloudflareIps::ranges());
        // No setting: no warning about the list.
        app(ProxyMonitor::class)->checkList();
        $this->assertSame(0, SystemNotification::query()->count());
    }

    public function test_requests_from_cloudflare_without_the_setting_are_reported_until_cloudflare_is_chosen(): void
    {
        $admin = $this->administrator();
        $this->storeCloudflareList();
        // Recorded during the last day: a session and an entry of the audit log from addresses of Cloudflare.
        DB::table('sessions')->insert(['id' => 'abc', 'user_id' => null, 'ip_address' => self::CLOUDFLARE, 'user_agent' => 'x', 'payload' => '', 'last_activity' => now()->getTimestamp()]);
        AuditEvent::query()->forceCreate(['occurred_at' => now()->subHours(3), 'actor_type' => 'system', 'action' => 'login.failed', 'ip' => '104.16.0.9']);
        AuditEvent::query()->forceCreate(['occurred_at' => now()->subDays(3), 'actor_type' => 'system', 'action' => 'login.failed', 'ip' => '104.16.0.10']);

        $this->assertSame(['104.16.0.9', self::CLOUDFLARE], ProxyMonitor::recordedCloudflareAddresses());
        $this->artisan('kasmin:proxy:check', ['--now' => true])->assertSuccessful(); // @phpstan-ignore method.nonObject
        $warning = SystemNotification::query()->where('key', ProxyMonitor::UNSET)->sole();
        $this->assertSame('warning', $warning->level);
        $this->assertStringContainsString('#proxy', (string) $warning->url);
        $this->assertSame(1, DB::table('outgoing_mails')->where('to_address', 'admin@example.org')->where('subject', 'like', '%Requests come through Cloudflare%')->count());
        // Mailed once, however often the cron job finds it again.
        $this->artisan('kasmin:proxy:check', ['--now' => true])->assertSuccessful(); // @phpstan-ignore method.nonObject
        $this->assertSame(1, DB::table('outgoing_mails')->where('subject', 'like', '%Requests come through Cloudflare%')->count());

        // Visible on every page of the admin interface and in the system status until it is fixed.
        $this->actingAs($admin)->withSession(['two_factor_passed' => true])->get('/admin')->assertOk()->assertSee('Requests come through Cloudflare')->assertSee('Open the proxy settings');
        $this->assertSame('warning', collect(app(SystemStatus::class)->checks())->firstWhere('key', 'proxy_warning')['status'] ?? null);

        Livewire::test(GlobalSettingsPage::class)->set('data.'.Proxy::ENABLED, true)->assertActionMounted('switchValues')
            ->setActionData([Proxy::TYPE => 'cloudflare'])->callMountedAction()->assertHasNoActionErrors();
        $this->assertNotNull($warning->refresh()->resolved_at);
        $this->get('/admin')->assertOk()->assertDontSee('Requests come through Cloudflare');
    }

    /**
     * Package 16: no request at all is no fault (Kasmin is used seldom); requests directly from outside and none through
     * Cloudflare are – the site may no longer be behind it. Both: only a quiet hint in the system status.
     */
    public function test_cloudflare_chosen_with_requests_directly_but_none_through_it_is_reported(): void
    {
        $this->administrator();
        $cache = $this->useCacheFile();
        $this->travelTo('2027-03-01 10:00');
        $this->storeCloudflareList();
        $this->proxy('cloudflare');
        Settings::set(Proxy::CHANGED_AT, now()->toIso8601String());
        $monitor = app(ProxyMonitor::class);
        $open = fn () => SystemNotification::query()->where('key', ProxyMonitor::DIRECT)->whereNull('resolved_at')->count();

        // A day without any request: no warning.
        $this->travel(25)->hours();
        $monitor->checkDirect();
        $this->assertSame(0, $open());

        // Not "directly from outside": the server itself and its networks, the cron job and the hooks (also from outside).
        foreach (['127.0.0.1', '10.0.0.5', '172.18.0.3', '192.168.1.20', '::1', 'fd00::5'] as $local) {
            $this->probe($local, []);
        }
        $this->flushHeaders()->withServerVariables(['REMOTE_ADDR' => '192.0.2.80', 'SERVER_ADDR' => '192.0.2.80'])->get('http://localhost/proxy-probe')->assertOk();
        $this->flushHeaders()->withServerVariables(['REMOTE_ADDR' => '192.0.2.44'])->get('http://localhost/system/cron');
        $this->flushHeaders()->withServerVariables(['REMOTE_ADDR' => '192.0.2.44'])->post('http://localhost/system/hooks/update');
        $this->assertFileDoesNotExist($cache.'.direct');
        // The cron job through Cloudflare does not count as a request through it either.
        $this->flushHeaders()->withServerVariables(['REMOTE_ADDR' => self::CLOUDFLARE])->withHeaders(['CF-Connecting-IP' => self::VISITOR])->get('http://localhost/system/cron');
        $this->assertFileDoesNotExist($cache.'.cloudflare');

        // A request from outside past Cloudflare is noted in a file (no database); the night warns.
        $this->probe('192.0.2.44', ['CF-Connecting-IP' => self::VISITOR]);
        $this->assertFileExists($cache.'.direct');
        $this->assertFileDoesNotExist($cache.'.cloudflare', 'the header from anybody else does not count');
        $this->assertNotNull(Proxy::directSeenAt());
        $monitor->nightly();
        $warning = SystemNotification::query()->where('key', ProxyMonitor::DIRECT)->whereNull('resolved_at')->sole();
        $this->assertSame(['warning', 'proxy_settings'], [$warning->level, $warning->action]);
        $this->assertStringContainsString('Requests come directly instead of through Cloudflare – is the website no longer behind Cloudflare?', $warning->text('message', 'en'));
        $this->assertStringContainsString('liegt die Website nicht mehr hinter Cloudflare?', $warning->text('message', 'de'));
        $this->assertStringContainsString('#proxy', (string) $warning->url);
        $this->assertSame(ProxyMonitor::docsUrl(), $warning->second_url);
        $this->assertSame(1, ProxyMonitor::open()->count(), 'on the yellow band of the pages');

        // A request through Cloudflare settles it; requests both ways are only a quiet hint in the system status.
        $this->probe(self::CLOUDFLARE, ['CF-Connecting-IP' => self::VISITOR]);
        $this->assertFileExists($cache.'.cloudflare');
        $monitor->checkDirect();
        $this->assertNotNull($warning->refresh()->resolved_at);
        $hint = collect(ProxyMonitor::checks())->firstWhere('key', 'proxy_past_cloudflare');
        $this->assertSame('info', $hint['status'] ?? null);
        $this->assertSame(0, $open(), 'no notification for the hint');

        // Two days later without a request: neither a warning nor the hint.
        $this->travel(2)->days();
        $monitor->checkDirect();
        $this->assertSame(0, $open());
        $this->assertNull(collect(ProxyMonitor::checks())->firstWhere('key', 'proxy_past_cloudflare'));

        // Behind a proxy of KASMIN_TRUSTED_PROXIES the address it saw counts.
        config(['kasmin.trusted_proxies' => '10.0.0.9']);
        $this->travel(2)->hours();
        $this->probe('10.0.0.9', ['X-Forwarded-For' => '192.0.2.50']);
        $this->assertTrue(Proxy::directSeenAt()->gt(now()->subMinute())); // assertNotNull above: PHPStan takes the call as the same value
        unlink($cache.'.direct');
        $this->probe('10.0.0.9', ['X-Forwarded-For' => '10.0.0.2']);
        $this->probe('10.0.0.9', []);
        $this->assertFileDoesNotExist($cache.'.direct', 'a local address behind the own proxy, or none at all');

        // Another kind of proxy: nothing is noted, an open warning resolves on saving.
        $monitor->checkDirect();
        $this->proxy('nginx', '10.0.0.5');
        $this->probe('192.0.2.44', []);
        $this->assertFileDoesNotExist($cache.'.direct');
    }

    /**
     * Review of package 16: robots that scan the internet call the address of the server and name that address as the host – no
     * sign that the website is no longer behind Cloudflare. Only a request for the host of the installation counts as direct; the
     * server itself also in the notation mapped to IPv6.
     */
    public function test_review_p16_only_requests_for_the_host_of_the_installation_count_as_direct(): void
    {
        $this->administrator();
        $cache = $this->useCacheFile();
        $this->travelTo('2027-03-01 10:00');
        $this->storeCloudflareList();
        $this->proxy('cloudflare');
        config(['app.url' => 'https://camp.example.org', 'kasmin.app_url' => 'https://camp.example.org']);
        $from = fn (string $address, string $url, array $server = [], array $headers = []) => $this->flushHeaders()
            ->withServerVariables(['REMOTE_ADDR' => $address, ...$server])->withHeaders($headers)->get($url)->assertOk();

        // A scanner: the address of the server (or another name) as the host.
        $from('192.0.2.44', 'http://198.51.100.7/proxy-probe');
        $from('192.0.2.45', 'http://other.example.net/proxy-probe');
        $this->assertFileDoesNotExist($cache.'.direct');
        $this->travel(25)->hours();
        app(ProxyMonitor::class)->checkDirect();
        $this->assertSame(0, SystemNotification::query()->where('key', ProxyMonitor::DIRECT)->count(), 'no warning for scanners');

        // The server itself, its address mapped to IPv6.
        $from('192.0.2.80', 'https://camp.example.org/proxy-probe', ['SERVER_ADDR' => '::ffff:192.0.2.80']);
        $from('::ffff:192.0.2.80', 'https://camp.example.org/proxy-probe', ['SERVER_ADDR' => '192.0.2.80']);
        $this->assertFileDoesNotExist($cache.'.direct');

        // Kasmin's own check of its address (WebProtection), back from another address of a webhoster: not directly from outside.
        $from('192.0.2.81', 'https://camp.example.org/proxy-probe', [], ['User-Agent' => Proxy::SELF_CHECK]);
        $this->assertFileDoesNotExist($cache.'.direct');

        // A browser past Cloudflare names the host of the website (any case, a port, a dot at the end).
        $from('192.0.2.44', 'https://Camp.Example.org.:8443/proxy-probe');
        $this->assertFileExists($cache.'.direct');

        // Behind a proxy of KASMIN_TRUSTED_PROXIES that sets its own host: the forwarded host counts.
        unlink($cache.'.direct');
        config(['kasmin.trusted_proxies' => '10.0.0.9']);
        $from('10.0.0.9', 'http://app:8000/proxy-probe', [], ['X-Forwarded-For' => '192.0.2.50']);
        $this->assertFileDoesNotExist($cache.'.direct');
        $from('10.0.0.9', 'http://app:8000/proxy-probe', [], ['X-Forwarded-For' => '192.0.2.50', 'X-Forwarded-Host' => 'camp.example.org']);
        $this->assertFileExists($cache.'.direct');
    }

    public function test_the_update_resolves_the_old_warning_about_no_request_through_cloudflare(): void
    {
        $this->administrator();
        DB::table('system_notifications')->insert(['key' => ProxyMonitor::UNUSED, 'level' => 'warning', 'title' => '{"de":"x","en":"No request through Cloudflare"}',
            'message' => '{"de":"x","en":"x"}', 'url' => 'http://localhost/admin/settings/global#proxy', 'created_at' => now(), 'updated_at' => now()]);
        (require database_path('migrations/2028_02_20_000100_name_the_goal_of_system_notifications.php'))->up(); // @phpstan-ignore method.nonObject
        $this->assertNotNull(SystemNotification::query()->where('key', ProxyMonitor::UNUSED)->sole()->resolved_at);
    }

    public function test_the_login_of_an_administrator_through_cloudflare_is_checked_at_once(): void
    {
        $admin = $this->administrator();
        $this->storeCloudflareList();
        ['token' => $token] = app(LoginLinks::class)->issue($admin);
        $this->withServerVariables(['REMOTE_ADDR' => self::CLOUDFLARE])->post('/login/link/'.$token)->assertRedirect('/admin');
        $this->assertSame(1, SystemNotification::query()->where('key', ProxyMonitor::UNSET)->whereNull('resolved_at')->count());

        // With Cloudflare chosen the login counts as a request through Cloudflare.
        auth()->logout();
        $this->proxy('cloudflare');
        app(ProxyMonitor::class)->saved(['enabled' => false, 'type' => null, 'addresses' => '']);
        ['token' => $token] = app(LoginLinks::class)->issue($admin);
        $this->withServerVariables(['REMOTE_ADDR' => self::CLOUDFLARE])->withHeaders(['CF-Connecting-IP' => self::VISITOR])->post('/login/link/'.$token)->assertRedirect('/admin');
        $this->assertNotNull(Settings::get(Proxy::SEEN_AT));
        $this->assertStringContainsString(self::VISITOR, (string) DB::table('outgoing_mails')->latest('id')->value('html'), 'the notice of the login has the address of the visitor');
        $this->assertSame(0, SystemNotification::query()->where('key', ProxyMonitor::UNSET)->whereNull('resolved_at')->count());
    }

    public function test_the_settings_page_checks_the_addresses_logs_the_change_and_fetches_the_list_for_cloudflare(): void
    {
        $this->actingAs($this->administrator())->withSession(['two_factor_passed' => true]);
        // N5: a switch with values – switching on opens the dialog with the kind of proxy and its addresses.
        $page = Livewire::test(GlobalSettingsPage::class)->assertSchemaStateSet([Proxy::ENABLED => false])->assertFormFieldDoesNotExist(Proxy::TYPE)
            ->set('data.'.Proxy::ENABLED, true)->assertActionMounted('switchValues')
            ->setActionData([Proxy::TYPE => 'nginx'])
            ->setActionData([Proxy::ADDRESSES => '127.0.0.1, 0.0.0.0/0, example.org'])->callMountedAction()->assertHasActionErrors([Proxy::ADDRESSES])
            ->setActionData([Proxy::ADDRESSES => ''])->callMountedAction()->assertHasActionErrors([Proxy::ADDRESSES => 'required']);
        $this->assertFalse(Settings::bool(Proxy::ENABLED));
        $page->setActionData([Proxy::ADDRESSES => " 127.0.0.1 ,172.18.0.0/16\n::1 "])->callMountedAction()->assertHasNoActionErrors()->assertSee('nginx · 127.0.0.1, 172.18.0.0/16, ::1');
        Settings::flush();
        $this->assertSame(['1', 'nginx', '127.0.0.1, 172.18.0.0/16, ::1'], [Settings::get(Proxy::ENABLED), Settings::get(Proxy::TYPE), Settings::get(Proxy::ADDRESSES)]);
        $entry = AuditEvent::query()->where('action', 'settings.proxy_changed')->sole();
        $this->assertEquals(['before' => ['enabled' => false, 'type' => null, 'addresses' => ''], 'after' => ['enabled' => true, 'type' => 'nginx', 'addresses' => '127.0.0.1, 172.18.0.0/16, ::1']], $entry->changes);
        $this->assertSame('system', $entry->category);

        // Cloudflare ("change" while on): no field for addresses; the list is fetched at once.
        $this->cloudflareAnswers(self::ANSWER);
        Livewire::test(GlobalSettingsPage::class)->mountAction('switchValues', ['key' => Proxy::ENABLED])->setActionData([Proxy::TYPE => 'cloudflare'])
            ->callMountedAction()->assertHasNoActionErrors()->assertNotified(__('proxy.fetched', ['count' => 3]));
        Http::assertSentCount(1);
        $this->assertSame(2, AuditEvent::query()->where('action', 'settings.proxy_changed')->count());
        $this->assertSame(self::VISITOR, $this->probe(self::CLOUDFLARE, ['CF-Connecting-IP' => self::VISITOR])['ip']);

        // Saving the rest of the page: no entry, no request.
        Livewire::test(GlobalSettingsPage::class)->call('save')->assertHasNoFormErrors();
        $this->assertSame(2, AuditEvent::query()->where('action', 'settings.proxy_changed')->count());
        Http::assertSentCount(1);

        // A failed fetch says so.
        Settings::set(CloudflareIps::AT, now()->subDays(2)->toIso8601String());
        $this->cloudflareAnswers('', 502);
        Livewire::test(GlobalSettingsPage::class)->set('data.'.Proxy::ENABLED, false)->assertActionMounted('confirmSwitch')->callMountedAction()
            ->set('data.'.Proxy::ENABLED, true)->setActionData([Proxy::TYPE => 'cloudflare'])->callMountedAction()->assertHasNoActionErrors()
            ->assertNotified(__('proxy.fetch_failed', ['error' => 'HTTP 502']));
    }

    public function test_the_addresses_of_the_setting_and_of_the_environment_are_checked(): void
    {
        $this->assertSame(['valid' => ['127.0.0.1', '10.0.0.0/8', 'fd00::/16'], 'invalid' => ['10.0.0.0/7', 'fd00::/15', 'x', '1.2.3.4/33']],
            Proxy::parse('127.0.0.1 10.0.0.0/8; fd00::/16, 10.0.0.0/7 fd00::/15 x 1.2.3.4/33'));
        $this->assertSame(['valid' => ['0.0.0.0/0', 'PRIVATE_SUBNETS'], 'invalid' => ['*']], Proxy::parse('0.0.0.0/0, private_subnets, *', strict: false));
    }
}
