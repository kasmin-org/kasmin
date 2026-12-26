<div data-block-content="{{ $found?->type }}">
    @if ($found !== null)
        @include('filament.dashboard.blocks.'.$found->type, $data + ['block' => $found, 'mayChange' => $mayChange])
    @endif
</div>
