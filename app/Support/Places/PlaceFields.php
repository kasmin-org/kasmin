<?php

namespace App\Support\Places;

/** What the fields of an address carry for resources/js/places.js. */
final class PlaceFields
{
    /**
     * The attributes of a field, none while the suggestions are switched off. Escaped for HTML: Blade's attribute bag and Filament write
     * them as they are.
     *
     * @param  string  $role  "code", "city", or "lines": an address in one text field
     * @param  ?string  $country  administration: the state path of the country in the same form; else the field "country" of the form counts
     * @return array<string, string>
     */
    public static function attributes(string $role, ?string $country = null): array
    {
        if (! Places::used()) {
            return [];
        }

        return ['data-place' => $role, 'data-place-setup' => e((string) json_encode([
            'url' => route('places', absolute: false), 'countries' => Places::countries(), 'own' => Places::ownCountry(), 'country' => $country,
            'texts' => ['list' => __('places.list'), 'count' => __('places.count'), 'filled' => __('places.filled')],
        ]))];
    }
}
