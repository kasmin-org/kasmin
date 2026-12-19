<?php

namespace App\Http\Controllers;

use App\Support\Api\ApiDescription;
use Illuminate\Http\JsonResponse;
use Illuminate\View\View;
use stdClass;

/** The description of the REST API for everybody: it contains no data (X02). */
class ApiDescriptionController extends Controller
{
    public function page(): View
    {
        return view('api-description', ['doc' => json_decode((string) json_encode($this->document()), true)]);
    }

    public function json(): JsonResponse
    {
        return response()->json($this->document(), options: JSON_PRETTY_PRINT);
    }

    private function document(): stdClass
    {
        return ApiDescription::document() ?? abort(404, 'The description of the API is missing: run "php artisan scramble:export".');
    }
}
