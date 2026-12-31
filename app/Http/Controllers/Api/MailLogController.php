<?php

namespace App\Http\Controllers\Api;

use App\Models\ContactPoint;
use App\Models\MailAccount;
use App\Models\MailTemplate;
use App\Models\MailTemplateVersion;
use App\Models\OutgoingMail;
use App\Support\Mail\BadAddresses;
use App\Support\Mail\Direct\CheckResult;
use App\Support\Mail\Direct\DirectMonitor;
use App\Support\Mail\Direct\DirectReport;
use App\Support\Mail\MailLinks;
use App\Support\Records\Records;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Versions of mail templates, the mail log, addresses that do not work and who sends. Scopes: mail:read, mail:write.
 * The sender is part of the mail account and is read only here: only an administrator changes it, in the admin interface.
 * Passwords and keys of mail accounts are never part of an answer, and mails are returned as stored: without personal login links.
 */
class MailLogController extends ApiController
{
    /** The versions of a template, newest first, each with its subject and text. */
    public function versions(string $template): JsonResponse
    {
        $this->scope('mail:read');
        $versions = $this->template($template)->versions()->with('changedBy')->get();

        return response()->json(['data' => $versions->map(fn (MailTemplateVersion $v): array => [
            'version' => $v->version, 'created_at' => $v->created_at->toIso8601String(), 'changed_by' => $v->changedBy?->fullName(),
        ] + $v->text())->values()]);
    }

    /** Makes the contents of an earlier version the current ones; this is a new version, nothing is lost. */
    public function restoreVersion(string $template, int $version): JsonResponse
    {
        $this->scope('mail:write');
        $model = $this->template($template);
        $model->restoreVersion($model->versions()->where('version', $version)->firstOrFail());
        $model->refresh();

        return response()->json(['data' => [
            'id' => (int) $model->getKey(), 'name' => $model->label(), 'version' => $model->version, 'restored' => $version,
            'subject' => $model->subject, 'html' => $model->html,
        ]]);
    }

