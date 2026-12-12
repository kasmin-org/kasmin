<?php

namespace App\Http\Controllers\Api;

use App\Models\Event;
use App\Models\Mailing;
use App\Models\MailTemplate;
use App\Models\Person;
use App\Support\Api\ApiContext;
use App\Support\Language;
use App\Support\LocalTime;
use App\Support\Mail\Mailings;
use App\Support\Mail\Newsletter;
use App\Support\Mail\Placeholders;
use App\Support\Mail\TemplateRenderer;
use App\Support\Records\Records;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Mail templates and mailings. A template is addressed by its id or its exact name. Scopes: mail:read, mail:write. Sending a mailing always needs a human decision unless the token
 * has approvals:decide (X05).
 */
class MailController extends ApiController
{
    /** All mail templates. */
    public function templates(): JsonResponse
    {
        $this->scope('mail:read');

        return response()->json(['data' => MailTemplate::query()->orderBy('id')->get()->map(fn (MailTemplate $t) => $this->presentTemplate($t))->values()]);
    }

    /** One template with its subject and text. */
    public function template(string $template): JsonResponse
    {
        $this->scope('mail:read');

        return response()->json(['data' => $this->presentTemplate($this->find($template), true)]);
    }

    /** Changes the contents of a template; every change is a new version. */
    public function updateTemplate(Request $request, string $template): JsonResponse
    {
        $this->scope('mail:write');
        $model = $this->find($template);
        // A template has one text (subject, html, text). The list "contents" of the versions up to 0.27 is still
        // read: of several entries the one in the language of the installation counts.
        if (! $request->has('subject') && is_array($request->input('contents'))) {
            $contents = collect($request->input('contents'))->filter(fn ($c) => is_array($c));
            $request->merge(Arr::only((array) ($contents->firstWhere('locale', Language::current()) ?? $contents->first()), ['subject', 'html', 'text']));
        }
        $data = $request->validate([
            'subject' => ['required', 'string', 'max:250'],
            'html' => ['required', 'string', 'max:200000'],
            'text' => ['nullable', 'string', 'max:200000'],
        ]);
        // Checked against the placeholders of the group of the template.
        $errors = app(TemplateRenderer::class)->validate($data['subject'], $data['html'], $data['text'] ?? null, $model->groupKey());
        if ($errors !== []) {
            throw ValidationException::withMessages(['html' => $errors]);
        }
        $model->keepFirstVersion();
        $model->setContent($data['subject'], $data['html'], $data['text'] ?? null);
        $model->newVersion();

        return response()->json(['data' => $this->presentTemplate($model->refresh(), true)]);
    }

    /** Renders a template with example data, or the given contents without saving them. */
    public function preview(Request $request, string $template): JsonResponse
    {
        $this->scope('mail:read');
        $data = $request->validate(['subject' => ['nullable', 'string', 'max:250'], 'html' => ['nullable', 'string', 'max:200000']]);
        $content = $this->find($template)->content();
        $subject = (string) ($data['subject'] ?? $content?->subject);
        $html = (string) ($data['html'] ?? $content?->html);
        $errors = app(TemplateRenderer::class)->validate($subject, $html, null);
        if ($errors !== []) {
            return response()->json(['message' => $errors[0]], 422);
        }

        return response()->json(['data' => app(TemplateRenderer::class)->renderStrings($subject, $html, null, Placeholders::sample())]);
    }

    /** Mailings, newest first. */
    public function mailings(): JsonResponse
    {
        $this->scope('mail:read');

        return response()->json(['data' => Mailing::query()->with('template')->withCount('mails')->orderByDesc('id')->limit(100)->get()->map(fn (Mailing $m) => $this->presentMailing($m))->values()]);
    }

    /** One mailing with its recipients and the people who are left out, with the reason. */
    public function mailing(int $mailing): JsonResponse
    {
        $this->scope('mail:read');
        $model = Mailing::query()->with('template')->withCount('mails')->findOrFail($mailing);
        $plan = app(Mailings::class)->plan($model);

        return response()->json(['data' => $this->presentMailing($model) + [
            'recipients' => array_map(fn (array $m) => ['id' => $m['to']->public_id, 'name' => $m['to']->fullName(), 'channel' => $m['channel'], 'about' => array_map(fn (Person $c) => $c->fullName(), $m['children'])], $plan['mails']),
            'excluded' => array_map(fn (array $e) => ['id' => $e['person']->public_id, 'name' => $e['person']->fullName(), 'reason' => $e['reason']], $plan['excluded']),
            // Package 21: the preview of the form – mails, letters, left out, families with two or more children.
            'counts' => ['mails' => count(array_filter($plan['mails'], fn (array $m) => $m['channel'] === 'mail')), 'letters' => count(array_filter($plan['mails'], fn (array $m) => $m['channel'] === 'post')),
                'excluded' => count($plan['excluded']), 'families' => $plan['families']],
        ]]);
    }

