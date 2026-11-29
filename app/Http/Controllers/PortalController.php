<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Models\Form;
use App\Models\Invoice;
use App\Models\OutgoingMail;
use App\Models\Person;
use App\Support\Auth\PortalPerson;
use App\Support\Finance\InvoicePdf;
use App\Support\Forms\Forms;
use App\Support\People\Children;
use App\Support\People\Guardians;
use App\Support\People\Tasks;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Portal for legal guardians and participants (mobile first): own things, the own children (V6: only while children and
 * legal guardians are used), invoices the person pays (R2).
 */
class PortalController extends Controller
{
    public function index(Request $request): View
    {
        /** @var Person $user */
        $user = $request->user();
        $person = PortalPerson::for($request);
        // Children and legal guardians (V6): without them, the portal shows only the person's own things.
        $children = $person !== null && Children::used() ? $person->wards()->with(['guardians', 'payer'])->orderBy('first_name')->get() : collect();
        // Only the invoices the person pays (R2), not those another legal guardian pays.
        $invoices = $person !== null ? Invoice::query()->where('status', '!=', 'draft')->where('payer_id', $person->id)
            ->with('event')->latest('id')->limit(20)->get() : collect();

        return view('portal.index', [
            'invoices' => $invoices,
            'mails' => $person !== null ? OutgoingMail::query()->where('kind', '!=', 'notification')->where('person_id', $person->id)->whereIn('status', ['sent', 'queued', 'sending'])->latest('id')->limit(10)->get() : collect(),
            'person' => $person,
            'children' => $children,
            'tasks' => $person !== null ? app(Tasks::class)->for($person, $invoices->toBase()) : [],
            'sheets' => $person !== null ? $this->sheets($person) : [],
            'pay' => InvoicePdf::organisation(),
            // Not in the preview of somebody else's portal.
            'teamEvents' => $person !== null && $user->id === $person->id ? Event::query()->whereIn('id', PortalTeamController::events($user))->orderBy('starts_at')->get() : collect(),
            'expenses' => $person !== null && $user->id === $person->id && PortalExpensesController::mayUse($person),
            'invitable' => $person !== null ? app(Guardians::class)->invitable($person) : collect(),
            // Members see their memberships (V17: what the portal shows depends on the links of the person).
            'memberships' => $person !== null ? $person->memberships()->with('type')->where(fn ($q) => $q->whereNull('ends_on')->orWhereDate('ends_on', '>=', now()->subYear()->toDateString()))
                ->orderByDesc('starts_on')->get() : collect(),
            'limited' => $request->session()->get('login_scope') === 'limited',
        ]);
    }

    /** @return array<int, string> person id => status of the safety sheet (GP10) */
    private function sheets(Person $person): array
    {
        $form = Form::query()->where('kind', 'person')->where('active', true)->where('family_emergency_contacts', true)->with('fields')->orderBy('sort')->first();

        return $form === null ? [] : $person->wards()->get()->mapWithKeys(fn (Person $c) => [$c->id => app(Forms::class)->status($form, $c)])->all();
    }

    /** A mail that was sent to the logged-in person (ML02). */
    public function mail(Request $request, string $uuid): View
    {
        /** @var Person $user */
        $user = $request->user();
        $mail = OutgoingMail::query()->where('kind', '!=', 'notification')->where('uuid', $uuid)->where('person_id', PortalPerson::for($request)?->id)->firstOrFail();

        return view('portal.mail', ['mail' => $mail]);
    }
}
