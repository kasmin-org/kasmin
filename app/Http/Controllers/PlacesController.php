<?php

namespace App\Http\Controllers;

use App\Support\Countries;
use App\Support\Places\Places;
use App\Support\Places\PlaceSource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The offers for an address that is being typed (resources/js/places.js): ?country=AT&code=3400 or ?country=AT&place=kloster. The lists are
 * public and hold nothing of anybody, so the answer may be kept by the browser; what was typed is not stored anywhere.
 */
class PlacesController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        abort_unless(Places::used(), 404);
        $text = fn (string $key): string => is_string($value = $request->query($key)) ? mb_substr(trim($value), 0, 80) : '';
        $country = (string) Countries::normalise($text('country'));
        $source = PlaceSource::ofCountry($country);

        return response()->json([
            'data' => match (true) {
                $source === null => [],
                $text('place') === '' => Places::ofCode($country, $text('code')),
                default => Places::search($country, $text('place'), $text('code')),
            },
            'source' => $source?->credit,
        ])->header('Cache-Control', 'public, max-age=86400');
    }
}
