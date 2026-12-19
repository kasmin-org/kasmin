<?php

namespace App\Support\People;

use App\Models\ApiToken;
use App\Models\Consent;
use App\Models\Group;
use App\Models\GroupRoleAssignment;
use App\Models\Membership;
use App\Models\Participation;
use App\Models\Person;
use App\Models\PersonFieldValue;
use App\Models\RoleAssignment;
use App\Support\Api\ApiContext;
use App\Support\LocalTime;
use App\Support\System\DueOnce;
use App\Support\System\TimeBudget;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Groups with rules at once (G3 / 3A, 0.50): every change that a rule can read – the person (birth date, anonymised), a
 * membership, a registration, a role, a group kept by hand, a value of a custom field – marks the person. At the end of
 * the request (after the action of a page, after the response of REST and MCP, at the end of a command) the groups with
 * rules are recalculated for the marked people only, in the order of their dependencies (GroupMembers::ordered()), after
 * the transaction is committed – never inside one that may still fail. Many changes in one request (import, invoice run,
 * mass actions) are recalculated once at the end, not per row.
 *
 *   change ──► mark(person) ──► … more changes … ──► end of the request ──► flush()
 *                                                                          │ after commit
 *                                                                          ▼
 *                     for 200 people at a time: every group with rules, in order ("is in group X" after X)
 *                                                                          │ joins / leaves run their automations,
 *                                                                          ▼ which may mark more people
 *                                                   again for the newly marked (at most 3 rounds, then the
 *                                                   normal hourly run of the cron job – 14B)
 *
 * Within a request with a time limit the recalculation takes at most SECONDS (5 s: after an import block of 20 s the
 * request ends after 25 of the hoster's 30 s); what is left is handed over to the cron job: its hourly recalculation of all
 * groups runs at its next call. The hourly run stays for limits that move with the date (age, "running today", past
 * events) and as a safety net.
 */
class RuleGroupRefresh
{
    /** People recalculated together (one query per group and block; 200 people with their relations need about 4 MB). */
    public const CHUNK = 200;

    /**
     * Automations of groups that change other people: so many rounds at most, then the normal hourly run of the cron job
     * takes over (14B) – not its next call, so automations that keep triggering each other (a mistake in their settings)
     * run and send their mails at most once an hour, not at every call of the cron job.
     *
     *   round 1: joins R ─► automation: into M     round 2: leaves R ─► automation: out of M
     *   round 3: joins R ─► into M                 round 4: not here ─► the hourly run (which again stops after 3)
     */
    public const ROUNDS = 3;

    /** At most this long in a request or a cron call with a time limit (seconds). */
    public const SECONDS = 5.0;

    /** Tests: a fixed time instead of SECONDS (0 hands everything over at once); null: as in production. */
    public static ?float $seconds = null;

    /** @var array<int, true> person id => marked */
    private array $pending = [];

    private bool $running = false;

    /** @var array{ApiToken, string}|null token and way of the request that changed the people: the automations at its end still act for it (HeldMails, N11) */
    private ?array $actor = null;

    /** Number of people handed over to the cron job in this process (tests, the message of the import). */
    public int $handedOver = 0;

    /**
     * Notes people whose groups with rules are to be recalculated at the end of the request.
     *
     * @param  int|iterable<int|string|null>  $ids
     */
    public function mark(int|iterable $ids): void
    {
        $token = ApiContext::token();
        foreach (is_int($ids) ? [$ids] : $ids as $id) {
            if ($id !== null && (int) $id > 0) {
                $this->pending[(int) $id] = true;
                $this->actor = $token !== null ? [$token, ApiContext::viaMcp() ? 'mcp' : 'api'] : $this->actor;
            }
        }
    }

    /** @return list<int> the people marked and not yet recalculated */
    public function pending(): array
    {
        return array_keys($this->pending);
    }

    /** Drops what is marked (tests that make data without the requests that would recalculate it). */
    public function forget(): void
    {
        $this->pending = [];
    }

    /**
     * Recalculates the groups with rules of the marked people – at once, or when the transaction that is open now is
     * committed (a rolled back one leaves them marked for the end of the request). Never throws: a problem is reported and
     * the cron job recalculates everybody at its next call.
     */
    public function flush(): void
    {
        if ($this->pending === [] || $this->running) {
            return;
        }
        DB::afterCommit(fn () => $this->run());
    }

    /** Number of people who joined or left a group. */
    private function run(): int
    {
        if ($this->pending === [] || $this->running) {
            return 0;
        }
        $this->running = true;
        $changes = 0;
        $previous = [ApiContext::token(), ApiContext::viaMcp() ? 'mcp' : 'api'];
        [$token, $way] = $this->actor ?? $previous;
        ApiContext::set($token, $way === 'mcp');
        try {
            $until = self::until();
            $members = app(GroupMembers::class);
            for ($round = 1; ($ids = $this->take()) !== []; $round++) {
                if ($round > self::ROUNDS) {
                    // Automations that keep changing people: the hourly run goes on, not this request nor the next call.
                    $this->handOver($ids, soon: false);

                    break;
                }
                $groups = GroupMembers::ordered(Group::query()->whereIn('kind', GroupMembers::RULE_KINDS)->get());
                if ($groups->isEmpty()) {
                    break;
                }
                $chunks = array_chunk($ids, self::CHUNK);
                foreach ($chunks as $i => $chunk) {
                    if ($until !== null && microtime(true) >= $until) {
                        $this->handOver([...array_merge(...array_slice($chunks, $i)), ...$this->take()]);

                        return $changes;
                    }
                    foreach ($groups as $group) {
                        [$joined, $left] = DB::transaction(fn () => $members->refreshPeople($group, $chunk));
                        $changes += $joined + $left;
                    }
                }
            }
        } catch (Throwable $e) {
            report($e);
            $this->handOver($this->take());
        } finally {
            $this->pending = [];
            $this->running = false;
            $this->actor = null;
            ApiContext::set($previous[0], $previous[1] === 'mcp');
        }

        return $changes;
    }

    /**
     * The marked people, no longer marked (automations of the groups may mark them again).
     *
     * @return list<int>
     *
     * @phpstan-impure
     */
    private function take(): array
    {
        $ids = array_keys($this->pending);
        $this->pending = [];

        return $ids;
    }

    /**
     * The end of the time for the recalculation, null without a limit (the command line without a cron call). Within a call
     * of the cron job never after the end of its shared budget (a task that used it up hands everything over at once).
     */
    private static function until(): ?float
    {
        if (self::$seconds !== null) {
            return microtime(true) + self::$seconds;
        }
        $deadline = TimeBudget::deadline();
        if ((int) ini_get('max_execution_time') <= 0 && $deadline === null) {
            return null;
        }

        return min(microtime(true) + self::SECONDS, $deadline ?? INF);
    }

    /**
     * @param  list<int>  $ids
     * @param  bool  $soon  at the next call of the cron job (what did not fit into the time); false: at its hourly run
     */
    private function handOver(array $ids, bool $soon = true): void
    {
        if ($ids === []) {
            return;
        }
        $this->handedOver += count($ids);
        if (! $soon) {
            Log::info('Groups with rules: automations keep changing '.count($ids).' people; the hourly run of the cron job goes on.');

            return;
        }
        try {
            DueOnce::soon('kasmin:groups:update');
        } catch (Throwable $e) {
            report($e);
        }
        Log::info('Groups with rules: '.count($ids).' people left for the next call of the cron job.');
    }

    /**
     * What marks a person (AppServiceProvider). Changes through the query builder (imports, merging) mark their people
     * themselves.
     */
    public static function listen(): void
    {
        $mark = function (Model $model): void {
            app(self::class)->mark([$model->getAttribute('person_id'), $model->getOriginal('person_id')]);
        };
        foreach ([Membership::class, Participation::class, RoleAssignment::class, PersonFieldValue::class] as $class) {
            $class::saved($mark);
            $class::deleted($mark);
        }
        Consent::created(function (Consent $consent) use ($mark): void { // subscribed to the newsletter or unsubscribed (N11)
            if ($consent->getAttribute('kind') === 'newsletter') {
                $mark($consent);
            }
        });
        Person::created(function (Person $person): void {
            app(self::class)->mark((int) $person->id);
        });
        Person::updated(function (Person $person): void {
            if ($person->wasChanged(['birth_date', 'anonymised_at'])) {
                app(self::class)->mark((int) $person->id);
            }
        });
        // Roles through a group (V17): every member may now fit a rule "has role" or no longer.
        $groupMembers = function (GroupRoleAssignment $assignment): void {
            app(self::class)->mark(self::membersOf((int) $assignment->getAttribute('group_id')));
        };
        GroupRoleAssignment::saved($groupMembers);
        GroupRoleAssignment::deleted($groupMembers);
        // A deleted group: its members leave it, groups with the rule "is in group X" follow.
        Group::deleting(function (Group $group): void {
            app(self::class)->mark(self::membersOf((int) $group->id));
        });
    }

    /** @return list<int> the members of a group today */
    private static function membersOf(int $groupId): array
    {
        return array_values(DB::table('group_memberships')->where('group_id', $groupId)
            ->where(fn ($q) => $q->whereNull('ends_on')->orWhereDate('ends_on', '>=', LocalTime::today()->toDateString()))
            ->pluck('person_id')->map(fn ($id) => (int) $id)->unique()->all());
    }
}
