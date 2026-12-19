<?php

namespace App\Http\Controllers\Api;

use App\Models\Event;
use App\Models\Mailing;
use App\Models\MailTemplate;
use App\Models\Person;
use App\Support\Api\ApiContext;
use App\Support\LocalTime;
use App\Support\Mail\Letters;
use App\Support\Mail\MailException;
use App\Support\Mail\Mailings;
use App\Support\Mail\Newsletter;
use App\Support\Mail\Placeholders;
use App\Support\Mail\TemplateRenderer;
use App\Support\Records\Records;
use App\Support\Records\UniqueName;
use Closure;
use finfo;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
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

    /**
     * Creates a mail template for mailings, automations and forms. The group says what it is about and which placeholders it has
     * (general – the default –, newsletter, event, form, registration, invoice, membership); the text is checked against them.
     */
    public function createTemplate(Request $request): JsonResponse
    {
        $this->scope('mail:write');
        $request->validate([
            'name' => ['required', 'string', 'max:200', new UniqueName(MailTemplate::query())],
            'group' => ['sometimes', Rule::in(MailTemplate::GROUPS)], 'audience' => ['sometimes', Rule::in(['guardians', 'person', 'both'])],
        ]);
        $template = new MailTemplate(['name' => trim($request->string('name')->toString()), 'group' => $request->string('group', 'general')->toString(), 'audience' => $request->string('audience', 'guardians')->toString()]);
        $template->setContent(...$this->contents($request, $template->groupKey()));

        return response()->json(['data' => $this->presentTemplate($template->refresh(), true)], 201);
    }

    /** Changes the contents of a template; every change is a new version. */
    public function updateTemplate(Request $request, string $template): JsonResponse
    {
        $this->scope('mail:write');
        $model = $this->find($template);
        $contents = $this->contents($request, $model->groupKey());
        $model->keepFirstVersion();
        $model->setContent(...$contents);
        $model->newVersion();

        return response()->json(['data' => $this->presentTemplate($model->refresh(), true)]);
    }

    /**
     * Subject, HTML and text of a template, checked against the placeholders of its group.
     *
     * @return array{string, string, string|null}
     */
    private function contents(Request $request, string $group): array
    {
        $request->validate(['subject' => ['required', 'string', 'max:250'], 'html' => ['required', 'string', 'max:200000'], 'text' => ['nullable', 'string', 'max:200000']]);
        $contents = [$request->string('subject')->toString(), $request->string('html')->toString(), $request->filled('text') ? $request->string('text')->toString() : null];
        $errors = app(TemplateRenderer::class)->validate($contents[0], $contents[1], $contents[2], $group);
        if ($errors !== []) {
            throw ValidationException::withMessages(['html' => $errors]);
        }

        return $contents;
    }

    /** Renders a template with example data, or the given contents without saving them. */
    public function preview(Request $request, string $template): JsonResponse
    {
        $this->scope('mail:read');
        $data = $request->validate(['subject' => ['nullable', 'string', 'max:250'], 'html' => ['nullable', 'string', 'max:200000']]);
        $model = $this->find($template);
        $subject = (string) ($data['subject'] ?? $model->subject);
        $html = (string) ($data['html'] ?? $model->html);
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
        $mailing = Mailing::query()->create($this->mailingAttributes($request));

        return $this->mailingAnswer($mailing, 201);
    }

    /**
     * Changes a draft; what is left out stays as it is, null empties event, groups, people, statuses, documents and scheduled_at. A
     * prepared mailing whose recipients, template or files change is a draft again and has to be prepared once more.
     */
    public function updateMailing(Request $request, int $mailing): JsonResponse
    {
        $this->scope('mail:write');

        return $this->mailingAnswer($this->changing($mailing, fn (Mailing $model) => $model->fill($this->mailingAttributes($request, $model))->save()));
    }

    /** Deletes a mailing that was not sent – a draft or a prepared one – with its prepared mails. */
    public function destroyMailing(int $mailing): JsonResponse
    {
        $this->scope('mail:write');
        $this->changing($mailing, fn (Mailing $model) => $model->delete());

        return response()->json(null, 204);
    }

    /**
     * Attaches a file to a draft: PDF, JPEG or PNG, at most 5 MB, five files per mailing. Send it as multipart/form-data (file), or as
     * JSON with its name in file_name and the file in base64 in content.
     */
    public function attachFile(Request $request, int $mailing): JsonResponse
    {
        $this->scope('mail:write');
        $request->validate([
            'file' => ['required_without:content', 'file', 'max:'.Mailings::MAX_FILE_KB], 'content' => ['required_without:file', 'prohibits:file', 'string', 'max:'.(Mailings::MAX_FILE_KB * 1400)],
            'file_name' => ['required_with:content', 'string', 'max:200'],
        ]);
        $upload = $request->file('file');
        $bytes = $upload instanceof UploadedFile ? $upload->get() : base64_decode($request->string('content')->toString(), true);
        $name = $upload instanceof UploadedFile ? $upload->getClientOriginalName() : $request->string('file_name')->toString();
        // The content decides what the file is, not its name.
        $extension = is_string($bytes) && strlen($bytes) <= Mailings::MAX_FILE_KB * 1024 ? (['application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png'][(string) (new finfo(FILEINFO_MIME_TYPE))->buffer($bytes)] ?? null) : null;
        if ($extension === null) {
            throw ValidationException::withMessages([$upload instanceof UploadedFile ? 'file' : 'content' => ['A PDF, JPEG or PNG file of at most 5 MB, in JSON as base64.']]);
        }

        return $this->mailingAnswer($this->changing($mailing, function (Mailing $model) use ($bytes, $name, $extension): void {
            abort_if(count($model->attachments ?? []) >= Mailings::MAX_FILES, 422, 'A mailing has at most '.Mailings::MAX_FILES.' files.');
            $path = Mailings::ATTACHMENTS.'/'.Mailings::fileName($name, $extension);
            abort_if(Storage::disk('local')->put($path, $bytes) === false, 422, 'The file could not be stored.');
            $model->fill(['attachments' => [...array_values($model->attachments ?? []), $path]])->save();
        }), 201);
    }

    /** Takes a file off a draft again; file is its name as in files of the mailing. */
    public function detachFile(int $mailing, string $file): JsonResponse
    {
        $this->scope('mail:write');

        return $this->mailingAnswer($this->changing($mailing, function (Mailing $model) use ($file): void {
            $left = array_values(array_filter($model->attachments ?? [], fn (string $path): bool => basename($path) !== $file));
            abort_if(count($left) === count($model->attachments ?? []), 404);
            $model->fill(['attachments' => $left])->save();
        }));
    }

    /**
     * Changes a mailing that was not sent; nobody else changes it at the same time, and mails that are being prepared meanwhile are
     * dropped (Mailings::prepare()).
     *
     * @param  Closure(Mailing): mixed  $change
     */
    private function changing(int $id, Closure $change): Mailing
    {
        return DB::transaction(function () use ($id, $change): Mailing {
            $mailing = Mailing::query()->lockForUpdate()->findOrFail($id);
            abort_unless(in_array($mailing->status, ['draft', 'prepared'], true), 422, 'Only a mailing that was not sent can be changed or deleted.');
            $change($mailing);

            return $mailing;
        });
    }

    private function mailingAnswer(Mailing $mailing, int $status = 200): JsonResponse
    {
        return response()->json(['data' => $this->presentMailing($mailing->refresh()->load('template')->loadCount('mails'))], $status);
    }

    /**
     * A mailing as the request describes it: what it leaves out stays as it is, or is the default for a new one.
     *
     * @return array<string, mixed>
     */
    private function mailingAttributes(Request $request, ?Mailing $mailing = null): array
    {
        $needed = $mailing === null ? ['required'] : ['sometimes', 'required'];
        $data = $request->validate([
            'name' => [...$needed, 'string', 'max:200'],
            'template' => $needed,
            'groups' => ['nullable', 'array', 'max:50'], 'groups.*' => ['integer', 'exists:groups,id'],
            'people' => ['nullable', 'array', 'max:1000'], 'people.*' => ['string'],
            'event' => ['nullable', 'string'],
            'statuses' => ['nullable', 'array'], 'statuses.*' => ['string', 'max:20'],
            'documents' => ['nullable', 'array', 'max:20'], 'documents.*' => ['integer', 'exists:event_documents,id'],
            'routing' => ['sometimes', Rule::in(['guardians', 'person', 'both'])],
            'one_per_family' => ['nullable', 'boolean'],
            'combine' => ['nullable', Rule::in(['or', 'and'])], // package 21: groups and event added up (or) or intersected (and)
            'by_email' => ['nullable', 'boolean'], 'by_post' => ['nullable', 'boolean'], // package 21: the ways, at least one
            'scheduled_at' => ['nullable', 'date'],
            'newsletter' => ['nullable', 'boolean'], // R26: only to subscribed people, without recipients to all of them
        ]);
        if ($request->boolean('newsletter') && ! Newsletter::enabled()) {
            throw ValidationException::withMessages(['newsletter' => [(string) __('newsletter.off')]]);
        }
        $newsletter = $request->boolean('newsletter', $mailing !== null && $mailing->is_newsletter);
        // A newsletter goes only by e-mail (R26); otherwise at least one way (126).
        $byEmail = $newsletter || $request->boolean('by_email', $mailing === null || $mailing->by_email);
        $byPost = ! $newsletter && Letters::used() && $request->boolean('by_post', $mailing === null || $mailing->by_post);
        if (! Letters::used() && $request->boolean('by_post')) {
            throw ValidationException::withMessages(['by_post' => [(string) __('letters.switch.off_api')]]);
        }
        if ($newsletter && $request->boolean('by_post')) {
            throw ValidationException::withMessages(['by_post' => [(string) __('admin.mail.by_post_hint')]]);
        }
        if (! $byEmail && ! $byPost) {
            throw ValidationException::withMessages(['by_email' => [(string) __('admin.mail.no_way')]]);
        }
        $before = ($mailing->recipients ?? []) + ['combine' => 'or', 'group_ids' => [], 'event_id' => null, 'statuses' => [], 'person_ids' => []];
        $ids = fn (string $key): array => array_values(array_map(intval(...), array_filter((array) $request->input($key), is_numeric(...))));
        $event = $request->has('event') ? ($request->filled('event') ? Event::query()->where('public_id', $data['event'])->firstOrFail()->id : null) : $before['event_id'];

        return [
            'name' => $data['name'] ?? $mailing?->name, 'mail_template_id' => $this->templateForMailing($request, $mailing, $event !== null)->id,
            'routing' => $data['routing'] ?? $mailing->routing ?? 'guardians', 'one_per_family' => $request->boolean('one_per_family', $mailing === null || $mailing->one_per_family),
            'scheduled_at' => $request->has('scheduled_at') ? LocalTime::parse($data['scheduled_at']) : $mailing?->scheduled_at,
            'is_newsletter' => $newsletter, 'by_email' => $byEmail, 'by_post' => $byPost,
            'document_ids' => $request->has('documents') ? $ids('documents') : $mailing?->document_ids,
            'recipients' => [
                'combine' => $request->filled('combine') ? ($request->input('combine') === 'and' ? 'and' : 'or') : $before['combine'],
                'group_ids' => $request->has('groups') ? $ids('groups') : $before['group_ids'],
                'event_id' => $event,
                'statuses' => $request->has('statuses') ? array_values(array_filter((array) $request->input('statuses'), is_string(...))) : $before['statuses'],
                'person_ids' => $request->has('people') ? Person::query()->whereIn('public_id', $data['people'] ?? [])->whereNull('anonymised_at')->pluck('id')->all() : $before['person_ids'],
            ],
        ];
    }

    /** The template of a mailing: only one whose placeholders a mailing can fill, as in the interface – about an event only with one. */
    private function templateForMailing(Request $request, ?Mailing $mailing, bool $withEvent): MailTemplate
    {
        $template = $request->has('template') ? Records::require(MailTemplate::query(), $request->input('template'), 'template') : $mailing?->template;
        if ($template === null || MailTemplate::forMailings($withEvent)->whereKey($template->getKey())->doesntExist()) {
            throw ValidationException::withMessages(['template' => [(string) __('admin.mail.mailing_templates_hint')]]);
        }

        return $template;
    }

    /** Renders all mails of a draft for review. Nothing is sent. */
    public function prepareMailing(int $mailing): JsonResponse
    {
        $this->scope('mail:write');
        $model = Mailing::query()->findOrFail($mailing);
        abort_unless(in_array($model->status, ['draft', 'prepared'], true), 422, 'Only drafts can be prepared.');
        abort_if($model->is_newsletter && ! Newsletter::enabled(), 422, 'The newsletter is switched off in the settings.');
        try {
            app(Mailings::class)->prepare($model);
        } catch (MailException $e) { // prepared or changed by somebody else at this moment
            abort(409, $e->getMessage());
        }

        return response()->json(['data' => $this->presentMailing($model->refresh()->load('template')->loadCount('mails'))]);
    }

    /** Asks for the approval to send a prepared mailing; sends at once only with approvals:decide. */
    public function releaseMailing(int $mailing): JsonResponse
    {
        $this->scope('mail:write');
        $model = Mailing::query()->findOrFail($mailing);
        abort_unless($model->status === 'prepared', 422, 'Only prepared mailings can be sent.');
        $person = auth()->user();
        try {
            app(Mailings::class)->release($model, $person instanceof Person ? $person : null, ! ApiContext::allows('approvals:decide'));
        } catch (MailException $e) { // prepared again, sent or cancelled by somebody else at this moment
            abort(409, $e->getMessage());
        }

        return response()->json(['data' => $this->presentMailing($model->refresh()->load('template')->loadCount('mails'))], 202);
    }

    private function find(string $template): MailTemplate
    {
        return Records::findOrFail(MailTemplate::query(), $template, 'template');
    }

    /** @return array<string, mixed> */
    private function presentTemplate(MailTemplate $t, bool $contents = false): array
    {
        $data = ['id' => (int) $t->getKey(), 'name' => $t->label(), 'group' => $t->groupKey(), 'audience' => $t->audience, 'version' => $t->version, 'active' => (bool) $t->getAttribute('active')];

        return $contents ? $data + ['subject' => $t->subject, 'html' => $t->html, 'text' => $t->text] : $data;
    }

    /** @return array<string, mixed> */
    private function presentMailing(Mailing $m): array
    {
        return ['id' => $m->id, 'name' => $m->name, 'template' => $m->getAttribute('mail_template_id'), 'template_name' => $m->template?->label(), 'status' => $m->status, 'routing' => $m->routing, 'one_per_family' => $m->one_per_family, 'newsletter' => $m->is_newsletter,
            'combine' => $m->recipients['combine'] ?? 'or', 'by_email' => $m->by_email, 'by_post' => $m->by_post, 'scheduled_at' => LocalTime::iso($m->scheduled_at),
            'files' => array_map(basename(...), array_values($m->attachments ?? [])), 'documents' => array_map(intval(...), array_values($m->document_ids ?? [])), 'mails_count' => (int) $m->getAttribute('mails_count')];
    }
}
