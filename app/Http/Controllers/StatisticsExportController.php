<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Models\Person;
use App\Support\Audit\Audit;
use App\Support\Auth\Permissions;
use App\Support\Lists\ListExport;
use App\Support\Reports\Statistics;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

/**
 * Download of the age groups of the statistics page with the chosen fields (AD63). Names and dates of birth leave the
 * system here, so it needs the right to see people, and every export is logged.
 */
class StatisticsExportController extends Controller
{
    public function ageGroups(Request $request, Event $event, string $format): Response
    {
        $person = $request->user();
        abort_unless($person instanceof Person && Permissions::allows($person, 'events') && Permissions::allows($person, 'people'), 403);
        $data = $request->validate([
            'groups' => ['sometimes', 'integer', 'between:2,8'],
            'role' => ['sometimes', 'nullable', 'string', 'max:100'], // participants, all, or a role of the event (V4)
            'fields' => ['sometimes', 'array'], 'fields.*' => [Rule::in(Statistics::AGE_GROUP_FIELDS)],
        ]);
        $groups = (int) ($data['groups'] ?? 3);
        $list = app(Statistics::class)->ageGroupList($event, $groups, Statistics::roleKeys($event->load('roles'), $data['role'] ?? null), array_values((array) ($data['fields'] ?? [])));
        Audit::record('statistics.age_groups_exported', $event, null, ['format' => $format, 'groups' => $groups, 'fields' => $list->headers, 'rows' => count($list->rows)]);

        return response(app(ListExport::class)->render($list, $format, $event->title), 200, [
            'Content-Type' => ListExport::TYPES[$format],
            'Content-Disposition' => ($format === 'pdf' ? 'inline' : 'attachment').'; filename="'.ListExport::fileName(str($event->title.'-'.$list->title)->ascii()->toString(), $format).'"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
