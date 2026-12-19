<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Models\Person;
use App\Models\PrintJob;
use App\Support\Audit\Audit;
use App\Support\Auth\Permissions;
use App\Support\Lists\AttendanceList;
use App\Support\Lists\CampFolder;
use App\Support\Lists\CampFolderJobs;
use App\Support\Lists\EventLists;
use App\Support\Lists\ListExport;
use App\Support\Mail\Notifier;
use App\Support\Mail\PrintJobs;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/**
 * Downloads of event lists and the camp folder (also the one made in the background, 0.49); every export is logged (AD13, SF26).
 */
class EventListController extends Controller
{
    public function list(Request $request, Event $event, string $key, string $format): Response
    {
        $user = $request->user();
        abort_unless($user instanceof Person && EventLists::mayView($user, $key, $event->id), 403);
        abort_unless(in_array($format, ListExport::FORMATS, true) && EventLists::applies($key, $event), 404);
        $role = $request->string('role')->toString() ?: null;
        // Custom fields as further columns of the list of participants (V8), only those the user may see.
        $fields = array_values(array_map(fn ($id) => (string) $id, array_filter((array) $request->input('fields', []), fn ($id) => is_int($id) || is_string($id))));
        $list = $key === 'attendance' ? app(AttendanceList::class)->build($event, $role, self::attendance($request, Permissions::allows($user, 'people')))
            : app(EventLists::class)->build($event, $key, $role, $key === 'participants' ? $fields : []);
        Audit::record('list.exported', $event, null, EventLists::named($key, $list) + ['format' => $format, 'role' => $role, 'confidential' => $list->confidential]);

        return $this->file(app(ListExport::class)->render($list, $format, $event->title), $event->title.'-'.$list->title, $format);
    }

    /**
     * The choices of the attendance list (V12) from a request: columns, groups (one part each), members (who are not
     * registered), blank (empty rows). Groups and members only for who may see people.
     *
     * @return array{columns: list<string>, groups: list<int>, members: bool, blank: int}
     */
    public static function attendance(Request $request, bool $people): array
    {
        $list = fn (string $key) => array_values(array_filter(array_map(trim(...), is_array($request->input($key)) ? array_map(fn ($v) => is_scalar($v) ? (string) $v : '', (array) $request->input($key)) : explode(',', is_scalar($request->input($key)) ? (string) $request->input($key) : '')), fn (string $v) => $v !== ''));

        return [
            'columns' => array_slice($list('columns'), 0, 60),
            'groups' => $people ? array_values(array_map(intval(...), array_filter($list('groups'), ctype_digit(...)))) : [],
            'members' => $people && $request->boolean('members'),
            'blank' => max(0, min(AttendanceList::MAX_BLANK, $request->integer('blank'))),
        ];
    }

    public function folder(Request $request, Event $event, ?Person $person = null): Response
    {
        $user = $request->user();
        abort_unless($user instanceof Person && EventLists::mayViewSafety($user, $event->id), 403);
        if ($person !== null) {
            abort_unless($event->participations()->where('person_id', $person->id)->whereIn('status', EventLists::STATUSES)->exists(), 404);
        }
        // 0.49: a camp of more than one block is made in the background (the lists page starts it); one person: one page.
        if ($person === null && CampFolderJobs::inBackground(count(app(CampFolder::class)->people($event)))) {
            return response(__('lists.folder_jobs.too_large', ['max' => CampFolderJobs::$perBlock]).' – '.CampFolderJobs::pageUrl($event->id), 422,
                ['Content-Type' => 'text/plain; charset=UTF-8', 'Cache-Control' => 'no-store']);
        }
        Audit::record('camp_folder.exported', $person ?? $event, null, ['event_id' => $event->id]);

        return $this->file(app(CampFolder::class)->render($event, $person), $event->title.'-'.__('lists.folder').($person !== null ? '-'.$person->fullName() : ''), 'pdf');
    }

    /**
     * The camp folder made in the background (0.49): the file lies in the private storage and is given to who may see the
     * safety data of its event; every download is in the audit log (without values).
     */
    public function folderJob(Request $request, PrintJob $job): Response
    {
        $user = $request->user();
        abort_unless($user instanceof Person && CampFolderJobs::maySee($job, $user), 403);
        abort_if($job->status === 'expired' || ($job->status === 'done' && $job->expires_at?->isPast()), 410, (string) __('lists.folder_jobs.expired'));
        abort_unless($job->status === 'done' && $job->file !== null && Storage::disk('local')->exists($job->file), 404);
        Notifier::unread($user)->where('url', route('admin.lists.folder-job', $job))->update(['read_at' => now()]); // the bell: seen
        Audit::record('camp_folder.exported', Event::query()->find($job->event_id), null, ['event_id' => $job->event_id, 'job' => $job->id, 'pages' => $job->stats['pages'] ?? null]);

        return Storage::disk('local')->download($job->file, PrintJobs::fileName($job), ['Content-Type' => 'application/pdf', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    private function file(string $content, string $name, string $format): Response
    {
        return response($content, 200, [
            'Content-Type' => ListExport::TYPES[$format],
            'Content-Disposition' => ($format === 'pdf' ? 'inline' : 'attachment').'; filename="'.ListExport::fileName(str($name)->ascii()->toString(), $format).'"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
