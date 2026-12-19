<?php

namespace App\Http\Controllers\Api;

use App\Models\Form;
use App\Models\FormField;
use App\Models\FormResponse;
use App\Support\Api\ApiContext;
use App\Support\Fields\ChoiceList;
use App\Support\Forms\FormDefinitions;
use App\Support\Forms\Forms;
use App\Support\Forms\FormValue;
use App\Support\Records\Records;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Forms such as the safety sheet (SF28). A form is addressed by its id or its exact name; the fields of a form by
 * their key, which is made from the label once and never changes (values and placeholders refer to it). Status: people:read. Values: people:read, but confidential fields only with
 * health:read (writing: health:write); every read of confidential values is logged.
 */
class FormsController extends ApiController
{
    public function __construct(private readonly Forms $forms, private readonly FormDefinitions $definitions) {}

    /** All active forms with their fields; a field with choices names them ("choices"), and whether it takes several ("multiple"). */
    public function index(): JsonResponse
    {
        $this->scope('people:read');
        $forms = Form::query()->where('active', true)->with('fields')->orderBy('sort')->get();

        return response()->json(['data' => $forms->map(fn (Form $f) => ['id' => (int) $f->getKey(), 'kind' => $f->kind, 'name' => $f->label(), 'version' => $f->version, 'applies_to' => $f->kind === 'person' ? $f->applies_to : null, 'groups' => $f->kind === 'person' && $f->applies_to === 'groups' ? $f->groups()->orderBy('name')->pluck('name')->all() : [],
            'min_age' => $f->min_age, 'max_age' => $f->max_age, 'health_data' => $f->health_data, 'send_reminders' => $f->send_reminders, 'track_missing' => $f->track_missing, 'fields' => $f->fields->map(fn (FormField $x) => [
                'id' => (int) $x->getKey(), 'key' => $x->key, 'type' => $x->type, 'label' => $x->label, 'required' => $x->required, 'confidential' => $x->isConfidential(),
            ] + ($x->asAsked()->takesChoices() ? ['multiple' => $x->asAsked()->isMultiple(), 'choices' => ChoiceList::present($x->asAsked()->choices)] : []))->values()->all()])->values()]);
    }

    /**
     * Definition of a form as JSON (no answers); the same format can be sent back. The choices of a field have their ids, which answers refer to.
     * With ids=0 without them and without choices that are no longer offered – as the file "Export" of the admin interface, for another installation,
     * where the ids would be those of other choices.
     */
    public function definition(Request $request, string $form): JsonResponse
    {
        $this->scope('people:read');

        return response()->json(['data' => $this->definitions->export(Records::findOrFail(Form::query(), $form, 'form'), ids: $request->boolean('ids', true))]);
    }

    /**
     * Replaces the definition of the form (new version; answers stay), or creates a form when no form has this id or
     * name. Making a confidential field less confidential, renaming or removing it needs health:write once there are
     * answers. Fields are matched by their key; a field without a key is new. The choices of a field ("choices") are the whole list, as texts or
     * as {id, label, with_text, means_none}: an id renames that choice and changes no answer; without an id the choice with this label is meant, else it
     * is new; what is left out is deleted, or only no longer offered once there are answers.
     */
    public function saveDefinition(Request $request, string $form): JsonResponse
    {
        $this->scope('settings:write');
        $existing = Records::find(Form::query(), $form, 'form');
        abort_if($existing === null && ctype_digit($form), 404, 'No form has this id.');
        $saved = $this->definitions->import($request->all(), $existing);

        return response()->json(['data' => $this->definitions->export($saved, ids: true) + ['version' => $saved->version]]);
    }

    /** Status of all forms of a person (missing, expired, confirmed). */
    public function status(string $person): JsonResponse
    {
        $this->scope('people:read');
        $model = $this->person($person);
        $forms = Form::query()->where('kind', 'person')->where('active', true)->with('fields')->orderBy('sort')->get();

        return response()->json(['data' => $forms->map(fn (Form $f) => ['form' => (int) $f->getKey(), 'name' => $f->label(), 'status' => $status = $this->forms->status($f, $model), 'status_text' => $this->forms->statusText($f, $model, $status), 'confirmed_at' => $this->forms->current($f, $model)?->confirmed_at?->toIso8601String()])->values()]);
    }

