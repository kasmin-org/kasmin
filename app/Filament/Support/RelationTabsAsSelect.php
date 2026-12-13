<?php

namespace App\Filament\Support;

use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\View;
use Illuminate\Contracts\Support\Htmlable;

/**
 * G34 (package N9c): on a phone the tabs below a record (e.g. memberships, roles, legal guardians, children and emergency
 * contacts of a person) are a select list – the row of tabs ran out of the screen without a hint that it scrolls. From a
 * tablet on (md, 768 px) the tabs stay; the theme hides the one or the other (`kasmin-relation-tabs`).
 *
 * For a page of a record with relation managers (EditRecord, ViewRecord).
 */
trait RelationTabsAsSelect
{
    public function getRelationManagersContentComponent(): Component
    {
        $tabs = parent::getRelationManagersContentComponent();
        if (! $tabs instanceof Tabs) {
            return $tabs; // one or no relation manager: no tabs
        }

        return Group::make([
            View::make('filament.relation-tabs-select')->viewData(['options' => $this->relationTabOptions()]),
            $tabs->extraAttributes(['class' => 'kasmin-relation-tabs'], merge: true),
        ]);
    }

    /** @return array<string, string> key of the tab => its name */
    protected function relationTabOptions(): array
    {
        $tabs = $this->hasCombinedRelationManagerTabsWithContent() ? array_filter($this->getTabComponents()) : $this->getRelationManagerTabComponents();

        $options = [];
        foreach ($tabs as $key => $tab) {
            $label = $tab->getLabel();
            $options[(string) $key] = strip_tags($label instanceof Htmlable ? $label->toHtml() : (string) $label);
        }

        return $options;
    }
}
