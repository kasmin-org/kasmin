<?php

namespace App\Support\Accounting;

use App\Models\Account;
use App\Models\JournalEntry;
use App\Support\LocalTime;

/**
 * The simple booking: income or expense, the amount, what it was for (an income or expense account), cash or bank, date,
 * text and receipt – or money moved between two own money accounts (bank to cash box). Without debit and credit: Kasmin
 * makes the two lines. The admin interface (Record a booking → Income or expense), REST and MCP book through here.
 */
class SimpleBooking
{
    /** Money that came in, went out, or moved between two own money accounts. */
    public const array KINDS = ['income', 'expense', 'transfer'];

    public function __construct(private readonly Journal $journal) {}

    /**
     * Books it: $data with kind, amount (cents), account (id), money (id of the bank or cash account), cost_center (id,
     * optional; not for a transfer), date, text, receipt and receipt_path (an uploaded file, optional).
     *
     * @param  array<mixed>  $data
     *
     * @throws AccountingException for an account that does not fit, an amount of nothing, a closed period …
     */
    public function book(array $data): JournalEntry
    {
        return $this->journal->post(self::entry($data), self::lines($data));
    }

    /**
     * What a simple booking can be for: the active income or expense accounts – not the ones Kasmin keeps itself
     * (discounts, depreciation, allocations …); for a transfer the bank and cash accounts.
     *
     * @return array<int, string>
     */
    public static function accounts(string $kind): array
    {
        $query = $kind === 'transfer' ? Account::query()->whereNotNull('money')
            : Account::query()->where('type', $kind === 'income' ? 'income' : 'expense')
                ->where(fn ($query) => $query->whereNull('system_key')->orWhereNotIn('system_key', LineChanges::FIXED_ACCOUNTS));

        return $query->where('active', true)->orderBy('sort')->get()->mapWithKeys(fn (Account $a) => [$a->id => $a->label()])->all();
    }

    /**
     * The booking itself of a simple booking: date, text, receipt.
     *
     * @param  array<mixed>  $data
     * @return array{date: string, text: string, receipt: string|null, receipt_path: string|null}
     */
    public static function entry(array $data): array
    {
        $text = fn (string $key): ?string => is_string($data[$key] ?? null) && $data[$key] !== '' ? $data[$key] : null;

        return ['date' => $text('date') ?? LocalTime::today()->toDateString(), 'text' => $text('text') ?? '', 'receipt' => $text('receipt'), 'receipt_path' => $text('receipt_path')];
    }

    /**
     * The two lines of a simple booking: income – the money account in the debit, the income account in the credit;
     * expense – the other way round; transfer – the money account it goes to in the debit, the one it comes from in the
     * credit. The cost centre belongs to the income or expense line; without one Journal::post() takes the one of its rules.
     *
     * @param  array<mixed>  $data
     * @return list<array{account: int, debit?: int, credit?: int, cost_center?: int|null}>
     *
     * @throws AccountingException for an account that does not fit or an amount of nothing
     */
    public static function lines(array $data): array
    {
        $kind = $data['kind'] ?? null;
        if (! is_string($kind) || ! in_array($kind, self::KINDS, true)) {
            throw AccountingException::because('simple_kind');
        }
        $cents = Chart::int($data['amount'] ?? null);
        $account = Chart::int($data['account'] ?? null);
        $money = Chart::int(Account::query()->whereKey(Chart::int($data['money'] ?? null))->whereNotNull('money')->value('id'));
        if ($cents <= 0 || $money === 0 || $money === $account || ! array_key_exists($account, self::accounts($kind))) {
            throw AccountingException::because('simple_invalid');
        }
        $center = $kind !== 'transfer' && filled($data['cost_center'] ?? null) ? Chart::int($data['cost_center']) : null;
        $other = ['account' => $account, 'cost_center' => $center];
        $cash = ['account' => $money];

        return $kind === 'income'
            ? [$cash + ['debit' => $cents], $other + ['credit' => $cents]]
            : [$other + ['debit' => $cents], $cash + ['credit' => $cents]];
    }
}
