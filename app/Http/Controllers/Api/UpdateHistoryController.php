<?php

namespace App\Http\Controllers\Api;

use App\Models\Person;
use App\Models\UpdateRun;
use App\Support\System\UpdateHistory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The history of the updates, as on Administration → Updates – newest first, each with from → to, how
 * (automatic, self_update, manual), done or failed, and the lines of its report. The report can name people: audit:read,
 * and the owner of the token must be an administrator (as for the page).
 */
class UpdateHistoryController extends ApiController
{
    /** The history of the updates of this installation, newest first. */
    public function index(Request $request): JsonResponse
    {
        $this->scope('audit:read');
        $person = $request->user();
        abort_unless($person instanceof Person && UpdateHistory::mayView($person), 403, 'Only administrators see the history of the updates.');
        $limit = max(1, min(500, $request->integer('limit', 100)));

        return response()->json(['data' => UpdateHistory::latest($limit)->map(fn (UpdateRun $run) => UpdateHistory::present($run))->values()]);
    }
}
