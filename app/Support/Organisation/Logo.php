<?php

namespace App\Support\Organisation;

use App\Support\Audit\Audit;
use App\Support\Files\StoredFiles;
use App\Support\Settings;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The logo of the organisation, one for everything: the head of the portal and of the public forms (next to the name of the
 * organisation), the mails and the documents whose template shows it. It is meant to be seen by everybody, so it has a
 * public address (route "public.logo", no login), unlike the files of the private storage; on the disk it lies in a folder
 * of its own, under a random name. Mails embed it instead of loading it from the address.
 *
 * Only real images: PNG or JPEG by their content – what every mail program and the PDF documents show; no SVG, which could
 * carry script –, at most 1 MB and an image the server can read. The admin interface (upload field) and REST/MCP (base64)
 * use the same rules; the setting holds the path inside the folder.
 */
final class Logo
{
    public const string SETTING = 'logo';

    public const string DIRECTORY = 'logo';

    /** @var array<string, string> MIME type => extension */
    public const array TYPES = ['image/png' => 'png', 'image/jpeg' => 'jpg'];

    public const int MAX_KB = 1024;

    /** The stored path ("logo/<name>"), or null without a logo or with a file that is gone. */
    public static function path(): ?string
    {
        $path = Settings::get(self::SETTING);

        return is_string($path) && self::exists(basename($path)) && $path === self::DIRECTORY.'/'.basename($path) ? $path : null;
    }

    /** The public address of the logo, or null without one. */
    public static function url(): ?string
    {
        $path = self::path();

        return $path === null ? null : route('public.logo', basename($path));
    }

    /** Whether a file of this name is a logo in the folder: a random name with the extension of an allowed type. */
    public static function exists(string $file): bool
    {
        return preg_match('/^[A-Za-z0-9]{32}\.(png|jpg)$/', $file) === 1 && Storage::disk('local')->exists(self::DIRECTORY.'/'.$file);
    }

    /** The content of the logo, or null without one. */
    public static function contents(): ?string
    {
        $path = self::path();

        return $path === null ? null : Storage::disk('local')->get($path);
    }

    /** The MIME type of a stored logo by its extension (served with it and "nosniff"). */
    public static function mimeOf(string $file): string
    {
        $mime = array_search(pathinfo($file, PATHINFO_EXTENSION), self::TYPES, true);

        return is_string($mime) ? $mime : 'application/octet-stream';
    }

    /** The MIME type of real image data of an allowed type, or null (content, not name: finfo and an image the server can read). */
    public static function imageType(string $bytes): ?string
    {
        if ($bytes === '' || strlen($bytes) > self::MAX_KB * 1024) {
            return null;
        }
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
        $size = @getimagesizefromstring($bytes);

        return is_string($mime) && isset(self::TYPES[$mime]) && is_array($size) && $size['mime'] === $mime && $size[0] > 0 && $size[1] > 0 ? $mime : null;
    }

    /**
     * REST/MCP: a new logo from base64 data (also a data URI), or none with null. Refused with a message at the field.
     *
     * @throws ValidationException
     */
    public static function setFromBase64(?string $data, string $field = self::SETTING): void
    {
        if ($data === null || trim($data) === '') {
            self::replace(null);

            return;
        }
        $bytes = base64_decode((string) preg_replace('/^data:[^,]*,/', '', trim($data)), true);
        $mime = is_string($bytes) ? self::imageType($bytes) : null;
        if (! is_string($bytes) || $mime === null) {
            throw ValidationException::withMessages([$field => [(string) __('admin.settings.logo_invalid', ['size' => self::MAX_KB])]]);
        }
        $path = self::DIRECTORY.'/'.Str::random(32).'.'.self::TYPES[$mime];
        Storage::disk('local')->put($path, $bytes);
        self::replace($path);
    }

    /** Stores the new path (or none) and deletes the logo before it; the change is in the audit log. */
    public static function replace(?string $path): void
    {
        $old = Settings::get(self::SETTING);
        if ($old === $path) {
            return;
        }
        Settings::set(self::SETTING, $path);
        if (is_string($old) && $old !== '') {
            StoredFiles::delete($old, self::DIRECTORY);
        }
        Audit::record('settings.logo', null, null, ['set' => $path !== null]);
    }
}
