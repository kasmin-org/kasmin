<?php

namespace App\Filament\Support;

use App\Models\Account;
use App\Support\Accounting\Accounting;
use App\Support\Accounting\AccountingException;
use App\Support\Files\StoredFiles;
use App\Support\Finance\BankStatement;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Section;
use Illuminate\Support\Facades\Storage;

/**
 * Bank import (PY02, AD41, 0.33): the CSV or XLSX export of a bank account, on the pages of the incoming and of the
 * outgoing payments. Incoming lines are matched with invoices, outgoing ones with the payouts already booked. The column
 * mapping is saved for next time; with more than one bank account the statement names the account it belongs to.
 */
final class BankImportAction
{
    public static function make(): Action
    {
        $saved = BankStatement::layout();
        $column = fn (string $key, bool $required) => TextInput::make($key)->label(__('admin.finance.column_'.$key))->numeric()->minValue(1)->required($required)->default($saved[$key] ?? null);

        return Action::make('import')->label(__('admin.finance.bank_import'))->modalSubmitActionLabel(__('admin.do.read_file'))->icon('heroicon-o-arrow-up-tray')
            ->visible(fn () => Money::canManage())
            // Without the accounting only incoming payments are imported (no bank accounts, no outgoing payments, 0.33).
            ->modalDescription(fn () => __(Accounting::used() ? 'accounting.bank.import_hint' : 'accounting.bank.import_hint_invoices'))
            ->schema([
                FileUpload::make('file')->label(__('admin.finance.file'))->required()->disk('local')->directory(BankStatement::UPLOADS)
                    ->preserveFilenames()->maxSize(BankStatement::MAX_KB)
                    ->acceptedFileTypes(['text/csv', 'text/plain', 'application/vnd.ms-excel', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']),
                Select::make('account_id')->label(__('accounting.bank.import_account'))->required()->visible(fn () => Accounting::used() && BankStatement::banks()->count() > 1)
                    ->options(fn () => BankStatement::banks()->mapWithKeys(fn (Account $a) => [$a->id => $a->label()])->all())
                    ->default(fn () => BankStatement::banks()->firstWhere('system_key', 'bank')->id ?? BankStatement::banks()->first()?->id),
                Section::make(__('admin.finance.mapping'))->columns(3)->schema([
                    $column('date', true), $column('amount', true), $column('reference', true), $column('name', false), $column('iban', false),
                    TextInput::make('skip_rows')->label(__('admin.finance.skip_rows'))->numeric()->minValue(0)->default($saved['skip_rows']),
                    Select::make('delimiter')->label(__('admin.finance.delimiter'))->options([';' => ';', ',' => ',', "\t" => 'Tab'])->default($saved['delimiter']),
                    Select::make('date_format')->label(__('admin.finance.date_format'))->options(BankStatement::DATE_FORMATS)->default($saved['date_format']),
                ]),
            ])
            ->action(function (array $data) {
                $layout = BankStatement::with([], $data);
                // One bank account: as before, the standard bank. Several: the statement belongs to the one chosen.
                $bank = Accounting::used() && filled($data['account_id'] ?? null) ? BankStatement::banks()->firstWhere('id', (int) $data['account_id']) : null;
                $path = (string) $data['file'];
                // Only the statement uploaded here (security review of the uploads, 12/2026): never another file to read and delete.
                abort_unless(StoredFiles::isIn($path, BankStatement::UPLOADS), 422);
                try {
                    $result = BankStatement::import(Storage::disk('local')->path($path), basename($path), $layout, $bank);
                } catch (AccountingException $e) {
                    Notification::make()->title($e->getMessage())->danger()->persistent()->send();

                    return;
                } finally {
                    StoredFiles::delete($path, BankStatement::UPLOADS); // bank data is not kept as a file
                }
                BankStatement::remember($layout);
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
}
