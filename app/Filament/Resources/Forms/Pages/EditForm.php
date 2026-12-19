<?php

namespace App\Filament\Resources\Forms\Pages;

use App\Filament\Resources\Forms\FormResource;
use App\Filament\Support\ReturnsToView;
use App\Models\Form;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Exceptions\Halt;
use Livewire\Attributes\Locked;

class EditForm extends EditRecord
{
    use ReturnsToView;

    protected static string $resource = FormResource::class;

    protected ?bool $hasDatabaseTransactions = true;

    /** The version of the form this window shows (N11, 47). */
    #[Locked]
    public ?int $openedVersion = null;

    protected function afterFill(): void
    {
        $this->openedVersion = $this->version();
    }

    /**
     * Saved meanwhile in another window, by somebody else or by the API: nothing is saved. This window does not know what was added there – saving it
     * would take new questions and choices out again. What was entered here stays on the page.
     */
    protected function beforeValidate(): void
    {
        if ($this->version(lock: true) !== $this->openedVersion) {
            Notification::make()->title(__('admin.form.changed_meanwhile'))->body(__('admin.form.changed_meanwhile_hint'))->danger()->persistent()->send();

            throw (new Halt)->rollBackDatabaseTransaction();
        }
    }

    /** Every change of the form definition creates a new version; existing answers keep their version (SF07). */
    protected function afterSave(): void
    {
        $this->getRecord()->increment('version');
        $this->openedVersion = $this->version();
    }

    private function version(bool $lock = false): ?int
    {
        $version = Form::query()->whereKey($this->getRecord()->getKey())->when($lock, fn ($query) => $query->lockForUpdate())->value('version');

        return is_numeric($version) ? (int) $version : null;
    }

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
