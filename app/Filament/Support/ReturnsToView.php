<?php

namespace App\Filament\Support;

use Filament\Resources\Resource;

/**
 * N4: after saving, an edit page goes back to the view page of its record – where the resource has one and the user may
 * see it (e.g. a person). Without a view page the edit page stays open, as before. Used by every edit page, so all
 * resources behave alike.
 */
trait ReturnsToView
{
    protected function getRedirectUrl(): ?string
    {
        /** @var class-string<resource> $resource */
        $resource = static::getResource();
        $record = $this->getRecord();

        return $resource::hasPage('view') && $resource::canView($record) ? $resource::getUrl('view', ['record' => $record]) : null;
    }
}
