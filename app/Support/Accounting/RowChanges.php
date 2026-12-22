<?php

namespace App\Support\Accounting;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * "Change several" of documents of the accounting that book nothing yet (expense claims, the due date of supplier invoices):
 * every record read again and checked, then changed in a transaction of its own; what cannot change is skipped and named
 * with its reason. The admin interface, REST and MCP change through here, so they refuse the same records for the same
 * reasons. The bookings themselves change through LineChanges.
 */
final class RowChanges
{
    /** At most this many records in one go: more would not fit into one request on simple web hosting. */
    public const int MAX = LineChanges::MAX;

    /**
     * @template T of Model
     *
     * @param  iterable<T>  $records
     * @param  Closure(T): ?string  $why  why a record stays as it is, in plain words (null: it changes)
     * @param  Closure(T): mixed|null  $apply  changes one record (inside a transaction); null: only what would happen (dry run)
     * @return array{changed: int, refused: array<string, list<int>>} the ids of the records left as they are, per reason
     */
    public static function run(iterable $records, Closure $why, ?Closure $apply): array
    {
        $changed = 0;
        $refused = [];
        foreach ($records as $record) {
            $id = $record->getKey();
            $id = is_int($id) ? $id : 0;
            $fresh = $record->fresh() ?? $record; // read again: somebody may have changed it meanwhile
            $reason = $why($fresh);
            if ($reason === null && $apply !== null) {
                try {
                    DB::transaction(fn () => $apply($fresh));
                } catch (AccountingException $e) {
                    $reason = $e->getMessage();
                } catch (Throwable $e) {
                    // One record that fails does not stop the others: it is named, without the values of the database.
                    report($e);
                    $reason = (string) __('admin.bulk_edit.failed');
                }
            }
            if ($reason === null) {
                $changed++;
            } else {
                $refused[$reason][] = $id;
            }
        }

        return ['changed' => $changed, 'refused' => $refused];
    }
}
