<?php

// Used by the CI upgrade job: the database was made by a version before 0.66 (SchemaGuard::BASELINE). Every way refuses it with
// a message – the command, the start of a container, the pages, the API, the cron job – and nothing in it changes.

use Illuminate\Contracts\Console\Kernel as Console;
use Illuminate\Contracts\Http\Kernel as Http;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Vite;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\HtmlString;

require __DIR__.'/../vendor/autoload.php';
/** @var Application $app */
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Console::class)->bootstrap();
set_exception_handler(function (Throwable $e): never { // Laravel's own prints the error, but ends with status 0
    fwrite(STDERR, 'FAIL '.$e.PHP_EOL);
    exit(1);
});
// As an installation on web hosting: sessions and cache in the database, if Kasmin let them.
config(['session.driver' => 'database', 'cache.default' => 'database']);
$app->instance(Vite::class, new class extends Vite
{
    public function __invoke($entrypoints, $buildDirectory = null): HtmlString
    {
        return new HtmlString; // the pages without built assets
    }
});

/** @return array<string, string> table => its definition and the checksum of its rows */
$state = function (): array {
    $tables = [];
    foreach (DB::select('SHOW FULL TABLES WHERE Table_type = ?', ['BASE TABLE']) as $row) {
        $name = array_values((array) $row)[0];
        $table = is_string($name) ? $name : '';
        $tables[$table] = json_encode([DB::selectOne("SHOW CREATE TABLE `{$table}`"), DB::selectOne("CHECKSUM TABLE `{$table}`")], JSON_THROW_ON_ERROR);
    }

    return $tables;
};
$problems = [];
$check = function (string $what, bool $ok) use (&$problems): void {
    echo ($ok ? 'ok   ' : 'FAIL ').$what.PHP_EOL;
    if (! $ok) {
        $problems[] = $what;
    }
};
$says = fn (string $text): bool => str_contains($text, 'before 0.66') || str_contains($text, 'vor 0.66');

$before = $state();
$check('the database of the old version has its tables', count($before) > 50);
foreach (['kasmin:upgrade', 'kasmin:container:setup', 'schedule:run', 'migrate'] as $command) {
    try {
        $refused = Artisan::call($command) === 1 && $says(Artisan::output());
    } catch (RuntimeException $e) {
        $refused = $says($e->getMessage()); // before the command begins (AppServiceProvider)
    }
    $check($command.' refuses it with the message', $refused);
}
foreach (['/', '/login', '/admin', '/install', '/system/upgrade'] as $path) {
    $response = $app->make(Http::class)->handle(Request::create($path));
    $check($path.' shows the message (503)', $response->getStatusCode() === 503 && $says((string) $response->getContent()));
}
$check('the API answers 503', $app->make(Http::class)->handle(Request::create('/api/v1/public/events', server: ['HTTP_ACCEPT' => 'application/json']))->getStatusCode() === 503);
$after = $state();
$changed = array_keys(array_diff_assoc($after, $before) + array_diff_assoc($before, $after));
$check('nothing in the database changed'.($changed === [] ? '' : ': '.implode(', ', $changed)), $changed === []);
exit($problems === [] ? 0 : 1);