    /**
     * The mail log, newest first; filter by status (held, queued, paused, sending, sent, failed, bounced,
     * cancelled) and person. In pages. The text is the stored one: a personal login link is only made
     * when a mail is sent and is never part of this answer.
     */
    public function outgoing(Request $request): JsonResponse
    {
        $this->scope('mail:read');
        $data = $request->validate(['status' => ['sometimes', 'nullable', Rule::in(OutgoingMail::STATUSES)], 'person' => ['sometimes', 'nullable', 'string']]);
        $person = isset($data['person']) ? $this->person($data['person']) : null;
        $page = OutgoingMail::query()->with('person')
            ->when($data['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
            ->when($person !== null, fn ($q) => $q->where('person_id', $person?->id))
            ->orderByDesc('id')->paginate($this->perPage());

        return response()->json(['data' => $page->getCollection()->map(fn (OutgoingMail $m) => [
            'id' => $m->id, 'to' => $m->to_address, 'to_name' => $m->to_name, 'person' => $m->person?->public_id, 'subject' => $m->subject, 'text' => self::withoutPersonalLinks($m->text),
            'kind' => $m->kind, 'status' => $m->status, 'mailing' => $m->mailing_id, 'created_at' => $m->getAttribute('created_at')?->toIso8601String(),
            'sent_at' => $m->sent_at?->toIso8601String(), 'error' => $m->getAttribute('last_error'),
        ])->values(), 'meta' => ['total' => $page->total(), 'page' => $page->currentPage(), 'last_page' => $page->lastPage()]]);
    }

    /**
     * E-mail addresses that came back as not existing, newest first. "marked_by_mistake": the answer speaks of the sender or the mail, not of the
     * address (until 0.66.2 such an answer marked it); they can be cleared.
     */
    public function badAddresses(): JsonResponse
    {
        $this->scope('mail:read');
        $points = ContactPoint::query()->where('type', 'email')->whereNotNull('bounced_at')->with('person')->orderByDesc('bounced_at')->limit(500)->get();

        return response()->json(['data' => $points->map(fn (ContactPoint $c) => $this->presentBad($c))->values()]);
    }

    /** The address works again: mails are sent to it as before. */
    public function clearBadAddress(int $address): JsonResponse
    {
        $this->scope('mail:write');
        $point = ContactPoint::query()->where('type', 'email')->whereNotNull('bounced_at')->with('person')->findOrFail($address);
        app(BadAddresses::class)->clear($point);

        return response()->json(['data' => $this->presentBad($point->refresh())]);
    }

    /**
     * Who sends the mails of the installation: from name and address, reply-to and the name of the mail account (null while
     * there is no account), whether they go through a mail server ("smtp") or directly to the recipients ("direct"), and for direct delivery what the
     * last checks found (null: not checked yet). Read only: the sender is part of the mail account, which only an administrator changes in the
     * admin interface – an API token could otherwise send every reply of the families to another address.
     */
    public function sender(): JsonResponse
    {
        $this->scope('mail:read');
        $account = MailAccount::main();

        return response()->json(['data' => $account === null ? null : [
            'from_name' => $account->from_name, 'from_address' => $account->from_address, 'reply_to' => $account->reply_to, 'mail_account_name' => $account->name,
            'delivery' => $account->delivery, 'signs_with_dkim' => $account->signs(), 'direct_delivery' => $account->isDirect() ? $this->presentReport($account->directReport()) : null,
        ]]);
    }

    /**
     * Checks direct delivery again, as the button on the page E-mail sending: port 25, the name of the server, MX, SPF, DKIM and DMARC. Takes up to
     * 20 seconds; no mail is sent. When the DKIM record is found, Kasmin signs its mails from then on. 409 while mails go through a mail server.
     */
    public function checkSending(DirectMonitor $monitor): JsonResponse
    {
        $this->scope('mail:write');
        $account = MailAccount::main();
        if ($account === null || ! $account->isDirect()) {
            return response()->json(['message' => __('mail_check.not_direct')], 409);
        }
        $report = $monitor->refresh($account);

        return response()->json(['data' => ['signs_with_dkim' => $account->signs()] + ($this->presentReport($report) ?? [])]);
    }

    /** @return array<string, mixed>|null null: not checked yet */
    private function presentReport(?DirectReport $report): ?array
    {
        return $report === null ? null : [
            'can_send' => $report->canSend(), 'checked_at' => $report->checkedAt()->toIso8601String(),
            'checks' => array_map(fn (CheckResult $result): array => [
                'check' => $result->check, 'status' => $result->status, 'code' => $result->code, 'message' => trim($result->sentence().' '.$result->advice()), 'notes' => $result->hints(),
                'found' => $result->found, 'record_name' => $result->proposal?->name, 'record_value' => $result->proposal?->value(),
            ], $report->results()),
        ];
    }

    /**
     * Stored mails only hold a placeholder instead of a personal link (MailLinks). Should a link with a real
     * token ever be stored, it is replaced by the placeholder here as well.
     */
    public static function withoutPersonalLinks(string $text): string
    {
        return (string) preg_replace('#/login/link/(?!'.preg_quote(MailLinks::PLACEHOLDER, '#').'(?![A-Za-z0-9_-]))[^\s"\'<>)\]]+#', '/login/link/'.MailLinks::PLACEHOLDER, $text);
    }

    private function template(string $template): MailTemplate
    {
        return Records::findOrFail(MailTemplate::query(), $template, 'template');
    }

    /** @return array<string, mixed> */
    private function presentBad(ContactPoint $c): array
    {
        return [
            'id' => (int) $c->getKey(), 'address' => $c->value, 'person' => $c->person?->public_id, 'name' => $c->person?->fullName(),
            'bounced_at' => $c->bounced_at?->toIso8601String(), 'reason' => $c->getAttribute('bounce_reason'),
            'marked_by_mistake' => BadAddresses::isWronglyMarked($c),
        ];
    }
}
