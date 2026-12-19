<?php

namespace App\Support\Mail;

use App\Models\Automation;
use App\Models\Event;
use App\Models\Group;
use App\Models\Mailing;
use App\Models\MailTemplate;
use App\Models\Participation;
use App\Models\Person;
use App\Support\Automations\Engine;
use App\Support\Files\StoredFiles;
use App\Support\People\GroupMembers;
use App\Support\Settings;
use Closure;
use Illuminate\Cache\Lock;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Mailings (MM01–MM08): recipients from groups, event participants and single persons; routing to legal guardians,
 * the person or both; one mail per family; opt-outs respected; prepared mails are held for review and released.
 */
class Mailings
{
    /** Folder of the attachments of mail templates and mailings; a mail carries only files of it or documents of events. */
    public const ATTACHMENTS = 'mail-attachments';

    /** Files of a mailing or template: how many, and the largest in kilobytes. */
    public const int MAX_FILES = 5;

    public const int MAX_FILE_KB = 5120;

    /** The name an attachment is stored under: readable for the recipients, never the name of another file. */
    public static function fileName(string $original, ?string $extension): string
    {
        $name = Str::limit(Str::slug(pathinfo($original, PATHINFO_FILENAME)), 80, '');

        return Str::lower(Str::random(6)).'-'.($name !== '' ? $name : 'file').'.'.$extension;
    }

    public function __construct(private readonly Composer $composer, private readonly GroupMembers $groups) {}

    /**
     * People the mailing is about (before routing).
     *
     * @return Collection<int, Person>
     */
    public function subjects(Mailing $mailing): Collection
    {
        $r = $mailing->recipients;
        // A newsletter without chosen recipients goes to everybody subscribed (R26).
        if ($mailing->is_newsletter && empty($r['person_ids']) && empty($r['group_ids']) && empty($r['event_id'])) {
            return Person::query()->whereIn('id', Newsletter::subscribers())->with(['guardians'])->get();
        }
        $ids = collect($r['person_ids'] ?? []);
        $members = collect();
        if (! empty($r['group_ids'])) {
            foreach (Group::query()->whereIn('id', $r['group_ids'])->get() as $group) {
                $this->groups->update($group);
                $members = $members->merge($this->groups->withSubgroups($group));
            }
        }
        $participants = collect();
        if (! empty($r['event_id'])) {
            $participants = Participation::query()->where('event_id', $r['event_id'])
                ->unless(empty($r['statuses'] ?? []), fn ($q) => $q->whereIn('status', $r['statuses'] ?? []))->pluck('person_id');
        }
        $members = $members->map(fn ($id) => is_numeric($id) ? (int) $id : 0)->unique();
        $participants = $participants->map(fn ($id) => is_numeric($id) ? (int) $id : 0)->unique();
        // Package 21: OR (the default) adds groups and event up; AND takes the participants (with the status filter) who are
        // also in one of the groups. Single people (person_ids) always come in addition.
        $ids = $ids->merge(self::combinesWithAnd($r) ? $participants->intersect($members) : $members->merge($participants));

        return Person::query()->whereIn('id', $ids->unique())->with(['guardians'])->get();
    }

    /**
     * Whether groups and event are combined with AND (package 21): only with both chosen; otherwise there is nothing to
     * intersect and the one chosen counts.
     *
     * @param  array<string, mixed>  $recipients
     */
    public static function combinesWithAnd(array $recipients): bool
    {
        return ($recipients['combine'] ?? 'or') === 'and' && ($recipients['group_ids'] ?? []) !== [] && ($recipients['event_id'] ?? null) !== null;
    }

    /** A letter needs a complete postal address: street, postal code and town (package 21, 125). */
    public static function hasPostalAddress(Person $person): bool
    {
        return $person->getAttribute('anonymised_at') === null && trim((string) $person->street) !== ''
            && trim((string) $person->postal_code) !== '' && trim((string) $person->city) !== '';
    }

