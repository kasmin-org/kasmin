<?php

namespace App\Support\Finance;

use App\Filament\Resources\Payments\PaymentResource;
use App\Models\NotificationEvent;
use App\Models\Person;
use App\Support\Mail\Notifier;
use Illuminate\Support\Number;

/**
 * Package 05 (review 0.43, G7): a bank import stopped at the time limit of the server leaves an entry at the bell of who
 * uploaded it – "Bank import of 03/12/2026 incomplete, 1,750 rows missing" – that stays until the same file has been imported
 * completely (by anyone); then it is removed. Every upload that stays incomplete updates the number, and a changed number
 * makes the entry unread again (16B). Stored are only the number and a hash of the file with its bank account (to recognise
 * the same file again), never bank data.
 */
class BankImportNotice
{
    /** The notifications of the bell are of this topic (for one person only, not a topic to subscribe to). */
    public const TOPIC = 'bank_import';

    /** The file as the bell knows it: a hash of its content and the bank account – not reversible, no bank data. */
    public static function ref(string $path, ?string $account): string
    {
        return 'bank_import:'.hash('sha256', hash_file('sha256', $path).'|'.($account ?? ''));
    }

    /**
     * "Done" (65B, package 12c): the person removes its own entry – e.g. the bank's export was made again (another file) and
     * imported completely, so the first file will never be finished. Only an entry of this topic and of this person; the entries
     * of the others stay. Removing it twice (a double click) removes it once.
     */
    public static function dismiss(Person $person, int $id): bool
    {
        return NotificationEvent::query()->whereKey($id)->where('person_id', $person->id)->where('topic', self::TOPIC)->delete() > 0;
    }

    /** After an upload: $remaining rows of the file are still to do (0: the file is complete). */
    public function record(string $ref, int $remaining, ?Person $person): void
    {
        if ($remaining <= 0) {
            NotificationEvent::query()->where('ref', $ref)->delete();

            return;
        }
        $open = NotificationEvent::query()->where('ref', $ref)->orderBy('id')->get();
        $since = $open->first()->created_at ?? now();
        $summary = trans_choice('accounting.bank.bell_incomplete', $remaining, ['date' => $since->isoFormat('L'), 'count' => Number::format($remaining)]);
        foreach ($open as $event) {
            // 16B (package 12c): a new number is news – the entry counts as unread again (the bell shows it in its number).
            if ($event->summary !== $summary) {
                $event->forceFill(['summary' => $summary, 'read_at' => null])->save();
            }
        }
        if ($person !== null && $open->doesntContain('person_id', $person->id)) {
            $event = app(Notifier::class)->personal($person, self::TOPIC, $summary, PaymentResource::getUrl());
            $event->forceFill(['ref' => $ref])->save();
        }
    }
}
