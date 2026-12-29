@if ($items === [])
    <p class="kasmin-block-none">{{ __('dashboard.empty.links') }}</p>
@else
    <ul class="kasmin-links">
        @foreach ($items as $item)
            @php($outside = preg_match('~^https?://~i', $item['url']) === 1)
            <li><a href="{{ $item['url'] }}" @if ($outside) target="_blank" rel="noopener noreferrer" @endif><span>{{ $item['label'] }}</span>@if ($outside)<x-filament::icon icon="heroicon-m-arrow-top-right-on-square" class="h-4 w-4 shrink-0" /><span class="sr-only">{{ __('dashboard.new_tab') }}</span>@endif</a></li>
        @endforeach
    </ul>
@endif
