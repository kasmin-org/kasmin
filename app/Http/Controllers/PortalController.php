<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Models\Form;
use App\Models\Invoice;
use App\Models\OutgoingMail;
use App\Models\Person;
use App\Support\Auth\PortalPerson;
use App\Support\Events\Registrations;
use App\Support\Finance\InvoicePdf;
use App\Support\Forms\Forms;
use App\Support\LocalTime;
use App\Support\People\Children;
use App\Support\People\Tasks;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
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
        $children = $person !== null && Children::used() ? $person->wards()->orderBy('first_name')->get() : collect();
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
            'childForms' => $this->childForms($children),
            // G27: the link to the own page of an adult with children only when there is something on it: own registrations,
            // events open for them, or own forms (e.g. the team fills in its own safety sheet, V7).
            'ownRegistrations' => $person !== null && ($children->isEmpty() || $this->hasOwnPage($person)),
            'pay' => InvoicePdf::organisation(),
            // Not in the preview of somebody else's portal.
            'teamEvents' => $person !== null && $user->id === $person->id ? Event::query()->whereIn('id', PortalTeamController::events($user))->oldest('starts_at')->get() : collect(),
            'expenses' => $person !== null && $user->id === $person->id && PortalExpensesController::mayUse($person),
            // Members see their memberships (V17: what the portal shows depends on the links of the person).
            'memberships' => $person?->memberships()->with('type')->where(fn ($q) => $q->whereNull('ends_on')->orWhereDate('ends_on', '>=', LocalTime::today()->subYear()->toDateString()))->latest('starts_on')->get() ?? collect(),
            'limited' => $request->session()->get('login_scope') === 'limited',
        ]);
    }

    /** @return array<int, string> person id => status of the first form asked for for events, e.g. the safety sheet (GP10, N4) */
    private function sheets(Person $person): array
    {
        $form = Form::withSetting('track_missing')->with('fields')->first();

        return $form === null ? [] : $person->wards()->get()->mapWithKeys(fn (Person $c) => [$c->id => app(Forms::class)->status($form, $c)])->all();
    }

    /**
     * G27: the other forms of each child that are missing or have to be confirmed again (e.g. "General information"), shown on
     * its card on the start page – the first form asked for for events (the safety sheet) has its own line ($sheets).
     *
     * @param  Collection<array-key, mixed>  $children
     * @return array<int, array<int, array{label: string, status: string}>> person id => the forms with the text of their status
     */
    private function childForms(Collection $children): array
    {
        if ($children->isEmpty()) {
            return [];
        }
        $sheet = Form::withSetting('track_missing')->value('id');
        $forms = Form::query()->where('kind', 'person')->where('active', true)->when($sheet !== null, fn ($q) => $q->whereKeyNot($sheet))->orderBy('sort')->get();

        return $children->filter(fn ($child) => $child instanceof Person)->mapWithKeys(fn (Person $child) => [$child->id => $forms
            ->filter(fn (Form $form) => in_array(app(Forms::class)->status($form, $child), ['missing', 'expired'], true))
            ->map(fn (Form $form) => ['label' => $form->label(), 'status' => app(Forms::class)->statusText($form, $child)])->values()->all()])->all();
    }

    /** G27: whether the own page of an adult with children has something: own registrations, open events for adults or own forms. */
    private function hasOwnPage(Person $person): bool
    {
        return $person->participations()->exists() || app(Registrations::class)->openFor($person, 'self') !== []
            || Form::query()->where('kind', 'person')->where('active', true)->get()->contains(fn (Form $form) => app(Forms::class)->status($form, $person) !== 'not_applicable');
    }

    /** A mail that was sent to the logged-in person (ML02). */
    public function mail(Request $request, string $uuid): View
    {
        $request->user();
        $mail = OutgoingMail::query()->where('kind', '!=', 'notification')->where('uuid', $uuid)->where('person_id', PortalPerson::for($request)?->id)->firstOrFail();

        return view('portal.mail', ['mail' => $mail]);
    }
}
