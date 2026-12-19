<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Models\EventDocument;
use App\Models\Participation;
use App\Models\Person;
use App\Models\PublicForm;
use App\Support\Audit\Audit;
use App\Support\Auth\Permissions;
use App\Support\Files\StoredFiles;
use App\Support\Lists\EventLists;
use App\Support\People\Children;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Public page of an event, its image and its documents (EE01, EE07).
 */
class PublicEventController extends Controller
{
    public function show(string $publicId): View
    {
        $event = $this->event($publicId);

        return view('public.event', [
            'event' => $event, 'documents' => $event->documents()->where('visibility', 'public')->get(),
            'forms' => PublicForm::query()->where('event_id', $event->id)->where('active', true)->get()->filter(fn (PublicForm $f) => $f->state() === 'open'),
            // Registering a child: in the portal; who is not logged in signs up first (B16), or logs in while nobody can sign up.
            'registerChild' => ! Children::used() || ! $event->roles->contains('registered_by', 'guardian') ? null
                : (Auth::check() ? route('portal') : PublicForm::signUp()?->url() ?? route('login')),
        ]);
    }

    public function image(string $publicId): Response
    {
        $event = $this->event($publicId);
        // Only an image of the events (security review of the uploads, 12/2026): never another file of the private disk.
        abort_unless(StoredFiles::usable($event->image_path, Event::IMAGE_DIRECTORY), 404);

        return Storage::disk('local')->response((string) $event->image_path, null, ['Cache-Control' => 'public, max-age=3600']);
    }

    public function document(Request $request, EventDocument $document): Response
    {
        $event = $document->event;
        abort_if($event === null, 404);
        $public = $document->visibility === 'public' && $event->public_page && ! in_array($event->status, ['draft', 'archived'], true);
        $person = $request->user();
        abort_unless($public || ($person instanceof Person && self::mayRead($person, $event)), 404);
        abort_unless(StoredFiles::usable($document->path, EventDocument::DIRECTORY), 404);
        $name = str($document->title)->ascii()->replaceMatches('/[^A-Za-z0-9_.-]+/', '-')->trim('-').'.'.pathinfo($document->path, PATHINFO_EXTENSION);
        // 91B: whoever has the event in the administration downloads it as staff – logged as over REST and MCP (15B). Downloads
        // of the public page and of participants and their legal guardians in the portal are not logged (they get what is theirs).
        if ($person instanceof Person && Permissions::allowsEvent($person, $event->id)) {
            Audit::record('event.document_downloaded', $document, null, ['event_id' => $document->event_id, 'title' => $document->title, 'channel' => 'admin']);
        }

        return Storage::disk('local')->download($document->path, $name, ['Cache-Control' => 'private, no-store']);
    }

    /** Participants, their legal guardians, and the team. */
    private static function mayRead(Person $person, Event $event): bool
    {
        if (Permissions::allowsEvent($person, $event->id)) {
            return true;
        }
        $active = Participation::query()->where('event_id', $event->id)->whereIn('status', [...EventLists::STATUSES, 'offered']);

        return (clone $active)->where('person_id', $person->id)->exists()
            || (clone $active)->whereIn('person_id', $person->wards()->pluck('people.id'))->get()->contains(fn (Participation $p) => $p->visibleInPortal($person));
    }

    private function event(string $publicId): Event
    {
        return Event::query()->where('public_id', $publicId)->where('public_page', true)->whereNotIn('status', ['draft', 'archived'])->with('roles', 'prices')->firstOrFail();
    }
}
