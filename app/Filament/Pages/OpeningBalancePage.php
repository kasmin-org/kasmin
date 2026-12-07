<?php

namespace App\Filament\Pages;

use App\Filament\Resources\Accounts\AccountResource;
use App\Filament\Resources\CostCenters\CostCenterResource;
use App\Filament\Support\InArea;
use App\Models\Person;
use App\Support\Accounting\Accounting;
use App\Support\Accounting\Money;
use App\Support\Accounting\Opening;
use App\Support\Accounting\OpeningBalance;
use App\Support\Auth\Permissions;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

/**
 * Package 19 (118): the opening balance sheet – what the organisation had and owed on the first day of the accounting, typed in
 * as one form: every account of the assets and the liabilities, the funds and the equity. The page adds up both sides while
 * typing and shows the difference that goes to the general fund. Saving books only the change (OpeningBalance). The open items
 * Kasmin finds itself are read only. Changeable while the first period is open; afterwards the page only shows the opening.
 * Reached from the chart of accounts and the periods; not in the navigation.
 */
class OpeningBalancePage extends Page
{
    use InArea;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedScale;

    protected static ?string $slug = 'accounting/opening-balance';

    protected string $view = 'filament.accounting.opening-balance';

    /** @var array<string, string|null> key of a row => amount as typed (e.g. "1234,50") */
    public array $values = [];

    public static function shouldRegisterNavigation(): bool
    {
        return false;
    }

    public static function getNavigationLabel(): string
    {
        return __('chart.opening.title');
    }

    public function getTitle(): string
    {
        return __('chart.opening.title');
    }

    public static function canAccess(): bool
    {
        return Accounting::used() && Permissions::current('finance');
    }

    /** Whether the opening can be changed now: the first period exists and is open. */
    public static function editable(): bool
    {
        return app(OpeningBalance::class)->period() !== null;
    }

    public static function mayEdit(): bool
    {
        $person = auth()->user();

        return $person instanceof Person && Permissions::allows($person, 'finance', 'edit') && self::editable();
    }

    public function mount(): void
    {
        $this->fillValues();
    }

    /** @return list<Action> */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('save')->label(__('chart.opening.save'))->icon('heroicon-o-check')->visible(fn () => self::mayEdit())
                ->requiresConfirmation()->modalHeading(__('chart.opening.save'))
                ->modalDescription(fn () => $this->confirmation())
                ->action(fn () => $this->save()),
            Action::make('chart')->label(__('chart.overview.title'))->icon('heroicon-o-list-bullet')->color('gray')->url(fn () => AccountResource::getUrl('index')),
        ];
    }

    public function save(): void
    {
        abort_unless(self::mayEdit(), 403);
        // Review of package 19: a field that is no amount (e.g. "6.000,00 EUR") is refused by name – before, it kept what the
        // opening held and the rest was booked as if it had been typed in.
        $wrong = $this->notAmounts();
        if ($wrong !== []) {
            Notification::make()->title(__('chart.opening.not_an_amount', ['lines' => implode(', ', $wrong)]))->danger()->send();

            return;
        }
        $entry = CostCenterResource::attempt(fn () => app(OpeningBalance::class)->save($this->cents(), is_numeric(auth()->id()) ? (int) auth()->id() : null) ?? false);
        if ($entry === null) {
            return; // refused: the notification says why
        }
        Notification::make()->title($entry === false ? __('chart.opening.unchanged') : __('chart.opening.saved', ['number' => $entry->number]))->success()->send();
        $this->fillValues();
    }

    /**
     * The values typed in, in cents; a field that is empty counts as 0, one that is not an amount keeps what the opening holds.
     *
     * @return array<string, int>
     */
    public function cents(): array
    {
        $cents = [];
        foreach ($this->values as $key => $value) {
            $parsed = self::parse((string) $value);
            if ($parsed !== null) {
                $cents[$key] = $parsed;
            }
        }

        return $cents;
    }

    /**
     * The lines whose field holds no amount.
     *
     * @return list<string>
     */
    private function notAmounts(): array
    {
        $labels = array_column(app(OpeningBalance::class)->rows(), 'label', 'key');
        $wrong = [];
        foreach ($this->values as $key => $value) {
            if (self::parse((string) $value) === null) {
                $wrong[] = (string) ($labels[$key] ?? $key);
            }
        }

        return $wrong;
    }

    /**
     * An amount as people type it: 1234,50 or 1.234,50 or 1,234.50 or -20 – the last point or comma with one or two digits
     * after it separates the cents. Null when it is no amount.
     */
    public static function parse(string $text): ?int
    {
        $text = str_replace([' ', "\u{00A0}", '€'], '', trim($text));
        if ($text === '') {
            return 0;
        }
        if (preg_match('/^(-?)([\d.,]*?)(?:[.,](\d{1,2}))?$/', $text, $m) !== 1) {
            return null;
        }
        $whole = str_replace(['.', ','], '', $m[2]);
        $decimals = $m[3] ?? '';
        if (($whole === '' && $decimals === '') || ($whole !== '' && ! ctype_digit($whole)) || strlen($whole) > 12) {
            return null;
        }
        $cents = (int) ($whole === '' ? '0' : $whole) * 100 + (int) str_pad($decimals, 2, '0');

        return $m[1] === '-' ? -$cents : $cents;
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $balance = app(OpeningBalance::class);
        $rows = $balance->rows();
        $values = $this->cents();

        return [
            'start' => app(Opening::class)->start(),
            'editable' => self::mayEdit(),
            'closed' => ! self::editable(),
            'assets' => array_values(array_filter($rows, fn (array $r) => $r['side'] === 'asset')),
            'passive' => array_values(array_filter($rows, fn (array $r) => $r['side'] !== 'asset')),
            'check' => $balance->check($values),
            'money' => Money::format(...),
        ];
    }

    private function confirmation(): string
    {
        $check = app(OpeningBalance::class)->check($this->cents());

        return $check['difference'] === 0 ? (string) __('chart.opening.confirm') : (string) __('chart.opening.confirm_difference', [
            'difference' => Money::format($check['difference']), 'fund' => Money::format($check['general_fund']),
        ]);
    }

    private function fillValues(): void
    {
        $this->values = [];
        foreach (app(OpeningBalance::class)->rows() as $row) {
            if (! $row['automatic']) {
                $this->values[$row['key']] = number_format($row['cents'] / 100, 2, ',', '');
            }
        }
    }
}
