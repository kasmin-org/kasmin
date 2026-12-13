<?php

namespace App\Filament\Resources\Events\Pages;

use App\Filament\Resources\Events\EventResource;
use App\Filament\Support\NamedCreateButton;
use App\Models\Event;
use App\Models\EventTemplate;
use App\Support\Audit\Audit;
use App\Support\Events\EventCopier;
use Filament\Resources\Pages\CreateRecord;

class CreateEvent extends CreateRecord
{
    use NamedCreateButton;

    protected static string $resource = EventResource::class;

    /**
     * N4: with "Template (optional)" the new event gets what the template configures – roles, prices, payment plan,
     * registration rounds, documents and flat rates, their dates moved to the new start – and its picture.
     */
    protected function afterCreate(): void
    {
        $id = $this->data['template'] ?? null;
        $template = is_numeric($id) ? EventTemplate::query()->find((int) $id) : null;
        $event = $this->getRecord();
        if (! $template instanceof Event || ! $event instanceof Event) {
            return;
        }
        app(EventCopier::class)->replaceParts($template, $event);
        if ($event->getAttribute('image_path') === null && $template->getAttribute('image_path') !== null) {
            $event->forceFill(['image_path' => $template->getAttribute('image_path')])->save();
        }
        Audit::record('event.copied', $event, null, ['from' => $template->id, 'template' => true]);
    }
}
