{{-- Postal code and place offer each other (App\Support\Places\PlaceFields), unless it is switched off. --}}
@if (\App\Support\Places\Places::used())
    @once
        @vite('resources/js/places.js')
    @endonce
@endif
