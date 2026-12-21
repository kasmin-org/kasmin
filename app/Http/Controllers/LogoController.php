<?php

namespace App\Http\Controllers;

use App\Support\Organisation\Logo;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/**
 * The logo of the organisation for the head of the portal and of the public forms – without login, only the file of the
 * folder of the logo, with its image type and "nosniff".
 */
class LogoController extends Controller
{
    public function show(string $file): Response
    {
        abort_unless(Logo::exists($file), 404);

        return Storage::disk('local')->response(Logo::DIRECTORY.'/'.$file, null, [
            'Content-Type' => Logo::mimeOf($file), 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'public, max-age=86400',
        ]);
    }
}
