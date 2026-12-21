<?php

namespace App\Support\Mail;

use App\Support\Organisation\Logo;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\Mime\Email;

/**
 * Images in mails: stored with a random name, shown by a public address in previews and embedded in the
 * mail when it is sent, so mail programs show them without loading anything from the internet.
 */
class MailImages
{
    public const DIRECTORY = 'mail-images';

    public const TYPES = ['image/jpeg', 'image/png', 'image/gif'];

    public static function path(string $file): string
    {
        return self::DIRECTORY.'/'.$file;
    }

    public static function exists(string $file): bool
    {
        return preg_match('/^[A-Za-z0-9_-]{8,64}\.(jpe?g|png|gif)$/', $file) === 1 && Storage::disk('local')->exists(self::path($file));
    }

    public static function store(UploadedFile $file): string
    {
        $extension = match ($file->getMimeType()) {
            'image/png' => 'png', 'image/gif' => 'gif', default => 'jpg',
        };
        $name = Str::random(32).'.'.$extension;
        Storage::disk('local')->putFileAs(self::DIRECTORY, $file, $name);

        return $name;
    }

    public static function url(string $file): string
    {
        return route('mail.image', basename($file));
    }

    /**
     * The logo of the organisation for the frame of a mail, with its size in pixels (at most 220 × 80): Outlook ignores
     * max-width and would show a large file in its full size. Null without a logo, or when the file is no image.
     *
     * @return array{url: string, width: int, height: int}|null
     */
    public static function logo(): ?array
    {
        $contents = Logo::contents();
        $size = $contents !== null ? @getimagesizefromstring($contents) : false;
        $url = Logo::url();
        if ($size === false || $size[0] < 1 || $size[1] < 1 || $url === null) {
            return null;
        }
        $scale = min(1, 220 / $size[0], 80 / $size[1]);

        return ['url' => $url, 'width' => max(1, (int) round($size[0] * $scale)), 'height' => max(1, (int) round($size[1] * $scale))];
    }

    /** Replaces the addresses of the images and of the logo by embedded images. */
    public static function embed(Email $email, string $html): string
    {
        $done = [];
        $html = (string) preg_replace_callback('#src="https?://[^"\s]+/logo/([A-Za-z0-9]{32}\.(?:png|jpg))"#', function (array $m) use ($email, &$done): string {
            $path = Logo::path();
            if ($path === null || basename($path) !== $m[1]) {
                return 'src=""';
            }
            if (! isset($done[$m[1]])) {
                $email->embed((string) Logo::contents(), $m[1], Logo::mimeOf($m[1]));
                $done[$m[1]] = true;
            }

            return 'src="cid:'.$m[1].'"';
        }, $html);

        return (string) preg_replace_callback('#src="https?://[^"\s]+/mail-images/([A-Za-z0-9_.-]+)"#', function (array $m) use ($email, &$done): string {
            if (! self::exists($m[1])) {
                return 'src=""';
            }
            if (! isset($done[$m[1]])) {
                $email->embed((string) Storage::disk('local')->get(self::path($m[1])), $m[1], (string) Storage::disk('local')->mimeType(self::path($m[1])));
                $done[$m[1]] = true;
            }

            return 'src="cid:'.$m[1].'"';
        }, $html);
    }
}
