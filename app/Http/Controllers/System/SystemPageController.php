<?php

namespace App\Http\Controllers\System;

use App\Http\Controllers\Controller;
use App\Models\Person;
use App\Support\Audit\Audit;
use App\Support\Auth\Permissions;
use App\Support\Backup\Backups;
use App\Support\System\DatabaseEngine;
use App\Support\System\Disclaimer;
use App\Support\System\SystemNotifications;
use Filament\Notifications\Notification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Actions of the system status page for administrators: converting tables to InnoDB (R26) and confirming the
 * disclaimer (N4) when the installation did not do it (an installation in a container or by a script).
 */
class SystemPageController extends Controller
{
    /** Converts every table that is not InnoDB, after a backup. */
    public function convertTables(DatabaseEngine $engine, Backups $backups): RedirectResponse
    {
        abort_unless(Permissions::administrator(), 403);
        $tables = $engine->tablesNotInnoDb();
        if ($tables === null || $tables === []) {
            Notification::make()->title(__('system.engine.nothing'))->success()->send();

            return back();
        }
        $backup = $backups->daily();
        $done = $engine->convert();
        Audit::record('system.tables_converted', null, null, ['tables' => $done, 'backup' => $backup]);
        app(SystemNotifications::class)->resolve('database_engine');
        Notification::make()->title(__('system.engine.converted', ['count' => count($done), 'backup' => $backup]))->success()->send();

        return back();
    }

    public function acceptDisclaimer(Request $request, Disclaimer $disclaimer): RedirectResponse
    {
        abort_unless(Permissions::administrator(), 403);
        $request->validate(['disclaimer' => ['accepted']], ['disclaimer.accepted' => __('install.disclaimer_required')]);
        /** @var Person $person */
        $person = $request->user();
        $disclaimer->accept('admin', $person->fullName().' <'.$person->loginEmail().'>');
        Notification::make()->title(__('system.disclaimer.confirmed'))->success()->send();

        return back();
    }
}
