<?php

namespace App\Http\Controllers;

use App\Models\Form;
use App\Models\FormField;
use App\Models\FormResponse;
use App\Models\Person;
use App\Support\Audit\Audit;
use App\Support\Auth\PortalPerson;
use App\Support\Forms\Audience;
use App\Support\Forms\Forms;
use App\Support\Mail\Composer;
use App\Support\People\Children;
use App\Support\People\EmergencyContacts;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Legal guardians fill in and confirm the person forms of their children (SF13–SF16, SF22); adults – everybody without a
 * running legal guardian – fill in and confirm their own, the safety sheet included (V7). Everybody maintains its own
 * further emergency contacts, which apply to its children too (FD01–FD02, R2).
 */
class PortalFormController extends Controller
{
    public function __construct(private readonly Forms $forms) {}

    public function edit(Request $request, string $child, string $form): View
    {
        [$person, $model] = [$this->child($request, $child), $this->form($form)];
        abort_if($this->forms->status($model, $person) === 'not_applicable', 404);
        $this->forms->logView($model, $person);
        if ($person->is($this->guardian($request)) && $this->readOnly($person, $model)) {
            return view('portal.forms.read', ['child' => $person, 'form' => $model, 'values' => $this->forms->current($model, $person)->values ?? []]);
        }

        return view('portal.forms.edit', [
            'child' => $person,
            'form' => $model,
            'values' => old('values', $this->forms->prefill($model, $person)),
            'persons' => $model->fields->where('type', 'person')->mapWithKeys(fn (FormField $f) => [$f->key => $this->forms->personOptions($model, $f, $person, $this->guardian($request))])->all(),
            'status' => $this->forms->status($model, $person),
            'current' => $this->forms->current($model, $person),
            'emergency' => $model->family_emergency_contacts ? $this->forms->emergencyContacts($person) : [],
            'ownContacts' => $model->family_emergency_contacts && $person->is($this->guardian($request)),
            'history' => FormResponse::query()->where('form_id', $model->id)->where('person_id', $person->id)->latest('id')->limit(20)->get(),
        ]);
    }

    /** Own forms: a child (with a running legal guardian) only reads them, an adult fills them in itself (SF20, V7). */
    private function readOnly(Person $person, Form $form): bool
    {
        return ! Audience::fillsInOwn($person);
    }

    public function update(Request $request, string $child, string $form): RedirectResponse
    {
        [$person, $model] = [$this->child($request, $child), $this->form($form)];
        abort_if($this->forms->status($model, $person) === 'not_applicable', 404);
        $request->merge(['values' => $this->forms->normalise($model, (array) $request->input('values', []), (array) $request->input('other', []))]);
        $data = $request->validate($this->forms->rules($model, $person));
        $response = $this->forms->save($model, $person, (array) ($data['values'] ?? []), $this->guardian($request));
        $this->thank($request, $model, $person, $response);

        return redirect()->route('portal.child', $person->public_id)->with('status', __('forms.saved', ['form' => $model->label()]));
    }

    public function confirm(Request $request, string $child, string $form): RedirectResponse
    {
        [$person, $model] = [$this->child($request, $child), $this->form($form)];
        // As for editing: a form that does not apply (any more), e.g. above its age limit or only for adults, is not confirmed.
        abort_if($this->forms->status($model, $person) === 'not_applicable', 404);
        $current = $this->forms->current($model, $person);
        abort_if($current === null, 404);
        // Confirming unchanged data only works if all required fields are still filled.
        validator(['values' => $this->forms->prefill($model, $person)], $this->forms->rules($model, $person))->validate();
        $response = $this->forms->save($model, $person, $this->forms->prefill($model, $person), $this->guardian($request), action: 'form.confirmed_unchanged');
        $this->thank($request, $model, $person, $response);

        return redirect()->route('portal.child', $person->public_id)->with('status', __('forms.confirmed', ['form' => $model->label()]));
    }

