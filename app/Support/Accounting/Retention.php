<?php

namespace App\Support\Accounting;

use App\Models\ExpenseClaim;
use App\Models\JournalEntry;
use App\Models\Period;
use App\Support\Audit\Audit;
use App\Support\LocalTime;
use App\Support\Settings;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Retention of receipt files and IBAN copies, in the accounting settings:
 * - receipt files – the photos and PDFs of expense claims that are done (paid, donated or rejected)
 *   and of typed bookings – are kept for a number of years (default 7), counted from the end of the calendar
 *   year in which the accounting period of their booking ends (as the legal retention of accounting documents);
 * - the IBAN copied into a claim at a bank payout is deleted once the bank statement confirms the payout (the bank
 *   reconciliation matched a line with it), at the latest a number of days after the payout (default 60);
 * - each can be switched off: kept for good.
 * Only the files and the IBAN copies are deleted, never bookings, amounts or texts. The nightly run deletes; a change
 * that lets it delete more than before needs a confirmation (the typed sentence, or confirm via REST and MCP).
 */
final class Retention
{
    public const string RECEIPT_YEARS = 'retention_receipt_years';

    public const string IBAN_DAYS = 'retention_iban_days';

    /** The stored value of a period that is switched off. */
    public const string NEVER = 'never';

    /** Claims whose receipt is no longer needed for a decision or a payout. */
    public const array DONE = ['paid', 'donated', 'rejected'];

    /** The folders of receipt files (expense claims, typed bookings): nothing outside them is ever deleted. */
    public const array FOLDERS = [ExpenseClaims::RECEIPTS, 'receipts'];

    /** Whether a stored path lies in one of the folders of receipt files (no way out of them). */
    public static function inFolders(string $path): bool
    {
        return Journal::isReceiptFile($path, self::FOLDERS);
    }

    /** Years receipt files are kept, or null: kept for good (also for a value that is not a number of years). */
    public static function receiptYears(): ?int
    {
        $value = (string) Settings::get(self::RECEIPT_YEARS);

        return ctype_digit($value) && (int) $value >= 1 ? (int) $value : null;
    }

    /** Days IBAN copies are kept after the payout, or null: kept for good. */
    public static function ibanDays(): ?int
    {
        $value = (string) Settings::get(self::IBAN_DAYS);

        return ctype_digit($value) ? (int) $value : null;
    }

    /**
     * The last day a receipt booked on that day is kept: the end of the calendar year in which its period ends (without a
     * period: in which it was booked), plus the years. The nightly run of the day after deletes it.
     */
    public static function keptUntil(Carbon $booked, int $years): Carbon
    {
        $end = Period::of($booked)->ends_on ?? $booked;

        return $end->copy()->endOfYear()->addYears($years)->startOfDay();
    }

    /** The day a claim counts as booked: its latest booking, the payout or the receipt date. */
    private function bookedOn(ExpenseClaim $claim): Carbon
    {
        $dates = JournalEntry::query()->where('source_type', $claim->getMorphClass())->where('source_id', $claim->id)->pluck('date')
            ->map(fn ($date) => Carbon::parse($date))->push($claim->date);
        if ($claim->paid_on !== null) {
            $dates->push($claim->paid_on);
        }

        return $dates->max() ?? $claim->date;
    }