    /**
     * The numbers for the preview of the form and the review (package 21): mails, letters, people left out, and the
     * families with two or more children among the recipients (only then "siblings in one mail" means something).
     *
     * @return array{mails: int, letters: int, excluded: int, families: int}
     */
    public function summary(Mailing $mailing): array
    {
        $plan = $this->plan($mailing);
        $letters = count(array_filter($plan['mails'], fn (array $m) => $m['channel'] === 'post'));

        return ['mails' => count($plan['mails']) - $letters, 'letters' => $letters, 'excluded' => count($plan['excluded']), 'families' => $plan['families']];
    }

    /**
     * Final recipients with what each mail is about and its way (mail or post); excluded people with the reason (MM04,
     * MM05, package 21); the number of families with two or more children among the recipients.
     *
     * @return array{mails: list<array{to: Person, children: list<Person>, subjects: list<int>, channel: 'mail'|'post'}>, excluded: list<array{person: Person, reason: string}>, families: int}
     */
    public function plan(Mailing $mailing): array
    {
        $mails = [];
        $excluded = [];
        $template = $mailing->template;
        // The latest choice counts: somebody who subscribed again gets the newsletter again (MM04). Opt-outs per event series and
        // per group count for the mailings to exactly these (CO03).
        $optedOut = $mailing->is_newsletter ? [] : Optouts::people('optout_all');
        // A template of the group newsletter in an ordinary mailing (e.g. while the newsletter is off): who refused the
        // newsletter does not get it.
        if (! $mailing->is_newsletter && $template?->groupKey() === 'newsletter') {
            $optedOut = [...$optedOut, ...Optouts::people('newsletter')];
        }
        // A newsletter (R26) goes only to subscribed people, each to the person itself.
        $subscribed = $mailing->is_newsletter ? Newsletter::subscribers() : null;
        $seriesId = ! empty($mailing->recipients['event_id']) ? Event::query()->whereKey($mailing->recipients['event_id'])->value('event_series_id') : null;
        if ($seriesId !== null) {
            $optedOut = [...$optedOut, ...Optouts::people('optout_series', (int) $seriesId)];
        }
        $groupIds = array_map(intval(...), $mailing->recipients['group_ids'] ?? []);
        // With AND every recipient is in the one group: its opt-out counts as well (package 21).
        if (count($groupIds) === 1 && (empty($mailing->recipients['event_id']) || self::combinesWithAnd($mailing->recipients))) {
            $optedOut = [...$optedOut, ...Optouts::people('optout_group', $groupIds[0])];
        }
        $private = $this->privateSubjects($mailing);
        // The ways (package 21, 126): a newsletter is only e-mail; otherwise e-mail, post or both (both: a mail, else a letter).
        $byEmail = $subscribed !== null || $mailing->by_email !== false;
        $byPost = $subscribed === null && $mailing->by_post !== false && Letters::used();
        if (! $byEmail && ! $byPost) {
            $byEmail = true; // never nothing at all: the form, REST and MCP refuse it anyway, and letters may be switched off since
        }

        $deliveries = [];
        $children = [];
        foreach ($this->subjects($mailing) as $subject) {
            if ($subscribed !== null && ! in_array($subject->id, $subscribed, true)) {
                $excluded[] = ['person' => $subject, 'reason' => 'not_subscribed'];

                continue;
            }
            $route = $subscribed !== null || in_array($subject->id, $private, true) ? 'person' : $mailing->routing;
            $targets = match ($route) {
                'person' => [$subject],
                'both' => array_merge([$subject], $subject->guardians->all()),
                default => $subject->guardians->isNotEmpty() ? $subject->guardians->all() : [$subject],
            };
            foreach ($targets as $target) {
                if (in_array($target->id, $optedOut, true)) {
                    $excluded[] = ['person' => $target, 'reason' => 'opt_out'];

                    continue;
                }
                $email = $target->primaryEmail();
                // To "person and legal guardians" a person without e-mail address gets nothing of its own while its legal
                // guardians get the mailing (as Routing, F4): a child entered without e-mail address is suggested "by post".
                if ($route === 'both' && $target->id === $subject->id && $subject->guardians->isNotEmpty() && $email === null) {
                    $excluded[] = ['person' => $target, 'reason' => 'no_email'];

                    continue;
                }
                $channel = $this->channel($target, $email, $byEmail, $byPost, $subscribed !== null);
                if (! in_array($channel, ['mail', 'post'], true)) {
                    $excluded[] = ['person' => $target, 'reason' => $channel];

                    continue;
                }
                $deliveries[] = [$target, $subject, $channel];
                if ($target->id !== $subject->id) {
                    $children[$target->id][$subject->id] = true;
                }
            }
        }
        $families = count(array_filter($children, fn (array $of) => count($of) >= 2));
        // N3: one mail per person. Only where a family has two or more children among the recipients may the mailing ask for
        // one mail per child ("siblings in one mail" off, 127); otherwise the switch is hidden and does nothing.
        $perChild = ! $mailing->one_per_family && $subscribed === null && $families > 0;
        foreach ($deliveries as [$target, $subject, $channel]) {
            $key = $perChild ? 'p'.$target->id.'-'.$subject->id : 'p'.$target->id;
            $mails[$key] ??= ['to' => $target, 'children' => [], 'subjects' => [], 'channel' => $channel];
            $mails[$key]['subjects'][] = $subject->id;
            if ($target->id !== $subject->id) {
                $mails[$key]['children'][] = $subject;
            }
        }

        return ['mails' => array_values($mails), 'excluded' => $excluded, 'families' => $families];
    }

