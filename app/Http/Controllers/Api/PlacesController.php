<?php

namespace App\Http\Controllers\Api;

use App\Support\Countries;
use App\Support\Places\Places;
use App\Support\Places\PlaceSource;
use Dedoc\Scramble\Attributes\QueryParameter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** The lists of postal codes and places that the forms use for their suggestions. Scope: people:read. */
class PlacesController extends ApiController
{
    /**
     * The places of a postal code, or the postal codes of a place, in Austria, Germany, Switzerland and Liechtenstein: to complete an
     * address. At most 50. A place is found by the beginning of its name or of a word in it, with or without umlauts. The lists do not
     * have every name in use, so an address with another place is not wrong. They are there also while the suggestions
     * (use_place_directory) are switched off.
     */
    #[QueryParameter('country', 'AT, CH, DE or LI; default: the country of the organisation.', type: 'string')]
    #[QueryParameter('postal_code', 'A complete postal code; together with city also its beginning.', type: 'string')]
    #[QueryParameter('city', 'The beginning of the name of the place (at least two letters).', type: 'string')]
    public function index(Request $request): JsonResponse
    {
        $this->scope('people:read');
        $known = array_keys(Places::countries());
        $country = Countries::normalise($request->query('country')) ?? Places::ownCountry();
        $request->merge(['country' => $country]);
        $request->validate(['country' => ['required', Rule::in($known)], 'postal_code' => ['required_without:city', 'nullable', 'digits_between:1,5'], 'city' => ['nullable', 'string', 'min:2', 'max:80']]);
        [$code, $city] = [$request->string('postal_code')->trim()->value(), $request->string('city')->trim()->value()];

        return response()->json(['data' => $city === '' ? Places::ofCode($country, $code) : Places::search($country, $city, $code), 'source' => PlaceSource::ofCountry($country)?->credit]);
    }
}
