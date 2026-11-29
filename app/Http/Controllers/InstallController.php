<?php

namespace App\Http\Controllers;

use App\Support\Install\Defaults;
use App\Support\Install\Installer;
use App\Support\Install\Requirements;
use App\Support\System\DatabaseEngine;
use App\Support\System\Disclaimer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Web installer. Only reachable while the database is empty.
 */
class InstallController extends Controller
{
    public function __construct(private readonly Installer $installer, private readonly Requirements $requirements) {}

    public function show(Request $request): View|RedirectResponse
    {
        if ($this->installer->isInstalled()) {
            return redirect('/');
        }
        app()->setLocale($request->query('lang') === 'en' ? 'en' : 'de');

        return view('install.show', [
            'checks' => $this->requirements->check(),
            'passes' => $this->requirements->passes(),
            'innodb' => app(DatabaseEngine::class)->innoDbAvailable() !== false,
        ]);
    }

    public function store(Request $request): View|RedirectResponse
    {
        if ($this->installer->isInstalled()) {
            return redirect('/');
        }
        app()->setLocale($request->input('locale') === 'en' ? 'en' : 'de'); // messages in the chosen language
        $data = $request->validate([
            'locale' => ['required', 'in:de,en'],
            'defaults' => ['required', 'in:yes,de,en,none'],
            'template' => ['nullable', 'in:'.implode(',', Defaults::TEMPLATES)],
            'organisation' => ['required', 'string', 'max:200'],
            'admin_name' => ['required', 'string', 'max:200'],
            'admin_email' => ['required', 'email', 'max:254'],
            // N4: the disclaimer is confirmed before anything is installed.
            'disclaimer' => ['accepted'],
        ], ['disclaimer.accepted' => __('install.disclaimer_required')]);
        app()->setLocale($data['locale']);

        // R26: without InnoDB nothing is installed – with a message that says why.
        if (app(DatabaseEngine::class)->innoDbAvailable() === false) {
            return back()->withInput()->withErrors(['database' => __('install.innodb_missing')]);
        }
        if (! $this->requirements->passes()) {
            return back()->withErrors(['requirements' => __('install.requirements_failed')]);
        }

        $this->installer->install($data['organisation'], $data['locale'], $data['defaults'] === 'none' ? 'none' : $data['locale'], $data['admin_name'], $data['admin_email'], $data['template'] ?? 'camp');
        app(Disclaimer::class)->accept('web', $data['admin_name'].' <'.mb_strtolower($data['admin_email']).'>');

        return view('install.done', ['version' => config('kasmin.version')]);
    }
}