    /**
     * The way to one recipient, or the reason it is left out (package 21, 125, 126):
     *
     * - e-mail and post (the default): a mail; a letter instead for people "by post" or without e-mail address; without a
     *   complete postal address no letter – a mail if there is an address, else left out ("no_address").
     * - only e-mail: a mail; who has no address or is "by post" is left out ("only_email").
     * - only post: a letter to everybody with a complete postal address, also with an e-mail address; else "no_address".
     * - a newsletter: only e-mail; without address "no_email".
     */
    private function channel(Person $target, ?string $email, bool $byEmail, bool $byPost, bool $newsletter): string
    {
        $letter = $byPost && (! $byEmail || $target->postal_mail || $email === null);
        if ($letter && self::hasPostalAddress($target)) {
            return 'post';
        }
        if ($letter && ($email === null || ! $byEmail)) {
            return 'no_address';
        }
        if ($email === null) {
            return $newsletter || ! Letters::used() ? 'no_email' : 'only_email';
        }
        if (! $byPost && ! $newsletter && $target->postal_mail && Letters::used()) {
            return 'only_email';
        }
        if ($target->contactPoints()->where('type', 'email')->where('value', $email)->whereNotNull('bounced_at')->exists()) {
            return 'bad_address';
        }

        return 'mail';
    }

    /**
     * People who are only recipients because of registrations they made themselves: their legal guardians must not learn of
     * them (PE05a).
     *
     * @return list<int>
     */
    private function privateSubjects(Mailing $mailing): array
    {
        $r = $mailing->recipients;
        if (empty($r['event_id']) || Settings::get('own_registrations') === 'visible') {
            return [];
        }
        $own = Participation::query()->where('event_id', $r['event_id'])->unless(empty($r['statuses'] ?? []), fn ($q) => $q->whereIn('status', $r['statuses'] ?? []))->get()
            ->groupBy('person_id')->filter(fn ($rows) => $rows->every(fn (Participation $p) => $p->isOwn()))->keys()->map(fn ($id) => (int) $id);
        $other = collect($r['person_ids'] ?? []);
        foreach (empty($r['group_ids']) ? [] : Group::query()->whereIn('id', $r['group_ids'])->get() as $group) {
            $other = $other->merge($this->groups->withSubgroups($group));
        }

        return array_values($own->diff($other)->all());
    }

    /**
     * Renders all mails and holds them for review (MM05, MM06). Only one request does it at a time: two would write to everybody twice. Until it is
     * done the mailing is a draft, also when it was prepared before: nobody sends the half of it.
     *
     * @throws MailException while the mailing is being prepared already, or when it was changed or sent meanwhile
     */
    public function prepare(Mailing $mailing): int
    {
        if ($mailing->is_newsletter && ! Newsletter::enabled()) {
            throw new MailException((string) __('newsletter.off'));
        }

        return $this->alone($mailing, function (Closure $still) use ($mailing): int {
            self::refuseUnless($mailing, ['draft', 'prepared']);
            $mailing->forceFill(['status' => 'draft'])->save();
            $count = $this->render($mailing, $still);
            // The mails are for the mailing as it was when they were written: would it be another one now?
            if ($mailing->fresh()?->fill($mailing->only(Mailing::CONTENT))->contentChanged(...Mailing::CONTENT) !== false) {
                $mailing->mails()->where('status', 'held')->delete();
                throw new MailException((string) __('admin.mail.prepare_changed'));
            }
            $mailing->forceFill(['status' => 'prepared', 'prepared_at' => now()])->save();

            return $count;
        });
    }

