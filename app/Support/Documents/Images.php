<?php

namespace App\Support\Documents;

use App\Support\Mail\MailImages;
use App\Support\Settings;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Package 20: the images of templates (an uploaded image block, the logo of the organisation). Only PNG, JPEG and GIF, kept
 * private on the local disk; in the PDF they are embedded as data URIs, so DomPDF never opens a file or an address itself
 * (no remote access, no paths from a template).
 */
final class Images
{
    public const string DIRECTORY = 'document-images';

    public const array TYPES = ['image/png', 'image/jpeg', 'image/gif'];

    /** At most this many bytes per image (an image in a PDF of every invoice is read for every invoice). */
    public const int MAX_KB = 1024;

    /** Whether the path is an image of a template that exists (the only paths a template may name). */
    public static function isStored(string $path): bool
    {
        return preg_match('#^'.self::DIRECTORY.'/[A-Za-z0-9]{32}\.(png|jpg|gif)$#', $path) === 1 && Storage::disk('local')->exists($path);
    }

    public static function store(UploadedFile $file): string
    {
        $extension = match ($file->getMimeType()) {
            'image/png' => 'png', 'image/gif' => 'gif', default => 'jpg',
        };
        $name = Str::random(32).'.'.$extension;
        Storage::disk('local')->putFileAs(self::DIRECTORY, $file, $name);

        return self::DIRECTORY.'/'.$name;
    }

    /** The image of a block as data URI; null when it is gone or not an image. */
    public static function dataUri(?string $path): ?string
    {
        return $path !== null && self::isStored($path) ? self::embed((string) Storage::disk('local')->get($path)) : null;
    }

    /** The logo of the organisation (settings of the mails) as data URI, null without one. */
    public static function logo(): ?string
    {
        $path = (string) Settings::get('mail_logo');
        if (preg_match('#^'.MailImages::DIRECTORY.'/[A-Za-z0-9_-]{8,64}\.(jpe?g|png|gif)$#', $path) !== 1 || ! Storage::disk('local')->exists($path)) {
            return null;
        }

        return self::embed((string) Storage::disk('local')->get($path));
    }

    /** The content as data URI when it really is a PNG, JPEG or GIF (by its bytes, not its name). */
    public static function embed(string $content): ?string
    {
        if ($content === '' || strlen($content) > 4 * self::MAX_KB * 1024) {
            return null;
        }
        $info = @getimagesizefromstring($content);
        $mime = is_array($info) ? $info['mime'] : null;

        return in_array($mime, self::TYPES, true) ? 'data:'.$mime.';base64,'.base64_encode($content) : null;
    }
}
