<?php

namespace App\Http\Controllers\Api;

use App\Models\Event;
use App\Models\EventDocument;
use App\Support\Api\ApiContext;
use App\Support\Audit\Audit;
use App\Support\Files\StoredFiles;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

/**
 * The documents of an event – a section of the event form. Scopes: events:read, events:write.
 * (The list of costs is gone since 0.33: the costs of an event come from the bookings that name it.)
 */
class EventPartsController extends ApiController
{
    /** The documents of an event, e.g. the packing list, with who may see them (participants or public). */
    public function documents(string $event): JsonResponse
    {
        $this->scope('events:read');

        return $this->documentList($this->event($event));
    }

    /**
     * Adds a document. Send it as multipart/form-data with title, visibility (participants – the default – or
     * public) and file: PDF, JPEG or PNG, at most 10 MB, as in the event form.
     */
    public function storeDocument(Request $request, string $event): JsonResponse
    {
        $this->scope('events:write');
        $model = $this->event($event);
        $data = $request->validate([
            'title' => ['required', 'string', 'max:150'], 'visibility' => ['sometimes', Rule::in(['participants', 'public'])],
            'file' => ['required', 'file', 'max:10240', 'mimetypes:application/pdf,image/jpeg,image/png'],
        ]);
        $path = $request->file('file')?->store(EventDocument::DIRECTORY, 'local');
        abort_if(! is_string($path), 422, 'The file could not be stored.');
        $model->documents()->create(['title' => $data['title'], 'visibility' => $data['visibility'] ?? 'participants', 'path' => $path, 'sort' => (int) $model->documents()->max('sort') + 1]);

        return $this->documentList($model, 201);
    }

    /** The file of a document. */
    public function downloadDocument(int $document): Response
    {
        $this->scope('events:read');
        $model = EventDocument::query()->findOrFail($document);
        $this->eventOf($model->event_id);
        abort_unless(StoredFiles::usable($model->path, EventDocument::DIRECTORY), 404);
        $name = str($model->title)->ascii()->replaceMatches('/[^A-Za-z0-9_.-]+/', '-')->trim('-').'.'.pathinfo($model->path, PATHINFO_EXTENSION);
        // 15B (package 12c): every download over REST and MCP is in the audit log – over MCP the file goes to the AI provider.
        Audit::record('event.document_downloaded', $model, null, ['event_id' => $model->event_id, 'title' => $model->title, 'channel' => ApiContext::viaMcp() ? 'mcp' : 'api']);

        return Storage::disk('local')->download($model->path, $name, ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    /** Removes a document; its file is deleted unless a copy of the event still uses it. */
    public function destroyDocument(int $document): JsonResponse
    {
        $this->scope('events:write');
        $model = EventDocument::query()->findOrFail($document);
        $event = $this->eventOf($model->event_id);
        $model->delete();

        return $this->documentList($event);
    }

    /** Events only: parts of event templates are changed in the admin interface. */
    private function eventOf(int $id): Event
    {
        return Event::query()->findOrFail($id);
    }

    private function documentList(Event $event, int $status = 200): JsonResponse
    {
        return response()->json(['data' => $event->documents()->get()->map(fn (EventDocument $d) => [
            'id' => $d->id, 'title' => $d->title, 'visibility' => $d->visibility, 'type' => pathinfo($d->path, PATHINFO_EXTENSION), 'download' => url('/api/v1/event-documents/'.$d->id.'/download'),
        ])->values()], $status);
    }
}