    /**
     * Values and versions of one form of a person. A choice is {"option": id, "label": …} with its "text", several are a list of them, a year
     * since birth is {"year": 2019} or a choice; the same is taken back by PATCH.
     */
    public function show(string $person, string $form): JsonResponse
    {
        $this->scope('people:read');
        $model = $this->person($person);
        $f = $this->form($form);
        $status = $this->forms->status($f, $model);
        $health = ApiContext::allows('health:read');
        if ($status === 'not_applicable') {
            return response()->json(['data' => ['form' => (int) $f->getKey(), 'name' => $f->label(), 'status' => $status, 'status_text' => $this->forms->statusText($f, $model, $status), 'values' => (object) [], 'versions' => []]]); // from the age limit on (SF20a)
        }
        if ($health) {
            $this->forms->logView($f, $model);
        }
        $fields = $f->fields->filter(fn (FormField $x) => $health || ! $x->isConfidential())->keyBy('key');
        $visible = $fields->keys()->all();
        $versions = FormResponse::query()->where('form_id', $f->id)->where('person_id', $model->id)->latest('id')->limit(50)->get();

        return response()->json(['data' => [
            'form' => (int) $f->getKey(), 'name' => $f->label(), 'status' => $status, 'status_text' => $this->forms->statusText($f, $model, $status),
            'values' => (object) $fields->map(fn (FormField $x): mixed => FormValue::present($x, $versions->first()->values[$x->key] ?? null))->filter(FormValue::given(...))->all(),
            'hidden' => $f->fields->pluck('key')->diff($visible)->values()->all(),
            'versions' => $versions->map(fn (FormResponse $r) => ['at' => $r->created_at->toIso8601String(), 'confirmed_at' => $r->confirmed_at?->toIso8601String(), 'changed_fields' => $health ? ($r->changed_keys ?? []) : array_values(array_intersect($r->changed_keys ?? [], $visible))])->values()->all(),
        ]]);
    }

    /**
     * Saves a new version with the given values; the legal guardians have to confirm it in the portal. A choice is named by its id (a number) or its
     * exact label, with its text as {"option": …, "text": …}; several as a list. A year since birth: 2019 or {"year": 2019}, or a choice.
     */
    public function update(Request $request, string $person, string $form): JsonResponse
    {
        $this->scope('people:write');
        $model = $this->person($person);
        $f = $this->form($form);
        abort_if($this->forms->status($f, $model) === 'not_applicable', 422, 'This form does not apply to this person.');
        $given = (array) $request->validate(['values' => ['required', 'array']])['values'];
        // A field is named by its key or its id.
        $keys = $f->fields->mapWithKeys(fn (FormField $x) => [(string) $x->getKey() => $x->key]);
        $given = collect($given)->mapWithKeys(fn ($value, $field) => [(string) ($keys->get((string) $field) ?? $field) => $value])->all();
        foreach ($f->fields as $field) {
            if (array_key_exists($field->key, $given) && $field->isConfidential()) {
                $this->scope('health:write');
            }
        }
        abort_if(array_diff(array_keys($given), $f->fields->pluck('key')->all()) !== [], 422, 'Unknown field.');
        $before = $this->forms->current($f, $model)->values ?? [];
        $given = $this->forms->normalise($f, $given, $model, $before);
        $rules = array_filter($this->forms->rules($f, $model, $before), fn (string $rule) => array_key_exists(explode('.', $rule)[1] ?? '', $given), ARRAY_FILTER_USE_KEY);
        validator(['values' => $given], $rules, [], $this->forms->attributes($f))->validate();
        $this->forms->save($f, $model, $given + $before, null, confirm: false, action: 'form.saved_by_api');

        return response()->json(['data' => ['form' => (int) $f->getKey(), 'name' => $f->label(), 'status' => $this->forms->status($f, $model)]]);
    }

    private function form(string $form): Form
    {
        return Records::findOrFail(Form::query()->where('kind', 'person')->where('active', true)->with('fields'), $form, 'form');
    }
}
