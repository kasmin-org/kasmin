<?php

namespace App\Support\Auth;

use App\Models\Person;
use App\Support\Language;
use App\Support\LocalTime;
use App\Support\Mail\Composer;
use App\Support\System\SystemNotifications;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Every login of a person with an administrative role is reported to all administrators by mail (LG02), with or without the
 * second factor (config kasmin.second_factor, off by default). It cannot be switched off.
 */
class AdminLoginNotice
{
    public function __construct(private readonly SystemNotifications $notifications, private readonly Composer $composer) {}

    public function send(Person $person, Request $request, string $method): int
    {
        if (! $person->isAdministrative()) {
            return 0;
        }
        $sent = 0;
        foreach ($this->notifications->administrators() as $admin) {
            $locale = Language::current();
            $rows = [
                'who' => $person->fullName().' ('.$person->loginEmail().')',
                'when' => LocalTime::now()->settings(['locale' => $locale])->isoFormat('LLLL').' ('.LocalTime::timezone().')',
                'method' => __('auth_link.methods.'.$method, [], $locale),
                'ip' => (string) $request->ip(),
                'browser' => Str::limit((string) $request->userAgent(), 200),
            ];
            $html = '<p>'.e(__('auth_link.notice_intro', [], $locale)).'</p><ul>';
            foreach ($rows as $key => $value) {
                $html .= '<li>'.e(__('auth_link.notice_'.$key, [], $locale)).': <strong>'.e($value).'</strong></li>';
            }
            $html .= '</ul><p>'.e(__('auth_link.notice_hint', [], $locale)).'</p>';
            $this->composer->queueRaw((string) $admin->loginEmail(), $admin->fullName(), __('auth_link.notice_subject', ['name' => $person->fullName()], $locale), $html, $locale, 'notification', $admin->id);
            $sent++;
        }

        return $sent;
    }
}
