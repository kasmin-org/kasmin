<x-filament-panels::page>
    <x-filament::section :description="__('calendar.admin.hint')">
        @if ($origins === [])
            <p class="text-sm" style="margin-bottom:1rem;color:#b45309" data-calendar-origins>{{ __($admin ? 'calendar.admin.no_origins_admin' : 'calendar.admin.no_origins') }}</p>
        @else
            <p class="text-sm" style="margin-bottom:1rem" data-calendar-origins>{{ __('calendar.admin.origins', ['list' => implode(', ', $origins)]) }}</p>
        @endif
        @foreach ($rows as $row)
            <div style="padding:.6rem 0;border-bottom:1px solid #e5e7eb" data-calendar-row>
                <p class="text-sm font-semibold">{{ $row['name'] }}</p>
                <p class="text-sm" style="overflow-wrap:anywhere">{{ __('calendar.admin.feed') }}: <a class="underline" href="{{ $row['feed'] }}">{{ $row['feed'] }}</a></p>
                <p class="text-sm" style="overflow-wrap:anywhere">{{ __('calendar.admin.list') }}: <a class="underline" href="{{ $row['list'] }}" target="_blank" rel="noopener">{{ $row['list'] }}</a></p>
                <pre class="text-xs" style="white-space:pre-wrap;overflow-wrap:anywhere;margin-top:.3rem;padding:.4rem;background:rgba(127,127,127,.12);border-radius:.4rem">{{ '<iframe src="'.$row['list'].(str_contains($row['list'], '?') ? '&' : '?').'embed=1" style="width:100%;height:700px;border:0"></iframe>' }}</pre>
            </div>
        @endforeach
        <p class="text-sm" style="margin-top:1rem">{{ __('calendar.admin.personal') }}</p>
    </x-filament::section>
</x-filament-panels::page>