    /**
     * Runs $work while no other request prepares or sends this mailing. $work calls what it is given again and again when it takes long.
     *
     * @template T
     *
     * @param  Closure(Closure(): void): T  $work
     * @return T
     *
     * @throws MailException while another one is at it
     */
    private function alone(Mailing $mailing, Closure $work): mixed
    {
        // A request that the server has ended leaves its lock behind: it runs out soon after the longest time a request can take.
        $limit = (int) ini_get('max_execution_time');
        $seconds = $limit > 0 ? min(600, max(120, 3 * $limit)) : 600;
        $lock = Cache::lock('mailing-'.$mailing->id, $seconds);
        if ($lock->get() !== true) {
            throw new MailException((string) __('admin.mail.prepare_running'));
        }
        try {
            // The limit of PHP does not count the time the database takes: hundreds of mails can need longer than the lock lives.
            return $work(fn () => $lock instanceof Lock && ! $lock->refresh($seconds) ? throw new MailException((string) __('admin.mail.changed_meanwhile')) : null);
        } finally {
            $lock->release();
        }
    }

    /**
     * The mailing as it is now, not as the page knew it.
     *
     * @param  list<string>  $statuses
     *
     * @throws MailException when it has another status by now: sent, cancelled or prepared again by somebody else
     */
    private static function refuseUnless(Mailing $mailing, array $statuses): void
    {
        if (! in_array($mailing->refresh()->status, $statuses, true)) {
            throw new MailException((string) __('admin.mail.changed_meanwhile'));
        }
    }

    /** @param  Closure(): void  $still  keeps the mailing for this request (alone()) */
    private function render(Mailing $mailing, Closure $still): int
    {
        $mailing->mails()->where('status', 'held')->delete();
        $template = $mailing->template;
        if ($template === null) {
            return 0;
        }
        $count = 0;
        // B3 (N11): a mailing to an event is about the event and the registrations of its recipients.
        $eventId = $mailing->recipients['event_id'] ?? null;
        $event = $eventId === null ? null : Event::query()->whereKey($eventId)->first();
        $registrations = $event === null ? [] : $this->registrations($event, $mailing, $template);
        foreach ($this->plan($mailing)['mails'] as $i => $mail) {
            if ($i % 50 === 49) {
                $still();
            }
            $created = $this->composer->queue($template, $mail['to'], ['children' => $mail['children'], 'event' => $event, 'participations' => array_values(array_intersect_key($registrations, array_flip($mail['subjects'])))],
                $mailing->is_newsletter ? 'newsletter' : 'mailing', 'held', $mailing->id, $this->attachments($mailing) ?: null, $mail['channel'] === 'post');
            if ($created !== null && $mailing->sender_profile_id !== null) {
                $created->forceFill(['sender_profile_id' => $mailing->sender_profile_id])->save();
            }
            $count += $created !== null ? 1 : 0;
        }

        return $count;
    }

    /**
     * Deletes files that were taken off a mailing, or of a mailing that is deleted. A mailing that was sent keeps them: its mails can be
     * sent again.
     *
     * @param  array<array-key, mixed>  $paths
     */
    public static function dropFiles(Mailing $mailing, array $paths): void
    {
        if ($paths === [] || $mailing->mails()->where('status', '!=', 'held')->exists()) {
            return;
        }
        DB::afterCommit(fn () => array_map(fn (mixed $path): bool => StoredFiles::delete($path, self::ATTACHMENTS), $paths));
    }

