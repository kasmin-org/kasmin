<?php

namespace Tests\Unit\Install;

use App\Support\Install\InstallSessionHandler;
use Illuminate\Filesystem\Filesystem;
use Tests\TestCase;

/** Two requests of one browser at the same time: neither undoes what the other one has changed. */
class InstallSessionHandlerTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir().'/kasmin-sessions-'.bin2hex(random_bytes(6));
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        (new Filesystem)->deleteDirectory($this->dir);
        parent::tearDown();
    }

    private function browser(): InstallSessionHandler
    {
        return new InstallSessionHandler(new Filesystem, $this->dir, 60);
    }

    /** @return array<array-key, mixed> */
    private function written(): array
    {
        $values = json_decode((string) file_get_contents($this->dir.'/id'), true);

        return is_array($values) ? $values : [];
    }

    public function test_a_long_request_writes_only_what_it_has_changed(): void
    {
        $start = ['a' => 1, 'gone' => 1, 'install_wizard' => ['done' => [4, 5], 'data' => ['admin_email' => 'typo@example.org']], 'install_mail' => ['said' => null, 'codes' => []]];
        $this->browser()->write('id', (string) json_encode($start));

        $page = $this->browser(); // GET: only shows something
        $page->read('id');
        $long = $this->browser(); // sends the code
        $long->read('id');
        $step5 = $this->browser();
        $step5->read('id');
        $step5->write('id', (string) json_encode(['install_wizard' => ['done' => [4, 5], 'data' => ['admin_email' => 'right@example.org']]] + array_diff_key($start, ['gone' => 1])));

        $this->assertSame('right@example.org', data_get($long->current('id'), 'install_wizard.data.admin_email'), 'looking does not count as knowing');
        $long->write('id', (string) json_encode(['install_mail' => ['said' => 'sent', 'codes' => ['x']]] + $start));
        $page->write('id', (string) json_encode(['_previous' => 'url'] + $start));

        $this->assertEquals(['a' => 1, 'install_wizard' => ['done' => [4, 5], 'data' => ['admin_email' => 'right@example.org']], 'install_mail' => ['said' => 'sent', 'codes' => ['x']], '_previous' => 'url'], $this->written());

        // Written twice by one request: the second time what has changed since the first.
        $long->write('id', (string) json_encode(['install_mail' => ['said' => null, 'codes' => ['x']]] + $start));
        $this->assertEquals([null, 'right@example.org', 'url'], [data_get($this->written(), 'install_mail.said'), data_get($this->written(), 'install_wizard.data.admin_email'), data_get($this->written(), '_previous')]);
    }

    public function test_a_new_id_gets_everything_and_an_ended_session_does_not_come_back(): void
    {
        $handler = $this->browser();
        $handler->write('old', '{"a":1}');
        $handler->write('id', '{"a":1,"b":2}'); // the ID was renewed
        $this->assertSame(['a' => 1, 'b' => 2], $this->written());

        touch($this->dir.'/id', time() - 7200);
        $late = $this->browser();
        $this->assertSame('', $late->read('id'));
        $late->write('id', '{"c":3}');
        $this->assertSame(['c' => 3], $this->written());
    }
}
