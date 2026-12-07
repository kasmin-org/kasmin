<?php

namespace App\Filament\Resources\Payments\Widgets;

use App\Filament\Pages\AccountingReportsPage;
use App\Filament\Pages\OpeningBalancePage;
use App\Filament\Resources\OutgoingPayments\OutgoingPaymentResource;
use App\Filament\Resources\Payments\PaymentResource;
use App\Models\Account;
use App\Models\Fund;
use App\Models\OutgoingPayment;
use App\Models\Payment;
use App\Support\Accounting\Accounting;
use App\Support\Accounting\Balances;
use App\Support\Accounting\BankReconciliation;
use App\Support\Accounting\Money;
use App\Support\Auth\Permissions;
use App\Support\LocalTime;
use Filament\Widgets\Widget;
use Illuminate\Database\Query\Builder;

/**
 * Package 19: the comparison with the bank statement on the page of the bank import (incoming payments), where the page "Bank and
 * cash accounts" was before (E1d, E1f.5): per bank and cash account the balance today, a field for the balance of the statement
 * with the difference, and – with funds – the funds assigned to the account (E1e.1, E1g); below, the payments that came in but
 * are not assigned yet (unclear payments, R18) and the outgoing lines of the statement not matched yet (Q29). Only with the
 * accounting.
 */
class MoneyAccountsWidget extends Widget
{
    protected string $view = 'filament.accounting.money';

    protected int|string|array $columnSpan = 'full';

    protected static bool $isLazy = false;

    /** @var array<int, string|null> statement balance typed in per account, to compare */
    public array $statement = [];

    public static function canView(): bool
    {
        return Accounting::used() && Permissions::current('finance');
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $balances = app(Balances::class);
        $rows = [];
        foreach (Account::query()->whereNotNull('money')->where('active', true)->orderBy('sort')->get() as $account) {
            $balance = $balances->account($account, LocalTime::today());
            $funds = Accounting::funds() ? Fund::query()->where('account_id', $account->id)->get()->map(fn (Fund $f) => ['name' => $f->name, 'balance' => $balances->fund($f, LocalTime::today())])->all() : [];
            $typed = $this->statement[$account->id] ?? null;
            // Review of package 19: read as people type amounts (1.234,56 or 1,234.56), as the opening balance sheet does – a float of
            // "1.234.56" was 1.23.
            $statement = $typed !== null && trim($typed) !== '' ? OpeningBalancePage::parse($typed) : null;
            $rows[] = ['account' => $account, 'balance' => Money::format($balance), 'difference' => $statement !== null ? Money::format($statement - $balance) : null, 'matches' => $statement === $balance,
                'funds' => $funds, 'funds_difference' => $funds !== [] ? Money::format($balance - array_sum(array_column($funds, 'balance'))) : null,
                'ledger' => AccountingReportsPage::getUrl(['report' => 'ledger', 'account' => $account->id])];
        }

        return ['rows' => $rows, 'unclear' => $this->unclear(), 'money' => Money::format(...)];
    }

    /**
     * The payments that came in but are not assigned yet (R18) and the outgoing lines of the statement not matched yet
     * (Q29): they are part of the bank balances above, booked on "Unclear payments" until they are assigned, matched,
     * booked or ignored.
     *
     * @return array{name: string, balance: string, count: int, url: string, outgoing: int, outgoing_url: string}|null
     */
    private function unclear(): ?array
    {
        $account = Account::query()->where('system_key', 'suspense')->first();
        if ($account === null || ! Accounting::started()) {
            return null;
        }
        $balance = -app(Balances::class)->account($account, LocalTime::today());
        $count = Payment::query()->whereNull('invoice_id')->whereIn('match', Payment::UNCLEAR)->count();
        // Only the lines that are on "Unclear payments": not those of a closed period or from before the start (never booked).
        $outgoing = OutgoingPayment::query()->whereIn('status', OutgoingPayment::OPEN)->whereExists(fn (Builder $query) => $query->selectRaw('1')->from('journal_entries')
            ->where('journal_entries.kind', BankReconciliation::UNCLEAR)->where('journal_entries.source_type', (new OutgoingPayment)->getMorphClass())
            ->whereColumn('journal_entries.source_id', 'outgoing_payments.id'))->count();
        if ($balance === 0 && $count === 0 && $outgoing === 0) {
            return null;
        }

        return ['name' => $account->label(), 'balance' => Money::format($balance), 'count' => $count, 'url' => PaymentResource::getUrl('index'),
            'outgoing' => $outgoing, 'outgoing_url' => OutgoingPaymentResource::getUrl('index')];
    }
}