    /**
     * The receipt files the nightly run deletes with this number of years (null: none).
     *
     * @return array{claims: Collection<int, ExpenseClaim>, entries: Collection<int, JournalEntry>}
     */
    public function receiptsDue(?int $years, ?Carbon $today = null): array
    {
        if ($years === null) {
            return ['claims' => collect(), 'entries' => collect()];
        }
        $today = ($today ?? LocalTime::today())->copy()->startOfDay();
        $younger = $today->copy()->subYears($years)->toDateString(); // nothing younger than the years can be due
        $claims = ExpenseClaim::query()->whereNotNull('receipt_path')->whereIn('status', self::DONE)->whereDate('date', '<', $younger)->orderBy('id')->get()
            ->filter(fn (ExpenseClaim $claim) => self::inFolders((string) $claim->receipt_path) && $today->gt(self::keptUntil($this->bookedOn($claim), $years)))->values();
        $entries = JournalEntry::query()->whereNotNull('receipt_path')->whereIn('kind', Journal::TYPED)->whereDate('date', '<', $younger)->orderBy('id')->get()
            ->filter(fn (JournalEntry $entry) => self::inFolders((string) $entry->receipt_path) && $today->gt(self::keptUntil($entry->date, $years)))->values();

        // A file that another claim or typed booking still needs stays until all of them are due (paths compared in PHP:
        // MariaDB compares text without upper and lower case).
        $paths = $claims->pluck('receipt_path')->merge($entries->pluck('receipt_path'))->unique()->values()->all();
        if ($paths === []) {
            return ['claims' => $claims, 'entries' => $entries];
        }
        $dueClaims = $claims->pluck('id')->all();
        $dueEntries = $entries->pluck('id')->all();
        $kept = ExpenseClaim::query()->whereIn('receipt_path', $paths)->whereNotIn('id', $dueClaims)->pluck('receipt_path')
            ->merge(JournalEntry::query()->whereIn('receipt_path', $paths)->whereIn('kind', Journal::TYPED)->whereNotIn('id', $dueEntries)->pluck('receipt_path'))
            ->filter(fn ($path) => in_array($path, $paths, true))->unique()->all();

        return [
            'claims' => $claims->reject(fn (ExpenseClaim $claim) => in_array($claim->receipt_path, $kept, true))->values(),
            'entries' => $entries->reject(fn (JournalEntry $entry) => in_array($entry->receipt_path, $kept, true))->values(),
        ];
    }

    /** The days IBAN copies are kept at the latest when nothing else is chosen. */
    public const int IBAN_DEFAULT_DAYS = 60;

    /**
     * The IBAN copies the nightly run deletes with this number of days (null: none): those whose payout a line of the bank
     * statement confirms (the money has arrived, the copy is no longer needed to check it), and at the latest those
     * paid out more than the days ago – counted from the day the payout was recorded, not from the day of the payout typed
     * in, which can lie in the past: 0 deletes it in the night after.
     *
     * @return Collection<int, ExpenseClaim>
     */
    public function ibansDue(?int $days, ?Carbon $today = null): Collection
    {
        if ($days === null) {
            return collect();
        }
        $today = ($today ?? LocalTime::today())->copy()->startOfDay();
        $claim = (new ExpenseClaim)->getMorphClass();

        return ExpenseClaim::query()->where('status', 'paid')->whereNotNull('iban')->whereNotNull('paid_at')
            ->where(fn ($q) => $q->where('paid_at', '<', $today->copy()->subDays($days))
                ->orWhereExists(fn ($e) => $e->selectRaw('1')->from('journal_entries')->join('outgoing_payment_entries', 'outgoing_payment_entries.journal_entry_id', '=', 'journal_entries.id')
                    ->where('journal_entries.kind', 'expense_payout')->where('journal_entries.source_type', $claim)->whereColumn('journal_entries.source_id', 'expense_claims.id')
                    // The payout of now: one that came back stays confirmed by its line, but it did not pay this IBAN.
                    ->whereNull('journal_entries.reverses_id')
                    ->whereNotExists(fn ($r) => $r->selectRaw('1')->from('journal_entries as reversals')->whereColumn('reversals.reverses_id', 'journal_entries.id'))))
            ->orderBy('id')->get();
    }

    /**
     * What the nightly run deletes with these periods.
     *
     * @return array{receipts: int, ibans: int}
     */
    public function due(?int $years, ?int $days): array
    {
        $receipts = $this->receiptsDue($years);

        return ['receipts' => $receipts['claims']->count() + $receipts['entries']->count(), 'ibans' => $this->ibansDue($days)->count()];
    }

    /**
     * What the nightly run deletes with these periods, when that is more than with the saved ones – then the change needs
     * a confirmation; null when it does not.
     *
     * @return array{receipts: int, ibans: int}|null
     */
    public function needsConfirmation(?int $years, ?int $days): ?array
    {
        $after = $this->due($years, $days);
        if ($after['receipts'] === 0 && $after['ibans'] === 0) {
            return null;
        }
        $before = $this->due(self::receiptYears(), self::ibanDays());

        return $after['receipts'] > $before['receipts'] || $after['ibans'] > $before['ibans'] ? $after : null;
    }

