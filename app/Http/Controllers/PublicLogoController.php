<?php

namespace App\Http\Controllers;

use App\Support\Organisation\PublicLogo;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/**
 * 247B: the public logo of the organisation for the head of the portal and of the public forms – without login, only the
 * file of the folder of the logo, with its image type and "nosniff".
 */
class PublicLogoController extends Controller
{
    public function show(string $file): Response
    {
        abort_unless(PublicLogo::exists($file), 404);

        return Storage::disk('local')->response(PublicLogo::DIRECTORY.'/'.$file, null, [
            'Content-Type' => PublicLogo::mimeOf($file), 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'public, max-age=86400',
        ]);
    }
}