    /**
     * The registration of each person for the event of the mailing, with the chosen statuses; of several the one that still counts,
     * else the latest. Only for a template that can say something about it.
     *
     * @return array<int, Participation> by person
     */
    private function registrations(Event $event, Mailing $mailing, MailTemplate $template): array
    {
        if (! in_array('registration', MailTemplate::GROUP_FIELDS[$template->groupKey()], true)) {
            return [];
        }
        $result = [];
        $statuses = $mailing->recipients['statuses'] ?? [];
        $all = Participation::query()->where('event_id', $event->id)->with(['person', 'event'])->orderBy('id')->when($statuses !== [], fn ($q) => $q->whereIn('status', $statuses))->get();
        foreach ($all->sortBy(fn (Participation $p): int => in_array($p->status, ['cancelled', 'declined'], true) ? 0 : 1) as $participation) {
            $result[$participation->person_id] = $participation; // the last one wins
        }

        return $result;
    }

    /** @return list<array{file?: string, name?: string, document_id?: int}> */
    private function attachments(Mailing $mailing): array
    {
        $files = array_map(fn (string $path) => ['file' => $path, 'name' => basename($path)], array_values($mailing->attachments ?? []));

        return [...$files, ...array_map(fn ($id) => ['document_id' => (int) $id], array_values($mailing->document_ids ?? []))];
    }

    /** Does this mailing need an approval (MM07)? */
    public function needsApproval(Mailing $mailing): bool
    {
        $limit = Settings::int('mailing_approval_above');

        return $limit > 0 && $mailing->mails()->where('status', 'held')->count() > $limit;
    }

    /**
     * Sends now, or asks for the approval of large mailings. Returns the number of mails, or null while waiting.
     *
     * @throws MailException while the mailing is being prepared, or when it is not prepared (any more)
     */
    public function release(Mailing $mailing, ?Person $by = null, bool $forceApproval = false): ?int
    {
        return $this->alone($mailing, function () use ($mailing, $by, $forceApproval): ?int {
            self::refuseUnless($mailing, ['prepared']);
            $automation = $forceApproval || $this->needsApproval($mailing) ? Automation::query()->where('key', 'mailing_release')->first() : null;
            if ($automation === null && $forceApproval) {
                throw new \RuntimeException('The automation mailing_release is missing.'); // never send without a decision
            }
            if ($automation === null) {
                return $this->handOver($mailing);
            }
            $mailing->forceFill(['status' => 'waiting'])->save();
            app(Engine::class)->trigger($automation, 'manual', null, null, $by ?? new Person, forceApproval: true);

            return null;
        });
    }

    /**
     * Sends a prepared mailing, or one whose approval has come.
     *
     * @throws MailException while the mailing is being prepared, or when it is not prepared (any more)
     */
    public function send(Mailing $mailing): int
    {
        return $this->alone($mailing, function () use ($mailing): int {
            self::refuseUnless($mailing, ['prepared', 'waiting']);

            return $this->handOver($mailing);
        });
    }

    private function handOver(Mailing $mailing): int
    {
        // Letters go to the print queue (V10), mails to the queue of the mail account.
        $letters = $mailing->mails()->where('status', 'held')->where('channel', 'post')->update(['status' => 'print']);
        $count = $letters + $mailing->mails()->where('status', 'held')->update(['status' => 'queued', 'send_after' => $mailing->getAttribute('scheduled_at')]);
        $mailing->forceFill(['status' => 'sending', 'sent_at' => now()])->save();

        return $count;
    }

    /** Stops the mails that are not sent yet (MM08). */
    public function pause(Mailing $mailing): int
    {
        $count = $mailing->mails()->where('status', 'queued')->update(['status' => 'paused']);
        $mailing->forceFill(['status' => 'paused'])->save();

        return $count;
    }

    public function resume(Mailing $mailing): int
    {
        $count = $mailing->mails()->where('status', 'paused')->update(['status' => 'queued']);
        $mailing->forceFill(['status' => 'sending'])->save();

        return $count;
    }

    /** Stops what is not out yet: the mails, and the letters not printed yet (V10, F3) – they never go into the post. */
    public function cancel(Mailing $mailing): void
    {
        $mailing->mails()->where(fn ($q) => $q->whereIn('status', ['held', 'queued', 'paused'])->orWhere(fn ($q) => $q->where('channel', 'post')->where('status', 'print')))
            ->update(['status' => 'cancelled']);
        $mailing->forceFill(['status' => 'cancelled'])->save();
    }
}