    /** Whether there are IBAN copies of paid claims, which the nightly run deletes some day – also after expense claims were switched off. */
    public static function ibansStored(): bool
    {
        return ExpenseClaim::query()->where('status', 'paid')->whereNotNull('iban')->exists();
    }

    /** "38 receipt files and 12 IBAN copies", in the language of the interface. */
    public static function counts(int $receipts, int $ibans): string
    {
        return (string) __('accounting.retention.both', ['receipts' => self::receiptCount($receipts), 'ibans' => self::ibanCount($ibans)]);
    }

    public static function receiptCount(int $count): string
    {
        return trans_choice('accounting.retention.receipt_count', $count, ['count' => $count]);
    }

    public static function ibanCount(int $count): string
    {
        return trans_choice('accounting.retention.iban_count', $count, ['count' => $count]);
    }

    /** The sentence to type to confirm, e.g. "38 receipt files and 12 IBAN copies will be deleted." */
    public static function confirmation(int $receipts, int $ibans): string
    {
        return (string) __('accounting.retention.confirm_sentence', ['what' => self::counts($receipts, $ibans)]);
    }

    /**
     * Saves the periods (null: kept for good). $confirmed: what the person confirmed to be deleted, for the audit log.
     *
     * @param  array{receipts: int, ibans: int}|null  $confirmed
     */
    public function store(?int $years, ?int $days, ?array $confirmed = null): void
    {
        $before = [self::receiptYears(), self::ibanDays()];
        Settings::set(self::RECEIPT_YEARS, $years === null ? self::NEVER : (string) $years);
        Settings::set(self::IBAN_DAYS, $days === null ? self::NEVER : (string) $days);
        if ($before !== [$years, $days]) {
            Audit::record('accounting.retention_changed', null, ['receipt_years' => ['old' => $before[0], 'new' => $years], 'iban_days' => ['old' => $before[1], 'new' => $days]],
                $confirmed !== null ? ['confirmed' => ['receipt_files' => $confirmed['receipts'], 'iban_copies' => $confirmed['ibans']]] : null);
        }
    }

    /**
     * The nightly run: deletes the receipt files and IBAN copies that are due. A claim keeps its date, amount, purpose and
     * bookings; the booking of a claim loses its copy of the file too. Every claim that changes is in the audit log, and
     * the run in one more entry with the numbers.
     *
     * @return array{receipts: int, ibans: int}
     */
    public function run(): array
    {
        $years = self::receiptYears();
        $days = self::ibanDays();
        $due = $this->receiptsDue($years);
        $claims = [];
        foreach ($due['claims'] as $claim) {
            $path = (string) $claim->receipt_path;
            DB::transaction(function () use ($claim, $path) {
                $claim->forceFill(['receipt_path' => null, 'receipt_deleted_at' => now()])->save();
                // The bookings of the claim keep a copy of the path; exactly this path (compared in PHP, see receiptsDue).
                $copies = JournalEntry::query()->where('receipt_path', $path)->get(['id', 'receipt_path'])->filter(fn (JournalEntry $e) => $e->receipt_path === $path)->pluck('id');
                JournalEntry::query()->whereIn('id', $copies)->update(['receipt_path' => null, 'receipt_deleted_at' => now()]);
            });
            Storage::disk('local')->delete($path); // after the database, so that no claim points to a missing file
            $claims[] = $claim->id;
        }
        $entries = [];
        foreach ($due['entries'] as $entry) {
            $path = (string) $entry->receipt_path;
            JournalEntry::query()->whereKey($entry->id)->update(['receipt_path' => null, 'receipt_deleted_at' => now()]);
            Storage::disk('local')->delete($path);
            $entries[] = $entry->id;
        }
        $ibans = [];
        foreach ($this->ibansDue($days) as $claim) {
            $claim->forceFill(['iban' => null])->save();
            $ibans[] = $claim->id;
        }
        $result = ['receipts' => count($claims) + count($entries), 'ibans' => count($ibans)];
        if ($result['receipts'] + $result['ibans'] > 0) {
            Audit::record('accounting.retention_deleted', null, null, ['receipt_files' => $result['receipts'], 'iban_copies' => $result['ibans'], 'receipt_years' => $years,
                'iban_days' => $days, 'expense_claims' => $claims, 'bookings' => $entries, 'iban_claims' => $ibans], 'system');
        }

        return $result;
    }
}
