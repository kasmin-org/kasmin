<?php

namespace App\Filament\Support;

use App\Support\Files\StoredFiles;
use ArrayObject;
use Closure;
use Filament\Forms\Components\BaseFileUpload;
use Filament\Forms\Components\FileUpload;
use Illuminate\Support\Arr;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

/**
 * The one check of all upload fields of the admin interface (security review of the uploads, 12/2026).
 *
 * The state of an upload field holds the paths of its stored files, and the browser can change it. Without a check a changed
 * path (e.g. a backup on the same private disk) was offered as a preview with a signed address, saved, and then served,
 * mailed, read by an import or deleted. Every upload field therefore accepts only
 * - a file uploaded just now (Livewire signs its temporary name) or stored by an upload field in this request, or
 * - a file the record of the form had stored already (Filament's preventFilePathTampering, also on delete), or
 * - for fields without a record (settings), a file named by allowStored() inside the folder of the field;
 * and its preview shows only files inside the folder of the field. Configured for every FileUpload in AppServiceProvider,
 * so a new upload field is checked without doing anything; what later reads or deletes the file checks again with
 * App\Support\Files\StoredFiles.
 */
final class Uploads
{
    /** Container key of the files stored by upload fields in this request (scoped: forgotten after the request). */
    private const string NOW = 'kasmin.uploads.stored_now';

    public static function configure(): void
    {
        app()->scoped(self::NOW, fn (): ArrayObject => new ArrayObject);
        FileUpload::configureUsing(fn (FileUpload $upload) => $upload
            ->preventFilePathTampering(allowFilePathUsing: self::storedNow(...))
            ->saveUploadedFileUsing(fn (BaseFileUpload $component, TemporaryUploadedFile $file): ?string => self::remember($component->saveUploadedFile($file)))
            ->getUploadedFileUsing(self::preview(...)));
    }

    /**
     * The preview of a stored file (name, size, signed address) – only of a file inside the folder of the field.
     *
     * @param  array<string, string>|string|null  $storedFileNames
     * @return array{name: string, size: int, type: ?string, url: ?string}|null
     */
    public static function preview(BaseFileUpload $component, string $file, array|string|null $storedFileNames): ?array
    {
        return self::inFolder($component, $file) ? $component->getUploadedFile($file, $storedFileNames) : null;
    }

    /**
     * Besides a new upload and the files of the record: the stored files $stored names, when inside the folder of the field
     * (a field without a record, e.g. the logo in the settings).
     *
     * @param  Closure(): (string|list<string>|null)  $stored
     */
    public static function allowStored(FileUpload $upload, Closure $stored): FileUpload
    {
        return $upload->preventFilePathTampering(allowFilePathUsing: fn (BaseFileUpload $component, string $file): bool => self::storedNow($component, $file)
            || (self::inFolder($component, $file) && in_array($file, Arr::wrap($component->evaluate($stored)), true)));
    }

    /**
     * Whether an upload field stored the file in this request (inside the folder of the field). A form checks its state
     * again after the uploads were stored (e.g. the items of a repeater when they are saved): the new files are allowed then.
     */
    public static function storedNow(BaseFileUpload $component, string $file): bool
    {
        return isset(self::now()[$file]) && self::inFolder($component, $file);
    }

    private static function remember(?string $path): ?string
    {
        if ($path !== null) {
            self::now()[$path] = true;
        }

        return $path;
    }

    /** @return ArrayObject<string, true> */
    private static function now(): ArrayObject
    {
        /** @var ArrayObject<string, true> */
        return app(self::NOW);
    }

    /** Whether the path lies inside the folder the field stores in; a field without a folder has no stored files to show. */
    public static function inFolder(BaseFileUpload $component, string $file): bool
    {
        return StoredFiles::isIn($file, (string) $component->getDirectory());
    }
}
