<?php

namespace App\Filament\Support;

use App\Filament\Pages\AccountingSettingsPage;
use App\Filament\Pages\NewsletterSettingsPage;
use App\Support\Accounting\Accounting;
use App\Support\Mail\Newsletter;

/**
 * What can be switched on and off outside the global settings, with its state and the way to its switch (N11, S4): "What can I switch
 * off?" has one answer, while every switch stays with its own settings.
 */
final class Functions
{
    /** @return list<array{key: string, name: string, on: bool, url: string}> only what the person may open */
    public static function elsewhere(): array
    {
        $rows = [];
        if (AccountingSettingsPage::canAccess()) {
            $url = AccountingSettingsPage::getUrl();
            $rows[] = ['key' => 'accounting', 'name' => (string) __('accounting.switch.use'), 'on' => Accounting::used(), 'url' => $url];
            foreach (Accounting::used() ? ['cost_centers' => Accounting::costCenters(), 'funds' => Accounting::funds(), 'budgets' => Accounting::budgets(), 'expenses' => Accounting::expenses(), 'balance_sheet' => Accounting::balanceSheet()] : [] as $key => $on) {
                $rows[] = ['key' => $key, 'name' => (string) __('accounting.switch.'.$key), 'on' => $on, 'url' => $url];
            }
        }
        if (NewsletterSettingsPage::canAccess()) {
            $rows[] = ['key' => 'newsletter', 'name' => (string) __('newsletter.settings'), 'on' => Newsletter::enabled(), 'url' => NewsletterSettingsPage::getUrl()];
        }

        return $rows;
    }
}
