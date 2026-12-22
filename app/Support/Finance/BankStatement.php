<?php

namespace App\Support\Finance;

use App\Models\Account;
use App\Support\Accounting\BankReconciliation;
use App\Support\Settings;
use Illuminate\Database\Eloquent\Collection;

/**
 * The export of a bank account (CSV or XLSX), taken in by the admin interface, REST and MCP in the same way: in which columns the
 * date, the amount … are, to which bank account it belongs, and how long one request may take.
 *
 * @phpstan-type Layout array{date?: int, amount?: int, reference?: int, name?: int, iban?: int, skip_rows: int, delimiter: string, date_format: string}
 */
final class BankStatement
{
    /** Folder of the uploaded statements; a file is deleted as soon as it is taken in. */
    public const string UPLOADS = 'bank-imports';

    /** Largest file in kilobytes. */
    public const int MAX_KB = 10240;

    public const array COLUMNS = ['date', 'amount', 'reference', 'name', 'iban'];

    public const array DELIMITERS = [';', ',', "\t"];

    /** The ways a date is written, each with an example. */
    public const array DATE_FORMATS = ['d.m.Y' => '31.12.2027', 'Y-m-d' => '2027-12-31', 'd/m/Y' => '31/12/2027', 'm/d/Y' => '12/31/2027'];

    /**
     * Where everything was in the file taken in last by the interface; columns are counted from 1.
     *
     * @return Layout
     */
    public static function layout(): array
    {
        $saved = json_decode((string) Settings::get('bank_import_mapping'), true);
        $saved = is_array($saved) ? $saved : ['date' => 1, 'amount' => 2, 'reference' => 3, 'name' => 4, 'iban' => 5];

        return self::with([], $saved);
    }

    /**
     * The layout with other values; null takes a column away.
     *
     * @param  array<array-key, mixed>  $base
     * @param  array<array-key, mixed>  $values
     * @return Layout
     */
    public static function with(array $base, array $values): array
    {
        $values += $base;
        $layout = [
            'skip_rows' => is_numeric($values['skip_rows'] ?? null) ? (int) $values['skip_rows'] : 1,
            'delimiter' => is_string($values['delimiter'] ?? null) && in_array($values['delimiter'], self::DELIMITERS, true) ? $values['delimiter'] : ';',
            'date_format' => is_string($values['date_format'] ?? null) && isset(self::DATE_FORMATS[$values['date_format']]) ? $values['date_format'] : 'd.m.Y',
        ];
        foreach (self::COLUMNS as $column) {
            if (is_numeric($values[$column] ?? null) && (int) $values[$column] > 0) {
                $layout[$column] = (int) $values[$column];
            }
        }

        return $layout;
    }

    /** @param  Layout  $layout  what the interface proposes next time */
    public static function remember(array $layout): void
    {
        Settings::set('bank_import_mapping', (string) json_encode($layout));
    }

    /**
     * Takes in a file; $bank: the bank account it belongs to, null the standard one. Stops after $seconds; the lines left are in
     * "remaining", and the same file goes on where it stopped (Payments::import).
     *
     * @param  Layout  $layout
     * @return array{imported: int, matched: int, suggested: int, duplicates: int, outgoing: int, outgoing_matched: int, remaining: int, ambiguous: int}
     */
    public static function import(string $path, string $name, array $layout, ?Account $bank = null, bool $quiet = false): array
    {
        $mapping = ['skip_rows' => $layout['skip_rows'], 'delimiter' => $layout['delimiter'], 'date_format' => $layout['date_format']];
        foreach (self::COLUMNS as $column) {
            if (isset($layout[$column])) {
                $mapping[$column] = $layout[$column] - 1; // counted from 0 in the import
            }
        }

        return app(Payments::class)->import($path, $name, $mapping, $bank !== null ? BankReconciliation::importName($bank) : null, self::seconds(), $quiet);
    }

    /** @return Collection<int, Account> the active bank accounts */
    public static function banks(): Collection
    {
        return Account::query()->where('money', 'bank')->where('active', true)->orderBy('sort')->orderBy('name')->get();
    }

    /**
     * How long one import may run: two thirds of the time limit of PHP (30 s at most web hosters: 20 s), 40 s without a
     * limit (a proxy in front of PHP usually waits 60 s). The rest of a long statement follows with the next upload.
     */
    public static function seconds(): float
    {
        $limit = (int) ini_get('max_execution_time');

        return $limit > 0 ? max(5.0, $limit * 2 / 3) : 40.0;
    }
}
