<?php

namespace App\Http\Controllers\Api;

use App\Models\Automation;
use App\Models\AutomationRun;
use App\Models\Person;
use App\Support\Api\ApiContext;
use App\Support\Api\AutomationInput;
use App\Support\Api\Presenter;
use App\Support\Automations\Engine;
use App\Support\Records\Records;
use App\Support\Records\UniqueName;
use Dedoc\Scramble\Attributes\BodyParameter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Automations, runs and approvals. Scopes: automations:read, automations:write, automations:run, approvals:decide.
 * Runs started via the API always wait for a human decision unless the token has approvals:decide.
 */
class AutomationsController extends ApiController
{
    /** The automations with their trigger, mode and state. */
    public function index(): JsonResponse
    {
        $this->scope('automations:read');

        return response()->json(['data' => Automation::query()->orderBy('id')->get()->map(fn (Automation $a) => Presenter::automation($a))->values()]);
    }

    /** One automation with its trigger, settings and mode. */
    public function show(string $automation): JsonResponse
    {
        $this->scope('automations:read');

        return response()->json(['data' => Presenter::automation($this->automation($automation))]);
    }

    /**
     * Changes what the automation form allows: name, active, mode,
     * trigger, trigger_config and config (each of the two objects replaces the stored one). The action cannot be
     * changed, so standard automations stay standard. Names are unique. For a token for AI assistants, changes that touch an approval
     * also need the scope approvals:decide (see AutomationInput::protect).
     */
    public function update(Request $request, string $automation): JsonResponse
    {
        $this->scope('automations:write');
        $model = $this->automation($automation);
        $model->fill(AutomationInput::check($model, $request->all()));
        $this->uniqueName($model);
        AutomationInput::protect($model);
        $model->save();

        return response()->json(['data' => Presenter::automation($model)]);
    }

    /**
     * Creates an own automation (action custom): name, trigger and config (target, conditions, steps)
     * are required; trigger_config and mode as in PATCH. As in the
     * admin interface it is created switched off; switch it on with PATCH (active).
     */
    public function store(Request $request): JsonResponse
    {
        $this->scope('automations:write');
        $input = $request->all();
        $missing = array_values(array_diff(['name', 'trigger', 'config'], array_keys($input)));
        if ($missing !== [] || array_key_exists('active', $input)) {
            throw ValidationException::withMessages(array_fill_keys($missing, ['This field is required.']) + (array_key_exists('active', $input) ? ['active' => ['A new automation is switched off; switch it on with PATCH.']] : []));
        }
        $model = new Automation(['action' => 'custom', 'is_standard' => false, 'active' => false, 'trigger' => 'manual']);
        $model->syncOriginal();
        $model->fill(AutomationInput::check($model, $input));
        $this->uniqueName($model);
        AutomationInput::protect($model);
        $model->save();

        return response()->json(['data' => Presenter::automation($model->refresh())], 201);
    }

    /** Deletes an own automation with its runs. Standard automations cannot be deleted (403); switch them off instead. */
    public function destroy(string $automation): JsonResponse
    {
        $this->scope('automations:write');
        $model = $this->automation($automation);
        abort_if($model->is_standard, 403, 'Standard automations cannot be deleted. Switch them off instead.');
        $model->delete();

        return response()->json(['data' => null]);
    }

    /**
     * Dry run: what the automation would do now (nothing is changed). `skipped` lists who it leaves out on purpose and why, e.g.
     * a membership fee paid in the system used before ("paid until 2027").
     */
    public function preview(Request $request, string $automation): JsonResponse
    {
        $this->scope('automations:read');
        $model = $this->automation($automation);
        $event = $request->input('event') ? $this->event((string) $request->input('event')) : null;
        $engine = app(Engine::class);

        return response()->json(['data' => $engine->preview($model, $event), 'skipped' => $engine->skipped($model, $event)]);
    }

    /**
     * "Propose the ones left out again" – the approval automations that remember items left out (fees of a
     * period, end on non-payment) forget them; the next list proposes them again if they are still due, each still needs an
     * approval. Answers how many were forgotten (`left_out` of the automation counts them); 0 for other automations.
     */
    public function proposeLeftOutAgain(string $automation): JsonResponse
    {
        $this->scope('automations:write');
        $model = $this->automation($automation);

        return response()->json(['data' => ['proposed_again' => app(Engine::class)->proposeLeftOutAgain($model), 'automation' => Presenter::automation($model)]]);
    }

    /** Start a run. Without approvals:decide it becomes an approval request for the approvers. */
    public function run(Request $request, string $automation): JsonResponse
    {
        $this->scope('automations:run');
        $model = $this->automation($automation);
        $event = $request->input('event') ? $this->event((string) $request->input('event')) : null;
        /** @var Person $person */
        $person = $request->user();
        $run = app(Engine::class)->trigger($model, ApiContext::viaMcp() ? 'mcp' : 'api', $event, null, $person, ! ApiContext::allows('approvals:decide'));

        return $run === null
            ? response()->json(['data' => null, 'message' => 'Nothing to do.'])
            : response()->json(['data' => Presenter::run($run->load('automation', 'event'))], 201);
    }

    /** Runs, newest first; default: pending approval requests. In pages (page, per_page up to 200, default 50). */
    public function runs(Request $request): JsonResponse
    {
        $this->scope('automations:read');
        $status = (string) $request->query('status', 'pending_approval');
        $page = AutomationRun::query()->with('automation', 'event', 'decidedBy')->when($status !== 'all', fn ($q) => $q->where('status', $status))
            ->orderByDesc('id')->paginate($this->perPage());

        return response()->json(['data' => $page->getCollection()->map(fn (AutomationRun $r) => Presenter::run($r))->values(), 'meta' => ['total' => $page->total(), 'page' => $page->currentPage(), 'last_page' => $page->lastPage()]]);
    }

    /** One run of an automation: state, who decided, the items it touches. */
    public function showRun(int $run): JsonResponse
    {
        $this->scope('automations:read');

        return response()->json(['data' => Presenter::run(AutomationRun::query()->with('automation', 'event', 'decidedBy')->findOrFail($run))]);
    }

    /** Approve (optionally without some items) or deny a pending run. Needs approvals:decide and an approver role. */
    #[BodyParameter('excluded', 'Approve without these items (ids as the run lists them); the rest is done.', type: 'array')]
    public function decide(Request $request, int $run): JsonResponse
    {
        $this->scope('approvals:decide');
        $data = $request->validate([
            'decision' => ['required', Rule::in(['approve', 'deny'])], 'excluded' => ['array'], 'excluded.*' => ['string'], 'comment' => ['nullable', 'string', 'max:490'],
        ]);
        /** @var Person $person */
        $person = $request->user();
        try {
            $model = app(Engine::class)->decide(AutomationRun::query()->findOrFail($run), $person, $data['decision'] === 'approve', array_values($data['excluded'] ?? []), $data['comment'] ?? null);
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 409);
        }

        return response()->json(['data' => Presenter::run($model->load('automation', 'event', 'decidedBy'))]);
    }

    /** An automation by its id or exact name. */
    private function automation(string $ref): Automation
    {
        return Records::findOrFail(Automation::query(), $ref, 'automation');
    }

    /** Names of automations are unique; checked when the name is new or changes. */
    private function uniqueName(Automation $model): void
    {
        if (! $model->exists || $model->isDirty('name')) {
            validator(['name' => $model->name], ['name' => [new UniqueName(Automation::query(), $model->getKey())]])->validate();
        }
    }
}
