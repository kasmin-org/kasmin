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
use Illuminate\Support\Facades\DB;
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
        if ($person->is($this->guardian($request)) && $this->readOnly($person)) {
            return view('portal.forms.read', ['child' => $person, 'form' => $model, 'values' => $this->forms->current($model, $person)->values ?? []]);
        }

        return view('portal.forms.edit', [
            'child' => $person,
            'form' => $model,
            'values' => old('values', $this->forms->prefill($model, $person)),
            'persons' => $model->fields->where('type', 'person')->mapWithKeys(fn (FormField $f) => [$f->key => $this->forms->personOptions($model, $f, $person, $this->guardian($request))])->all(),
            'status' => $this->forms->status($model, $person),
            'current' => $this->forms->current($model, $person),
            'filler' => $this->guardian($request),
            'contacts' => $model->family_emergency_contacts ? old('contacts', app(EmergencyContacts::class)->sheetRows($person, $this->guardian($request))) : null,
            'contactRows' => (int) session('contact_rows', 0),
            'severalChildren' => ! $person->is($this->guardian($request)) && $this->guardian($request)->wards()->count() > 1,
            'history' => FormResponse::query()->where('form_id', $model->id)->where('person_id', $person->id)->latest('id')->limit(20)->get(),
        ]);
    }

    /** Own forms: a child (with a running legal guardian) only reads them, an adult fills them in itself (SF20, V7). */
    private function readOnly(Person $person): bool
    {
        return ! Audience::fillsInOwn($person);
    }

    public function update(Request $request, string $child, string $form): RedirectResponse
    {
        [$person, $model] = [$this->child($request, $child), $this->form($form)];
        abort_if($this->forms->status($model, $person) === 'not_applicable', 404);
        $before = $this->forms->current($model, $person)->values ?? [];
        $this->forms->fromPage($model, $request);
        /** @var array<string, mixed> $values */
        $values = (array) $request->input('values', []);
        $request->merge(['values' => $this->forms->normalise($model, $values, $person, $before)]);
        $contacts = $model->family_emergency_contacts && $request->boolean('contacts_shown');
        // "Add another contact" without JavaScript: back to the form with everything entered and one more empty row.
        if ($contacts && $request->has('add_contact')) {
            return to_route('portal.form.edit', [$person->public_id, $model->id])->withInput()->with('contact_rows', min(2 * EmergencyContacts::MAX, $request->integer('contacts_visible') + 1));
        }
        $rules = $this->forms->rules($model, $person, $before) + ($contacts ? EmergencyContacts::rules('contacts', 2 * EmergencyContacts::MAX) + ['contacts.*.all' => ['nullable', 'boolean']] : []);
        $data = $request->validate($rules, [], $this->forms->attributes($model) + ($contacts ? EmergencyContacts::attributes('contacts') : []));
        // The form and its emergency contacts are confirmed together (package 02c).
        $response = DB::transaction(function () use ($model, $person, $data, $request, $contacts) {
            if ($contacts) {
                app(EmergencyContacts::class)->saveSheetRows($person, $this->guardian($request), (array) ($data['contacts'] ?? []), 'portal');
            }

            return $this->forms->save($model, $person, (array) ($data['values'] ?? []), $this->guardian($request));
        });
        $this->thank($request, $model, $person, $response);

        return to_route('portal.child', $person->public_id)->with('status', __('forms.saved', ['form' => $model->label()]));
    }

    /**
     * Thank-you mail of a form that names one (N4; before: the safety sheet); the summary only if the legal guardian asks for
     * it (SF18, SF19).
     */
    private function thank(Request $request, Form $form, Person $child, FormResponse $response): void
    {
        $guardian = $this->guardian($request);
        $template = $form->mailTemplate('thanks');
        if ($template === null || $guardian->is($child)) {
            return;
        }
        $summary = $request->input('summary') === 'without_numbers';
        $mail = app(Composer::class)->queue($template, $guardian, ['children' => [$child], 'form' => $form], attachments: $summary ? [['form_response_id' => $response->id]] : null);
        if ($summary && $mail !== null) {
            Audit::record('form.summary_sent', $child, null, ['form' => $form->key, 'confidential' => true]); // the safety sheet (Q6: health data)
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
        $rules = fn (string $base) => EmergencyContacts::rules($base);
        $names = fn (string $base) => EmergencyContacts::attributes($base);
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

        return to_route('portal')->with('status', __('forms.emergency_saved'));
    }

    private function guardian(Request $request): Person
    {
        $request->user();
        $person = PortalPerson::for($request);
        abort_if($person === null, 403);

        return $person;
    }

    private function child(Request $request, string $publicId): Person
    {
        $person = $this->guardian($request);

        // Children may see their forms but not change them (SF20); adults fill in their own (V7).
        if ($person->public_id === $publicId) {
            abort_if($this->readOnly($person) && ! $request->isMethod('GET'), 403);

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
