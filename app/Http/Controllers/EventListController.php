<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Models\Person;
use App\Support\Audit\Audit;
use App\Support\Auth\Permissions;
use App\Support\Lists\AttendanceList;
use App\Support\Lists\CampFolder;
use App\Support\Lists\EventLists;
use App\Support\Lists\ListExport;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Downloads of event lists and the camp folder; every export is logged (AD13, SF26).
 */
class EventListController extends Controller
{
    public function list(Request $request, Event $event, string $key, string $format): Response
    {
        $user = $request->user();
        abort_unless($user instanceof Person && EventLists::mayView($user, $key, $event->id), 403);
        abort_unless(in_array($format, ListExport::FORMATS, true), 404);
        $role = $request->string('role')->toString() ?: null;
        // Custom fields as further columns of the list of participants (V8), only those the user may see.
        $fields = array_values(array_map(fn ($id) => (string) $id, array_filter((array) $request->input('fields', []), fn ($id) => is_int($id) || is_string($id))));
        $list = $key === 'attendance' ? app(AttendanceList::class)->build($event, $role, self::attendance($request, Permissions::allows($user, 'people')))
            : app(EventLists::class)->build($event, $key, $role, $key === 'participants' ? $fields : []);
        Audit::record('list.exported', $event, null, ['list' => $key, 'format' => $format, 'role' => $role, 'confidential' => $list->confidential]);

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
        $list = fn (string $key) => array_values(array_filter(array_map('trim', is_array($request->input($key)) ? array_map(fn ($v) => is_scalar($v) ? (string) $v : '', (array) $request->input($key)) : explode(',', is_scalar($request->input($key)) ? (string) $request->input($key) : '')), fn (string $v) => $v !== ''));

        return [
            'columns' => array_slice($list('columns'), 0, 60),
            'groups' => $people ? array_values(array_map('intval', array_filter($list('groups'), 'ctype_digit'))) : [],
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
        // 0.48: not enough memory for it on this server – a clear answer instead of a PDF that breaks off (the button is greyed out).
        $reason = $person === null ? CampFolder::unavailableReason() : null; // one person: one page, fits into 128 MB
        if ($reason !== null) {
            return response($reason.' – '.CampFolder::docsUrl(), 503, ['Content-Type' => 'text/plain; charset=UTF-8', 'Cache-Control' => 'no-store']);
        }
        Audit::record('camp_folder.exported', $person ?? $event, null, ['event_id' => $event->id]);

        return $this->file(app(CampFolder::class)->render($event, $person), $event->title.'-'.__('lists.folder').($person !== null ? '-'.$person->fullName() : ''), 'pdf');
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
