<?php

namespace App\Filament\Resources\Accounts\Pages;

use App\Filament\Pages\AccountingReportsPage;
use App\Filament\Pages\OpeningBalancePage;
use App\Filament\Resources\Accounts\AccountResource;
use App\Models\Account;
use App\Models\Period;
use App\Support\Accounting\ActivePeriod;
use App\Support\Accounting\Chart;
use App\Support\Accounting\ChartOverview;
use Filament\Actions\Action;
use Filament\Resources\Pages\Page;

/**
 * Package 19: the overview of the chart of accounts for a period – income statement (expenses | income, the result below) and
 * balance sheet on the last day of the period (assets | liabilities, funds and equity), grouped, with a total per group. A
 * click on an account opens its ledger for the period. Replaces the page "Bank and cash accounts": the balances of the money
 * accounts are among the assets.
 */
class ChartOfAccounts extends Page
{
    protected static string $resource = AccountResource::class;

    protected string $view = 'filament.accounting.chart';

    public ?int $period = null;

    /** Sort the accounts of a group by their number (only while "Use account numbers" is on). */
    public bool $byNumber = false;

    public function mount(): void
    {
        $this->period = ActivePeriod::get()?->id; // package 19b: the booking period chosen at the top of the menu
    }

    public function getTitle(): string
    {
        return __('finance_nav.overview_title'); // package 19b: the entry "Overview" of the menu
    }

    /** @return list<Action> */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('editChart')->label(__('chart.overview.edit'))->icon('heroicon-o-pencil-square')
                ->url(fn () => AccountResource::getUrl('edit-chart'))->visible(fn () => AccountResource::canCreate()),
            Action::make('openingBalance')->label(__('chart.overview.opening'))->icon('heroicon-o-scale')->color('gray')
                ->url(fn () => OpeningBalancePage::getUrl())->visible(fn () => OpeningBalancePage::canAccess() && OpeningBalancePage::editable()),
        ];
    }

    public function ledgerUrl(Account $account, Period $period): string
    {
        return AccountingReportsPage::getUrl(['report' => 'ledger', 'account' => $account->id, 'from' => $period->starts_on->toDateString(), 'to' => $period->ends_on->toDateString()]);
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $period = Period::query()->find($this->period);

        return [
            'periods' => Period::query()->latest('starts_on')->pluck('name', 'id')->all(),
            'selected' => $period,
            'overview' => $period !== null ? app(ChartOverview::class)->build($period, $this->byNumber) : null,
            'numbers' => Chart::numbers(),
        ];
    }
}
