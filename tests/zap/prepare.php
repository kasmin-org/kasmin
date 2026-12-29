<?php

use App\Models\Event;
use App\Models\PublicForm;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Application;

// Used by the CI job "dast" (php tests/zap/prepare.php in the folder of Kasmin, see scan.sh): the demo data has no public
// pages, so one event gets a public page and public forms. Prints the paths the scanner starts from, one per line.
require __DIR__.'/../../vendor/autoload.php';
/** @var Application $app */
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$event = Event::query()->where('status', 'open')->oldest('starts_at')->firstOrFail();
$event->forceFill(['public_page' => true])->save();
$role = $event->roles()->where('registered_by', '!=', 'admin')->orderBy('id')->first();
$forms = [
    ['slug' => 'zap-interest', 'kind' => 'newsletter', 'title' => 'Newsletter'],
    ['slug' => 'zap-team', 'kind' => 'application', 'title' => 'Join the team'],
];
if ($role !== null) {
    $forms[] = ['slug' => 'zap-event', 'kind' => 'event', 'title' => 'Registration', 'event_id' => $event->id, 'role_key' => $role->role_key];
}
$signUp = PublicForm::query()->where('kind', 'signup')->firstOrFail();
$signUp->update(['active' => true]);
$paths = ['/login', '/f/'.$signUp->slug, '/up', '/docs/api', '/events/'.$event->public_id, '/events/'.$event->public_id.'?embed=1', '/api/v1/public/events'];
foreach ($forms as $form) {
    PublicForm::query()->updateOrCreate(['slug' => $form['slug']], $form + ['active' => true]);
    $paths[] = '/f/'.$form['slug'];
}
echo implode("\n", $paths)."\n";
