<?php

namespace App\Filament\Resources\MailAccounts;

use App\Filament\Resources\MailAccounts\Pages\CreateMailAccount;
use App\Filament\Resources\MailAccounts\Pages\EditMailAccount;
use App\Filament\Resources\MailAccounts\Pages\ListMailAccounts;
use App\Filament\Resources\MailAccounts\Schemas\MailAccountForm;
use App\Filament\Support\AreaAccess;
use App\Filament\Support\InArea;
use App\Models\MailAccount;
use App\Support\Auth\Permissions;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

class MailAccountResource extends Resource
{
    use AreaAccess {
        canViewAny as private areaCanViewAny;
        mayEdit as private areaMayEdit;
    }
    use InArea;

    /**
     * Only administrators: whoever edits an account could point its server elsewhere, and Kasmin would hand that server the
     * stored password at the next mail. The other settings stay with everybody who may edit them.
     */
    public static function canViewAny(): bool
    {
        return Permissions::administrator() && self::areaCanViewAny();
    }

    protected static function mayEdit(): bool
    {
        return Permissions::administrator() && self::areaMayEdit();
    }

    public static function area(): string
    {
        return 'settings';
    }

    protected static ?string $model = MailAccount::class;

    public static function getModelLabel(): string
    {
        return __('admin.mail.account');
    }

    public static function getPluralModelLabel(): string
    {
        return __('admin.mail.sending');
    }

    public static function getNavigationLabel(): string
    {
        return __('admin.mail.sending');
    }

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedServerStack;

    public static function form(Schema $schema): Schema
    {
        return MailAccountForm::configure($schema);
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListMailAccounts::route('/'),
            'create' => CreateMailAccount::route('/create'),
            'edit' => EditMailAccount::route('/{record}/edit'),
        ];
    }
}
