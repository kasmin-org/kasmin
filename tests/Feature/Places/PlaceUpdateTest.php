<?php

namespace Tests\Feature\Places;

use App\Support\Places\PlaceFile;
use App\Support\Places\Places;
use App\Support\Places\PlaceSource;
use App\Support\Places\PlaceUpdate;
use App\Support\Settings;
use App\Support\System\CronTasks;
use App\Support\System\SystemStatus;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;
use ZipArchive;

/** The lists of postal codes are renewed from their sources: only a plausible file is taken, and a failure changes nothing. */
class PlaceUpdateTest extends TestCase
{
    use RefreshDatabase;

    private string $folder;

    protected function setUp(): void
    {
        parent::setUp();
        app()->setLocale('en');
        $this->travelTo(Carbon::parse('2027-03-10 10:00:00'));
        PlaceFile::$folder = $this->folder = sys_get_temp_dir().'/kasmin-places-'.getmypid();
        Settings::set('installed_at', now()->toIso8601String());
        Http::preventStrayRequests();
    }

    protected function tearDown(): void
    {
        (new Filesystem)->deleteDirectory($this->folder);
        PlaceFile::$folder = null;
        parent::tearDown();
    }

    /** @return list<array{string, string}> postal code and place of the list that comes with Kasmin */
    private static function shipped(string $country): array
    {
        $rows = [];
        foreach (array_slice(explode("\n", trim((string) file_get_contents(PlaceFile::shipped($country)))), 1) as $line) {
            [$code, $place] = explode("\t", $line);
            $rows[] = [$code, $place];
        }

        return $rows;
    }

    /** @param  list<array{string, string}>  $more */
    private static function austria(array $more = [], ?int $only = null): string
    {
        $rows = array_map(fn (array $r): array => ['plz' => (int) $r[0], 'ort' => $r[1], 'gueltigbis' => null, 'adressierbar' => 'Ja'], [...array_slice(self::shipped('AT'), 0, $only), ...$more]);

        return (string) json_encode(['data' => $rows, 'version' => ['published' => '2027-03-09T11:04:00+01:00']]);
    }

