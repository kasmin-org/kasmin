<?php

namespace App\Support\Accounting;

use App\Support\System\DatabaseErrors;
use App\Support\System\TimeBudget;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Throwable;

/**
 * Where a backfill stands (DocumentBookings::backfill()): its steps are asked for in the same order in every block, each a
 * list of documents in a fixed order or one unit of its own (the opening, the deferrals). A walk without a time budget goes
 * through everything at once. With one it stops after the document it is working on when the time is used up, and the
 * next block goes on behind that document – so the bookings get their numbers in the order of one run, however many
 * blocks it takes.
 *
 * Counting, a walk books nothing: it adds up the documents the steps would look at (the "of 560" of the progress).
 */
final class BackfillWalk
{
    /** Documents read with one query. */
    private const int PAGE = 200;

    /** Documents looked at in this block (counting: by all steps). */
    public int $seen = 0;

    /** The number of the step asked for next. */
    private int $asked = 0;

    /** Whether this block has done something: it does one unit at least, whatever the time. */
    private bool $worked = false;

    private bool $stopped = false;

    /** Whether the block stopped because the database was locked by another request (unlessBusy()). */
    public bool $busy = false;

    /** Whether the walk came further than where it began: a document looked at or a unit done. */
    public bool $moved = false;

    /**
     * @param  int  $step  the step the walk goes on with
     * @param  array{0: string|null, 1: int}|null  $after  the last document done of that step: the value of its date column and its id
     * @param  bool  $failedBefore  whether an earlier block of the run could not book a document
     * @param  int|null  $failuresNoted  how many bookings had failed when the run began (DocumentBookings::failuresNoted()); null: when this walk began
     */
    public function __construct(
        private int $step = 0,
        private ?array $after = null,
        private readonly ?TimeBudget $budget = null,
        public readonly bool $failedBefore = false,
        public readonly bool $counting = false,
        public readonly ?int $failuresNoted = null,
    ) {}

    /** A walk that only counts the documents of all steps. */
    public static function count(): self
    {
        return new self(counting: true);
    }

    /**
     * A step that is one unit (it is safe to run again and says itself what is left to do): run as a whole; a block that
     * ends in it starts it again.
     *
     * @param  Closure(): void  $unit
     */
    public function once(Closure $unit): void
    {
        $step = $this->asked++;
        if ($this->counting || ! $this->begins($step)) {
            return;
        }
        try {
            $unit();
        } catch (BackfillPostponed) {
            $this->stopped = $this->busy = true; // the next block starts the unit again

            return;
        }
        $this->worked = $this->moved = true;
        $this->step = $step + 1;
        $this->after = null;
    }

    /**
     * For the error of one document or unit, before it is noted as a failure. A lock in the database – a deadlock, a wait
     * that took too long, a SQLite file another request writes to – is no fault of the document: in a run in blocks the
     * block stops here (each() and once() catch what is thrown) and the next block takes the same document again. A walk
     * without blocks has no next block: there the error stays a failure.
     */
    public function unlessBusy(Throwable $e): void
    {
        if ($this->budget !== null && DatabaseErrors::busy($e)) {
            throw new BackfillPostponed($e);
        }
    }

    /**
     * A step that is a list of documents: $book for every model of the query, in the order of its column $date (null: of
     * the id alone) and then the id. A step without a query has no documents now; it is still asked for, so that the steps
     * keep their numbers.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>|null  $query
     * @param  Closure(TModel): void  $book
     */
    public function each(?Builder $query, ?string $date, Closure $book): void
    {
        $step = $this->asked++;
        if ($this->counting) {
            $this->seen += $query?->count() ?? 0;

            return;
        }
        if (! $this->begins($step)) {
            return;
        }
        $key = $query?->getModel()->getKeyName() ?? 'id';
        do {
            $page = $query === null ? null : self::page(clone $query, $date, $key, $this->after);
            foreach ($page ?? [] as $model) {
                try {
                    $book($model);
                } catch (BackfillPostponed) {
                    $this->stopped = $this->busy = true; // the next block goes on with this document

                    return;
                }
                $this->seen++;
                $this->worked = $this->moved = true;
                $value = $date !== null ? $model->getRawOriginal($date) : null;
                $this->after = [is_scalar($value) ? (string) $value : null, is_numeric($id = $model->getKey()) ? (int) $id : 0];
                if ($this->budget?->over() === true) {
                    $this->stopped = true; // the next block goes on behind this document

                    return;
                }
            }
        } while ($page !== null && $page->count() === self::PAGE);
        $this->step = $step + 1;
        $this->after = null;
    }

    /**
     * The next documents of a step, behind the last one done: a later value of the column the list is sorted by, or the same
     * value and a higher id.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @param  array{string|null, int}|null  $after
     * @return Collection<int, TModel>
     */
    private static function page(Builder $query, ?string $date, string $key, ?array $after): Collection
    {
        if ($after !== null && $date === null) {
            $query->where($key, '>', $after[1]);
        } elseif ($after !== null) {
            $query->where(fn (Builder $q) => $q->where($date, '>', $after[0])->orWhere(fn (Builder $same) => $same->where($date, $after[0])->where($key, '>', $after[1])));
        }
        if ($date !== null) {
            $query->orderBy($date);
        }

        return $query->orderBy($key)->limit(self::PAGE)->get();
    }

    /** Whether the step is to be worked on now: not done by an earlier block, and the time of this block is not used up. */
    private function begins(int $step): bool
    {
        if ($this->stopped || $step < $this->step) {
            return false;
        }
        // A block does one unit at least; after that a new step begins only while there is time.
        if ($this->worked && $this->budget?->over() === true) {
            $this->stopped = true;

            return false;
        }
        if ($step > $this->step) {
            $this->step = $step;
            $this->after = null;
        }

        return true;
    }

    /** Whether every step is done (asked after the backfill went through its steps). */
    public function finished(): bool
    {
        return ! $this->counting && ! $this->stopped;
    }

    /**
     * Where the next block goes on.
     *
     * @return array{step: int, after: array{0: string|null, 1: int}|null}
     */
    public function position(): array
    {
        return ['step' => $this->step, 'after' => $this->after];
    }
}
