<?php

namespace Tests\Feature\System;

use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\EditAction;
use Illuminate\Support\HtmlString;
use Tests\TestCase;

/** The button of a dialog says what happens (ui-guidelines.md, section 5): it has the name of the action, not "Submit" or "Confirm". */
class DialogButtonsTest extends TestCase
{
    public function test_the_button_has_the_name_of_the_action(): void
    {
        app()->setLocale('de');
        foreach ([Action::make('payment'), BulkAction::make('payment')] as $action) {
            $this->assertSame('Zahlung erfassen', $action->label(__('admin.finance.record_payment'))->getModalSubmitActionLabel());
            $this->assertSame('Zahlung erfassen', $action->requiresConfirmation()->getModalSubmitActionLabel());
            $this->assertSame('Beleg drucken', $action->label(fn (): string => 'Beleg drucken')->getModalSubmitActionLabel());
            $this->assertSame('Bestätigen', $action->label(new HtmlString('<b>Beleg</b>'))->getModalSubmitActionLabel(), 'markup is no text for a button');
        }
    }

    public function test_a_text_of_its_own_and_the_actions_of_filament_stay_as_they_are(): void
    {
        app()->setLocale('de');
        $this->assertSame('Entwürfe anlegen', Action::make('run')->label(__('admin.finance.invoice_run'))->modalSubmitActionLabel(__('admin.do.drafts'))->getModalSubmitActionLabel());
        $this->assertSame(__('filament-actions::edit.single.modal.actions.save.label'), EditAction::make()->getModalSubmitActionLabel());
    }
}
