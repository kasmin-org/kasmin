<?php

namespace App\Http\Controllers;

use App\Models\Person;
use App\Support\Auth\PortalPerson;
use App\Support\Mail\Notifier;
use App\Support\People\Children;
use App\Support\People\PortalFields;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Custom fields that the person may change in the portal (V8): its own under "My data", those of its children on their
 * pages. Kept apart from the other portal pages on purpose.
 */
class PortalFieldsController extends Controller
{
    public function __construct(private readonly PortalFields $fields) {}

    public function save(Request $request, string $person): RedirectResponse
    {
        $viewer = PortalPerson::for($request);
        abort_if($viewer === null, 403);
        $subject = $viewer->public_id === $person ? $viewer
            : (Children::used() ? $viewer->wards()->where('people.public_id', $person)->first() : null);
        abort_if(! $subject instanceof Person, 404);
        $values = $request->validate(['fields' => ['nullable', 'array', 'max:100']])['fields'] ?? [];

        $changed = $this->fields->save($subject, (array) $values, (array) $request->input('field_texts', []), (array) $request->input('fields_filled', []));
        if ($changed !== []) {
            app(Notifier::class)->event('profile_updates', __('portal.notify_profile', ['name' => $subject->fullName()]), url('/admin/people/'.$subject->id));
        }

        return back()->with('status', __('portal.saved'));
    }
}
