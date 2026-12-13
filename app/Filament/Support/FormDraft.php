<?php

namespace App\Filament\Support;

use App\Filament\Resources\Events\Pages\CreateEvent;
use App\Filament\Resources\Events\Pages\EditEvent;
use App\Filament\Resources\Mailings\Pages\CreateMailing;
use App\Filament\Resources\Mailings\Pages\EditMailing;
use Illuminate\Contracts\View\View;

/**
 * G13 (GUI review 12/2026): the long forms keep a draft in the browser (filament/form-draft.blade.php) – events and
 * mailings, which take time to fill in. Fields with files are left out (a file chosen for upload cannot be kept).
 */
final class FormDraft
{
    /** @var array<class-string, list<string>> the pages with a draft and the fields it leaves out */
    public const array PAGES = [
        CreateEvent::class => ['image_path', 'documents'],
        EditEvent::class => ['image_path', 'documents'],
        CreateMailing::class => ['attachments'],
        EditMailing::class => ['attachments'],
    ];

    /** @param  array<mixed>  $scopes  the classes of the page (render hook scopes) */
    public static function render(array $scopes): View|string
    {
        foreach ($scopes as $scope) {
            if (is_string($scope) && isset(self::PAGES[$scope])) {
                $record = request()->route('record');

                return view('filament.form-draft', [
                    'key' => 'kasmin-draft:'.$scope.':'.(is_string($record) ? $record : 'new').':'.auth()->id(),
                    'skip' => self::PAGES[$scope],
                ]);
            }
        }

        return '';
    }
}
