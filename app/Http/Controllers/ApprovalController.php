<?php

namespace App\Http\Controllers;

use App\Support\Audit\Audit;
use App\Support\Automations\Approvals;
use App\Support\Automations\Engine;
use App\Support\Language;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use PragmaRX\Google2FA\Google2FA;

/**
 * Decision page of an approval link (AT03, AT04): GET only shows the plan; the decision needs a button press (POST),
 * and approvers with a second factor confirm it with their code (step-up).
 */
class ApprovalController extends Controller
{
    public function __construct(private readonly Approvals $approvals, private readonly Engine $engine) {}

    public function show(Request $request, string $token): View
    {
        $model = $this->approvals->findByToken($token);
        if ($model?->person !== null) {
            app()->setLocale(Language::current());
        }

        return view('approvals.show', [
            'model' => $model,
            'run' => $model?->run,
            'token' => $token,
            'decision' => $request->query('decision') === 'deny' ? 'deny' : 'approve',
            'needsCode' => $model !== null && $model->person?->two_factor_confirmed_at !== null && (bool) config('kasmin.second_factor'),
        ]);
    }

    public function decide(Request $request, string $token): RedirectResponse
    {
        $model = $this->approvals->findByToken($token);
        // A person who may no longer log in (locked, anonymised) cannot decide with an older link either (V17).
        if ($model === null || $model->run === null || $model->person === null || ! $model->person->mayLogIn()) {
            Audit::record('automation.approval_link_invalid', null, null, null, 'system');

            return to_route('approvals.show', $token);
        }
        $data = $request->validate([
            'decision' => ['required', 'in:approve,deny'],
            'excluded' => ['array'], 'excluded.*' => ['string', 'max:120'],
            'comment' => ['nullable', 'string', 'max:490'],
            'code' => ['nullable', 'string', 'max:10'],
        ]);
        $person = $model->person;
        if (config('kasmin.second_factor') && $person->two_factor_confirmed_at !== null
            && ! (new Google2FA)->verifyKey((string) $person->two_factor_secret, (string) preg_replace('/\s+/', '', (string) ($data['code'] ?? '')), 1)) {
            return back()->withErrors(['code' => __('automations.approval.code_invalid')])->withInput();
        }
        try {
            $run = $this->engine->decide($model->run, $person, $data['decision'] === 'approve', array_values($data['excluded'] ?? []), $data['comment'] ?? null);
        } catch (\RuntimeException $e) {
            return back()->withErrors(['decision' => $e->getMessage()]);
        }

        return to_route('approvals.done')->with('status', __('automations.approval.done_'.$run->status));
    }

    public function done(Request $request): View
    {
        return view('approvals.done', ['status' => (string) $request->session()->get('status', '')]);
    }
}