    /** Creates a draft. Nothing is sent. */
    public function createMailing(Request $request): JsonResponse
    {
        $this->scope('mail:write');
        $data = $request->validate([
            'name' => ['required', 'string', 'max:200'],
            'template' => ['required'],
            'groups' => ['nullable', 'array', 'max:50'], 'groups.*' => ['integer', 'exists:groups,id'],
            'people' => ['nullable', 'array', 'max:1000'], 'people.*' => ['string'],
            'event' => ['nullable', 'string'],
            'statuses' => ['nullable', 'array'], 'statuses.*' => ['string', 'max:20'],
            'routing' => ['nullable', Rule::in(['guardians', 'person', 'both'])],
            'one_per_family' => ['nullable', 'boolean'],
            'combine' => ['nullable', Rule::in(['or', 'and'])], // package 21: groups and event added up (or) or intersected (and)
            'by_email' => ['nullable', 'boolean'], 'by_post' => ['nullable', 'boolean'], // package 21: the ways, at least one
            'scheduled_at' => ['nullable', 'date'],
            'newsletter' => ['nullable', 'boolean'], // R26: only to subscribed people, without recipients to all of them
        ]);
        if (($data['newsletter'] ?? false) && ! Newsletter::enabled()) {
            throw ValidationException::withMessages(['newsletter' => [(string) __('newsletter.off')]]);
        }
        $newsletter = $request->boolean('newsletter');
        // A newsletter goes only by e-mail (R26); otherwise at least one way (126).
        $byEmail = $newsletter || $request->boolean('by_email', true);
        $byPost = ! $newsletter && $request->boolean('by_post', true);
        if ($newsletter && $request->boolean('by_post')) {
            throw ValidationException::withMessages(['by_post' => [(string) __('admin.mail.by_post_hint')]]);
        }
        if (! $byEmail && ! $byPost) {
            throw ValidationException::withMessages(['by_email' => [(string) __('admin.mail.no_way')]]);
        }
        $mailing = Mailing::query()->create([
            'name' => $data['name'], 'mail_template_id' => Records::require(MailTemplate::query(), $data['template'], 'template')->id, 'routing' => $data['routing'] ?? 'guardians', 'one_per_family' => $data['one_per_family'] ?? true, 'scheduled_at' => LocalTime::parse($data['scheduled_at'] ?? null),
            'is_newsletter' => $newsletter, 'by_email' => $byEmail, 'by_post' => $byPost,
            'recipients' => [
                'combine' => $request->input('combine') === 'and' ? 'and' : 'or',
                'group_ids' => array_map(intval(...), $data['groups'] ?? []),
                'event_id' => isset($data['event']) ? Event::query()->where('public_id', $data['event'])->firstOrFail()->id : null,
                'statuses' => $data['statuses'] ?? [],
                'person_ids' => Person::query()->whereIn('public_id', $data['people'] ?? [])->whereNull('anonymised_at')->pluck('id')->all(),
            ],
        ]);

        return response()->json(['data' => $this->presentMailing($mailing->load('template')->loadCount('mails'))], 201);
    }

    /** Renders all mails of a draft for review. Nothing is sent. */
    public function prepareMailing(int $mailing): JsonResponse
    {
        $this->scope('mail:write');
        $model = Mailing::query()->findOrFail($mailing);
        abort_unless(in_array($model->status, ['draft', 'prepared'], true), 422, 'Only drafts can be prepared.');
        abort_if($model->is_newsletter && ! Newsletter::enabled(), 422, 'The newsletter is switched off in the settings.');
        app(Mailings::class)->prepare($model);

        return response()->json(['data' => $this->presentMailing($model->refresh()->load('template')->loadCount('mails'))]);
    }

    /** Asks for the approval to send a prepared mailing; sends at once only with approvals:decide. */
    public function releaseMailing(int $mailing): JsonResponse
    {
        $this->scope('mail:write');
        $model = Mailing::query()->findOrFail($mailing);
        abort_unless($model->status === 'prepared', 422, 'Only prepared mailings can be sent.');
        $person = auth()->user();
        app(Mailings::class)->release($model, $person instanceof Person ? $person : null, ! ApiContext::allows('approvals:decide'));

        return response()->json(['data' => $this->presentMailing($model->refresh()->load('template')->loadCount('mails'))], 202);
    }

    private function find(string $template): MailTemplate
    {
        return Records::findOrFail(MailTemplate::query(), $template, 'template');
    }

    /** @return array<string, mixed> */
    private function presentTemplate(MailTemplate $t, bool $contents = false): array
    {
        $data = ['id' => (int) $t->getKey(), 'name' => $t->label(), 'group' => $t->groupKey(), 'category' => $t->category, 'audience' => $t->audience, 'version' => $t->version, 'active' => (bool) $t->getAttribute('active')];

        $content = $contents ? $t->contents()->first() : null;

        return $contents ? $data + ['subject' => $content?->subject, 'html' => $content?->html, 'text' => $content?->text] : $data;
    }

    /** @return array<string, mixed> */
    private function presentMailing(Mailing $m): array
    {
        return ['id' => $m->id, 'name' => $m->name, 'template' => $m->getAttribute('mail_template_id'), 'template_name' => $m->template?->label(), 'status' => $m->status, 'routing' => $m->routing, 'one_per_family' => $m->one_per_family, 'newsletter' => $m->is_newsletter,
            'combine' => $m->recipients['combine'] ?? 'or', 'by_email' => $m->by_email, 'by_post' => $m->by_post, 'scheduled_at' => LocalTime::iso($m->scheduled_at), 'mails_count' => (int) $m->getAttribute('mails_count')];
    }
}
