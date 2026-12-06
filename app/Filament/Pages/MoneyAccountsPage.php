<?php

namespace App\Filament\Pages;

use App\Filament\Resources\OutgoingPayments\OutgoingPaymentResource;
use App\Filament\Resources\Payments\PaymentResource;
use App\Filament\Support\InArea;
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
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

/**
 * Bank and cash accounts (E1d, E1f.5): where the money is, with the balance, a check against the statement of the
 * bank, and – with funds – the funds assigned to the account (E1e.1, E1g); below, the payments that came in but are not
 * assigned yet (unclear payments, R18).
 */
class MoneyAccountsPage extends Page
{
    use InArea;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingLibrary;

    protected static ?string $slug = 'accounting/money';

    protected string $view = 'filament.accounting.money';

    /** @var array<int, string|null> statement balance typed in per account, to compare */
    public array $statement = [];

    public static function getNavigationLabel(): string
    {
        return __('accounting.money_accounts');
    }

    public function getTitle(): string
    {
        return __('accounting.money_accounts');
    }

    public static function canAccess(): bool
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
            $statement = $typed !== null && $typed !== '' ? (int) round(((float) str_replace(',', '.', $typed)) * 100) : null;
            $rows[] = ['account' => $account, 'balance' => Money::format($balance), 'difference' => $statement !== null ? Money::format($statement - $balance) : null, 'matches' => $statement === $balance,
                'funds' => $funds, 'funds_difference' => $funds !== [] ? Money::format($balance - array_sum(array_column($funds, 'balance'))) : null, 'money' => Money::format(...)];
        }

        return ['rows' => $rows, 'unclear' => $this->unclear()];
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
        $outgoing = OutgoingPayment::query()->whereIn('status', OutgoingPayment::OPEN)->whereExists(fn ($query) => $query->selectRaw('1')->from('journal_entries')
            ->where('journal_entries.kind', BankReconciliation::UNCLEAR)->where('journal_entries.source_type', (new OutgoingPayment)->getMorphClass())
            ->whereColumn('journal_entries.source_id', 'outgoing_payments.id'))->count();
        if ($balance === 0 && $count === 0 && $outgoing === 0) {
            return null;
        }

        return ['name' => $account->label(), 'balance' => Money::format($balance), 'count' => $count, 'url' => PaymentResource::getUrl('index'),
            'outgoing' => $outgoing, 'outgoing_url' => OutgoingPaymentResource::getUrl('index')];
    }
}
