<?php

namespace App\Http\Controllers\Api;

use App\Models\Consent;
use App\Models\Person;
use App\Support\Audit\Audit;
use App\Support\LocalTime;
use App\Support\Mail\Newsletter;
use App\Support\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * The newsletter (R26): its settings (scope settings:write to change), who is subscribed (people:read) and subscribing or
 * unsubscribing a person (people:write, saved as consent with the source api). Subscribing somebody needs the consent of the
 * person; the API cannot check it, the organisation must have it (e.g. on paper).
 */
class NewsletterController extends ApiController
{
    /** Whether the newsletter is on, its sign-up form, whether other forms ask for it, and how many people are subscribed. */
    public function show(): JsonResponse
    {
        $this->scope('people:read');

        return $this->settings();
    }

    /**
     * Switches the newsletter on or off (enabled), links the sign-up form (form: id of an active public form of the kind
     * newsletter) and whether other public forms ask for it (ask). On without such a form answers 422.
     */
    public function update(Request $request): JsonResponse
    {
        $this->scope('settings:write');
        $data = $request->validate(['enabled' => ['sometimes', 'boolean'], 'form' => ['sometimes', 'nullable', 'integer'], 'ask' => ['sometimes', 'boolean']]);
        $form = array_key_exists('form', $data) ? ($data['form'] !== null ? (int) $data['form'] : null) : Newsletter::form()?->id;
        try {
            Newsletter::configure((bool) ($data['enabled'] ?? Newsletter::enabled()), $form, 'api');
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(['form' => $e->errors()[Newsletter::FORM] ?? []]);
        }
        if (array_key_exists('ask', $data) && Settings::bool('newsletter_ask') !== (bool) $data['ask']) {
            Settings::set('newsletter_ask', $data['ask'] ? '1' : '0');
            // As the newsletter page: every change of the settings is in the audit log.
            Audit::record('settings.updated', null, ['newsletter_ask' => ['old' => ! $data['ask'], 'new' => (bool) $data['ask']]], ['section' => 'newsletter', 'source' => 'api']);
        }

        return $this->settings();
    }

    /** The people subscribed today, with the day of their latest subscription. */
    public function subscribers(): JsonResponse
    {
        $this->scope('people:read');
        $ids = Newsletter::subscribers();
        $since = Consent::query()->whereIn('person_id', $ids)->where('kind', 'newsletter')->where('granted', true)->selectRaw('person_id, max(created_at) as since')->groupBy('person_id')->pluck('since', 'person_id');

        return response()->json(['data' => Person::query()->whereIn('id', $ids)->orderBy('last_name')->orderBy('first_name')->get()->map(fn (Person $p) => [
            'id' => $p->public_id, 'name' => $p->fullName(), 'since' => LocalTime::fromDatabase($since[$p->id] ?? null)?->toDateString(), // package 11: the local day of the UTC time
        ])->values()]);
    }

    /** Whether the person is subscribed. */
    public function ofPerson(string $person): JsonResponse
    {
        $this->scope('people:read');

        return $this->status($this->person($person));
    }

    /** Subscribes (subscribed: true, only while the newsletter is on) or unsubscribes the person. */
    public function setPerson(Request $request, string $person): JsonResponse
    {
        $this->scope('people:write');
        $model = $this->person($person);
        $on = (bool) $request->validate(['subscribed' => ['required', 'boolean']])['subscribed'];
        if ($on && ! Newsletter::enabled()) {
            throw ValidationException::withMessages(['subscribed' => [(string) __('newsletter.off')]]);
        }
        // As on the person page: only a person with an e-mail address can get the newsletter.
        if ($on && $model->primaryEmail() === null) {
            throw ValidationException::withMessages(['subscribed' => [(string) __('newsletter.no_email')]]);
        }
        Newsletter::set($model, $on, 'api');

        return $this->status($model);
    }

    private function status(Person $person): JsonResponse
    {
        return response()->json(['data' => ['person' => $person->public_id, 'subscribed' => Newsletter::subscribed($person), 'newsletter_enabled' => Newsletter::enabled()]]);
    }

    private function settings(): JsonResponse
    {
        $form = Newsletter::form();

        return response()->json(['data' => [
            'enabled' => Newsletter::enabled(), 'form' => $form?->id, 'form_title' => $form?->titleText(), 'form_url' => $form?->url(),
            'ask' => Settings::bool('newsletter_ask'), 'subscribers' => count(Newsletter::subscribers()),
        ]]);
    }
}
