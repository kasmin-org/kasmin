<?php

namespace App\Filament\Support;

use App\Models\Account;
use App\Support\Accounting\Accounting;
use App\Support\Accounting\BankReconciliation;
use App\Support\Files\StoredFiles;
use App\Support\Finance\Payments;
use App\Support\Settings;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Section;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;

/**
 * Bank import (PY02, AD41, 0.33): the CSV or XLSX export of a bank account, on the pages of the incoming and of the
 * outgoing payments. Incoming lines are matched with invoices, outgoing ones with the payouts already booked. The column
 * mapping is saved for next time; with more than one bank account the statement names the account it belongs to.
 */
final class BankImportAction
{
    /** Folder of the uploaded statements, deleted once imported. */
    public const string UPLOADS = 'bank-imports';

    public static function make(): Action
    {
        $saved = json_decode((string) Settings::get('bank_import_mapping'), true);
        $saved = is_array($saved) ? $saved : ['date' => 1, 'amount' => 2, 'reference' => 3, 'name' => 4, 'iban' => 5, 'skip_rows' => 1, 'delimiter' => ';', 'date_format' => 'd.m.Y'];
        $column = fn (string $key, bool $required) => TextInput::make($key)->label(__('admin.finance.column_'.$key))->numeric()->minValue(1)->required($required)->default($saved[$key] ?? null);

        return Action::make('import')->label(__('admin.finance.bank_import'))->icon('heroicon-o-arrow-up-tray')
            ->visible(fn () => Money::canManage())
            // Without the accounting only incoming payments are imported (no bank accounts, no outgoing payments, 0.33).
            ->modalDescription(fn () => __(Accounting::used() ? 'accounting.bank.import_hint' : 'accounting.bank.import_hint_invoices'))
            ->schema([
                FileUpload::make('file')->label(__('admin.finance.file'))->required()->disk('local')->directory(self::UPLOADS)
                    ->preserveFilenames()->maxSize(10240)
                    ->acceptedFileTypes(['text/csv', 'text/plain', 'application/vnd.ms-excel', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']),
                Select::make('account_id')->label(__('accounting.bank.import_account'))->required()->visible(fn () => Accounting::used() && self::banks()->count() > 1)
                    ->options(fn () => self::banks()->mapWithKeys(fn (Account $a) => [$a->id => $a->label()])->all())
                    ->default(fn () => self::banks()->firstWhere('system_key', 'bank')->id ?? self::banks()->first()?->id),
                Section::make(__('admin.finance.mapping'))->columns(3)->schema([
                    $column('date', true), $column('amount', true), $column('reference', true), $column('name', false), $column('iban', false),
                    TextInput::make('skip_rows')->label(__('admin.finance.skip_rows'))->numeric()->minValue(0)->default($saved['skip_rows'] ?? 1),
                    Select::make('delimiter')->label(__('admin.finance.delimiter'))->options([';' => ';', ',' => ',', "\t" => 'Tab'])->default($saved['delimiter'] ?? ';'),
                    Select::make('date_format')->label(__('admin.finance.date_format'))->options(['d.m.Y' => '31.12.2027', 'Y-m-d' => '2027-12-31', 'd/m/Y' => '31/12/2027', 'm/d/Y' => '12/31/2027'])->default($saved['date_format'] ?? 'd.m.Y'),
                ]),
            ])
            ->action(function (array $data) {
                $shown = ['skip_rows' => (int) $data['skip_rows'], 'delimiter' => (string) $data['delimiter'], 'date_format' => (string) $data['date_format']];
                $mapping = $shown;
                foreach (['date', 'amount', 'reference', 'name', 'iban'] as $key) {
                    if (filled($data[$key] ?? null)) {
                        $shown[$key] = (int) $data[$key];
                        $mapping[$key] = (int) $data[$key] - 1; // shown 1-based
                    }
                }
                Settings::set('bank_import_mapping', (string) json_encode($shown));
                // One bank account: as before, the standard bank. Several: the statement belongs to the one chosen.
                $bank = Accounting::used() && filled($data['account_id'] ?? null) ? self::banks()->firstWhere('id', (int) $data['account_id']) : null;
                $path = (string) $data['file'];
                // Only the statement uploaded here (security review of the uploads, 12/2026): never another file to read and delete.
                abort_unless(StoredFiles::isIn($path, self::UPLOADS), 422);
                try {
                    $result = app(Payments::class)->import(Storage::disk('local')->path($path), basename($path), $mapping, $bank !== null ? BankReconciliation::importName($bank) : null, self::seconds());
                } finally {
                    StoredFiles::delete($path, self::UPLOADS); // bank data is not kept as a file
                }
                $notification = Notification::make()->title(__('admin.finance.import_done', $result))
                    ->body($result['outgoing'] > 0 ? (string) __('accounting.bank.import_outgoing', $result) : null)->persistent();
                if ($result['remaining'] > 0) {
                    // Stopped before the time limit of the server (review after 0.43.0): the same file again goes on.
                    $notification->body(trim(($result['outgoing'] > 0 ? __('accounting.bank.import_outgoing', $result).' ' : '').__('admin.finance.import_partial', $result)))->warning();
                } else {
                    $notification->success();
                }
                if ($result['ambiguous'] > 0) {
                    // N1 (175B): lines with an ambiguous amount (0.125) are not imported – said, not guessed.
                    $notification->body(trim(($notification->getBody() ?? '').' '.__('admin.finance.import_ambiguous', $result)))->warning();
                }
                $notification->send();
            });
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

    /** @return Collection<int, Account> the active bank accounts */
    private static function banks(): Collection
    {
        return Account::query()->where('money', 'bank')->where('active', true)->orderBy('sort')->orderBy('name')->get();
    }
}