    /** Thank-you mail for the safety sheet; the summary only if the legal guardian asks for it (SF18, SF19). */
    private function thank(Request $request, Form $form, Person $child, FormResponse $response): void
    {
        $guardian = $this->guardian($request);
        if (! $form->family_emergency_contacts || $guardian->is($child)) {
            return;
        }
        $summary = $request->input('summary') === 'without_numbers';
        $mail = app(Composer::class)->queue('safety_sheet_thanks', $guardian, ['children' => [$child]], attachments: $summary ? [['form_response_id' => $response->id]] : null);
        if ($summary && $mail !== null) {
            Audit::record('form.summary_sent', $child, null, ['form' => $form->key, 'confidential' => true]); // the safety sheet (Q6: safety data)
        }
    }

    /**
     * The own further emergency contacts (they apply to the person and its children, R2) and those of each own child (P38:
     * e.g. the other legal guardian, who is an emergency contact of the child, without access).
     */
    public function emergencyContacts(Request $request): View
    {
        $person = $this->guardian($request);
        $children = Children::used() ? $person->wards()->with('emergencyContacts')->orderBy('first_name')->get() : collect();

        return view('portal.forms.emergency', ['person' => $person, 'contacts' => $person->emergencyContacts()->get(), 'children' => $children]);
    }

    public function saveEmergencyContacts(Request $request): RedirectResponse
    {
        $person = $this->guardian($request);
        // A row is empty or has name and phone (the e-mail address is optional): a name without a phone number was left out
        // without a word before.
        $rules = fn (string $base) => [
            $base => ['nullable', 'array', 'max:'.EmergencyContacts::MAX],
            $base.'.*.name' => ['nullable', 'string', 'max:120', 'required_with:'.$base.'.*.phone,'.$base.'.*.email'],
            $base.'.*.relation' => ['nullable', 'string', 'max:60'],
            $base.'.*.phone' => ['nullable', 'string', 'max:40', 'required_with:'.$base.'.*.name'],
            $base.'.*.email' => ['nullable', 'email', 'max:254'],
            $base.'.*.note' => ['nullable', 'string', 'max:250'],
        ];
        $names = fn (string $base) => [$base.'.*.name' => __('forms.contact_name'), $base.'.*.phone' => __('forms.contact_phone'), $base.'.*.email' => __('forms.contact_email'), $base.'.*.note' => __('forms.contact_note')];
        $wards = Children::used() ? $person->wards()->get()->keyBy('public_id') : collect();
        $all = $rules('contacts') + ['children' => ['nullable', 'array', 'max:50']];
        $attributes = $names('contacts');
        foreach ($wards->keys() as $child) {
            $all += $rules('children.'.$child);
            $attributes += $names('children.'.$child);
        }
        $data = $request->validate($all, [], $attributes);
        app(EmergencyContacts::class)->replace($person, (array) ($data['contacts'] ?? []), 'portal');
        foreach ((array) ($data['children'] ?? []) as $child => $contacts) {
            $model = $wards->get((string) $child);
            if ($model instanceof Person) {
                app(EmergencyContacts::class)->replace($model, (array) $contacts, 'portal');
            }
        }

        return redirect()->route('portal')->with('status', __('forms.emergency_saved'));
    }

    private function guardian(Request $request): Person
    {
        /** @var Person $user */
        $user = $request->user();
        $person = PortalPerson::for($request);
        abort_if($person === null, 403);

        return $person;
    }

    private function child(Request $request, string $publicId): Person
    {
        $person = $this->guardian($request);

        // Children may see their forms but not change them (SF20); adults fill in their own (V7).
        if ($person->public_id === $publicId) {
            abort_if($this->readOnly($person, $this->form((string) $request->route('form'))) && ! $request->isMethod('GET'), 403);

            return $person;
        }

        return $person->wards()->where('public_id', $publicId)->firstOrFail();
    }

    /** The address names the form by its number (R15), e.g. …/forms/12; the internal key is not part of addresses. */
    private function form(string $id): Form
    {
        abort_unless(ctype_digit($id), 404);

        return Form::query()->whereKey((int) $id)->where('kind', 'person')->where('active', true)->with('fields')->firstOrFail();
    }
}
