<?php

namespace Tests\Feature\Schema;

use App\Support\Install\Installer;
use App\Support\Schema\SchemaGuard;
use App\Support\Schema\SchemaStatus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Tests\TestCase;

/**
 * Decision 26B: a database that does not answer (connection refused, wrong password, a file that is missing) is no empty
 * database. SchemaGuard::status() tells the two apart: only a database that answers and is empty leads to the installer; one
 * that does not answer shows a page of its own with 503 – without a mail to the administrators.
 */
class DatabaseUnreachableTest extends TestCase
{
    /**
     * Uses the connection $name as the default one, with a fresh guard.
     *
     * @param  array<string, mixed>  $config
     */
    private function useConnection(string $name, array $config): SchemaGuard
    {
        config(['database.connections.'.$name => $config, 'database.default' => $name]);
        DB::purge($name);
        $this->app->forgetInstance(SchemaGuard::class);

        return $this->app->make(SchemaGuard::class);
    }

    private function refused(): SchemaGuard
    {
        // Nothing listens on port 1: the connection is refused at once.
        return $this->useConnection('refused', ['driver' => 'mysql', 'host' => '127.0.0.1', 'port' => '1', 'database' => 'kasmin', 'username' => 'kasmin', 'password' => 'wrong',
            'charset' => 'utf8mb4', 'collation' => 'utf8mb4_unicode_ci', 'prefix' => '', 'options' => []]);
    }

    public function test_the_guard_tells_a_database_that_does_not_answer_from_an_empty_one(): void
    {
        $this->assertSame(SchemaStatus::Unreachable, $this->refused()->status(fresh: true));
        $missing = $this->useConnection('missing', ['driver' => 'sqlite', 'database' => '/nonexistent-'.bin2hex(random_bytes(4)).'/kasmin.sqlite', 'prefix' => '']);
        $this->assertSame(SchemaStatus::Unreachable, $missing->status(fresh: true));
        $empty = $this->useConnection('empty', ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']);
        $this->assertSame(SchemaStatus::NotInstalled, $empty->status(fresh: true));
    }

    public function test_pages_and_the_api_answer_503_instead_of_the_installer(): void
    {
        Mail::fake();
        $this->refused();
        $this->get('/')->assertStatus(503)->assertHeader('Retry-After', '60')
            ->assertSee('Database currently not reachable')->assertSee('Datenbank gerade nicht erreichbar')->assertDontSee('/install')
            // Nothing about the connection: no host, port, user or error of the driver.
            ->assertDontSee('127.0.0.1')->assertDontSee('SQLSTATE')->assertDontSee('kasmin@');
        $this->get('/install')->assertStatus(503)->assertSee('Database currently not reachable');
        $this->get('/login')->assertStatus(503);
        $this->getJson('/api/v1/me')->assertStatus(503)->assertExactJson(['message' => 'Database currently not reachable']);
        Mail::assertNothingSent();
        Mail::assertNothingQueued();

        // An empty database that answers: the installer, as before.
        $this->useConnection('empty', ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']);
        $this->get('/')->assertRedirect('/install');
    }

    public function test_the_commands_never_install_into_a_database_that_does_not_answer(): void
    {
        $this->refused();
        $this->artisan('kasmin:upgrade', ['--no-backup' => true])->assertFailed(); // @phpstan-ignore method.nonObject
        $this->artisan('kasmin:container:setup')->assertFailed(); // @phpstan-ignore method.nonObject
        $installer = $this->app->make(Installer::class);
        $this->assertFalse($installer->databaseAnswers());
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage((string) __('system.schema.text.unreachable'));
        $installer->install('Camp', 'en', 'none', 'Ada Admin', 'ada@example.org');
    }
}