    private function switzerland(): string
    {
        @mkdir($this->folder, 0775, true);
        $csv = "\u{FEFF}Ortschaftsname;PLZ4;Zusatzziffer;Kantonskürzel\r\n";
        foreach (['CH' => 'ZH', 'LI' => ''] as $country => $canton) {
            foreach (self::shipped($country) as [$code, $place]) {
                $csv .= $place.';'.$code.';00;'.$canton."\r\n";
            }
        }
        $zip = new ZipArchive;
        $zip->open($this->folder.'/test.zip', ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('AMTOVZ/AMTOVZ.csv', $csv."Newtown;8999;00;ZH\r\n");
        $zip->close();

        return (string) file_get_contents($this->folder.'/test.zip');
    }

    private function refresh(string $key): bool
    {
        return PlaceUpdate::refresh(PlaceSource::all()[$key]);
    }

    public function test_a_newer_list_replaces_the_one_that_came_with_kasmin(): void
    {
        Http::fake(['data.rtr.at/*' => Http::response(self::austria([['3499', 'Neudorf'], ['3499', 'Neudorf']])), 'data.geo.admin.ch/*' => Http::response($this->switzerland(), 200, ['ETag' => '"abc"', 'Last-Modified' => 'Mon, 01 Mar 2027 03:13:52 GMT'])]);
        $this->assertTrue($this->refresh('AT'));
        $this->assertSame([['postal_code' => '3499', 'city' => 'Neudorf']], Places::ofCode('AT', '3499'));
        $this->assertSame('2027-03-09', PlaceFile::about((string) PlaceFile::current('AT'))['date'] ?? null);
        $this->assertTrue($this->refresh('CH'));
        $this->assertSame('Newtown', Places::ofCode('CH', '8999')[0]['city'] ?? null);
        $this->assertSame('Vaduz', Places::ofCode('LI', '9490')[0]['city'] ?? null);
        $this->assertSame(['country' => 'CH', 'date' => '2027-03-01', 'entries' => count(self::shipped('CH')) + 1, 'etag' => '"abc"'], PlaceFile::about((string) PlaceFile::current('CH')));
        // Nothing of the installation is in the request, and the next one asks whether anything changed.
        Http::assertSent(fn (Request $r): bool => $r->url() === PlaceSource::all()['CH']->url && $r->header('User-Agent') === ['Kasmin'] && $r->body() === '');
        $this->refresh('CH');
        Http::assertSent(fn (Request $r): bool => $r->header('If-None-Match') === ['"abc"']);
        $this->assertSame([], glob($this->folder.'/*.download'));
    }

    public function test_the_list_of_germany_is_made_of_the_streets(): void
    {
        $csv = "Name,PostalCode,Locality,RegionalKey,Borough,Suburb\n";
        foreach (self::shipped('DE') as [$code, $place]) {
            $csv .= '"Street ""1""",'.$code.',"'.$place."\",1,,\n";
        }
        Http::fake(['raw.githubusercontent.com/*' => Http::response($csv."A,24376,Rabel,1,,\n")]);
        $this->assertTrue($this->refresh('DE'));
        $this->assertSame('Rabel', Places::ofCode('DE', '24376')[0]['city'], 'the one with the most streets first');
        $this->assertSame('2027-03-10', PlaceFile::about((string) PlaceFile::current('DE'))['date'] ?? null);
    }

    public function test_an_unchanged_source_and_a_failure_keep_the_list(): void
    {
        $bad = array_fill(0, 100, ['12', "<script>\n"]);
        Http::fake(['data.rtr.at/*' => Http::sequence()
            ->push('', 304)->push('Not found', 404)->push('<html>')->push(self::austria(only: 1000))->push(self::austria($bad))
            ->push('{"data":[{"code":1}]}')->pushFailedConnection('Connection refused'),
            'data.geo.admin.ch/*' => Http::response('no zip')]);
        $this->assertTrue($this->refresh('AT'));
        $this->assertNull(PlaceUpdate::state(PlaceSource::all()['AT'])['error']);
        foreach (['HTTP 404', 'Unexpected format', 'Unexpected number of places: AT 1000', 'Unexpected values', 'Unexpected format', 'Connection refused'] as $error) {
            $this->assertFalse($this->refresh('AT'));
            $this->assertStringContainsString($error, (string) PlaceUpdate::state(PlaceSource::all()['AT'])['error']);
        }
        $this->assertFalse($this->refresh('CH'));
        $this->assertSame(PlaceFile::shipped('AT'), PlaceFile::current('AT'));
        $this->assertSame([], array_diff((array) glob($this->folder.'/*'), [$this->folder.'/test.zip']), 'nothing is left behind');
        $this->assertSame('Klosterneuburg', Places::ofCode('AT', '3400')[0]['city']);
    }

    public function test_the_cron_job_asks_each_source_every_30_days_and_after_a_failure_a_day_later(): void
    {
        $due = CronTasks::find('kasmin:places:update')->due ?? null;
        $this->assertNotNull($due);
        $next = fn (): ?string => PlaceUpdate::due()->key ?? null;
        Http::fake(['data.rtr.at/*' => Http::sequence()->push('', 500)->whenEmpty(Http::response('', 304)), '*' => Http::response('', 304)]);
        $this->assertTrue($due());
        $this->assertFalse($due(), 'once an hour');
        for ($i = 0; $i < 4; $i++) {
            $this->assertSame(0, Artisan::call('kasmin:places:update'));
        }
        Http::assertSentCount(3);
        $this->assertNull($next());
        $this->travel(25)->hours();
        $this->assertSame('AT', $next());
        Artisan::call('kasmin:places:update');
        $this->assertNull($next());
        $this->travel(30)->days();
        $this->assertNotNull($next());
        Settings::set(Places::SETTING, '0');
        $this->assertNull($next());
        $this->assertFalse($due());
    }

    public function test_the_system_status_says_how_old_the_lists_are_and_what_failed(): void
    {
        /** @return array<string, string> */
        $check = fn (): array => array_map(fn (mixed $value): string => is_string($value) ? $value : '', collect(app(SystemStatus::class)->checks())->firstWhere('key', 'places') ?? []);
        Http::fake(['data.rtr.at/*' => Http::response('', 503), '*' => Http::response('', 304)]);
        $this->assertSame('ok', $check()['status']);
        $this->assertStringContainsString('Austria: as of', $check()['detail']);
        $this->assertStringContainsString('© OpenStreetMap contributors', $check()['detail']);
        $this->refresh('AT');
        $this->assertSame('ok', $check()['status'], 'one failure is no warning');
        $this->assertStringContainsString('HTTP 503', $check()['detail']);
        $this->travel(PlaceUpdate::STALE_DAYS + 1)->days();
        $this->assertSame('warning', $check()['status']);
        Settings::set(Places::SETTING, '0');
        $this->assertSame([], $check());
    }

    public function test_the_installation_loads_the_small_lists_and_never_waits_for_a_server_that_reaches_nothing(): void
    {
        PlaceUpdate::$atInstallation = true;
        Http::fake(['data.rtr.at/*' => Http::sequence()->pushFailedConnection()->push('', 304), 'data.geo.admin.ch/*' => Http::response('', 304)]);
        PlaceUpdate::install();
        Http::assertSentCount(1);
        PlaceUpdate::install();
        Http::assertSentCount(3); // Austria and Switzerland; Germany comes with the cron job
        $this->assertSame('DE', PlaceUpdate::due()?->key);
        Settings::set(Places::SETTING, '0');
        PlaceUpdate::install();
        Http::assertSentCount(3);
    }
}
