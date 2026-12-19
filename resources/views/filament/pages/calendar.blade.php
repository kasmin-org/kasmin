<x-filament-panels::page>
    <x-filament::section :description="__('calendar.admin.hint')">
        <p class="text-sm" style="margin-bottom:1rem" data-calendar-embed>{{ __('calendar.admin.embed_any') }}</p>
        @foreach ($rows as $row)
            <div style="padding:.6rem 0;border-bottom:1px solid #e5e7eb" data-calendar-row>
                <p class="text-sm font-semibold">{{ $row['name'] }}</p>
                <p class="text-sm" style="overflow-wrap:anywhere">{{ __('calendar.admin.feed') }}: <a class="underline" href="{{ $row['feed'] }}">{{ $row['feed'] }}</a></p>
                <p class="text-sm" style="overflow-wrap:anywhere">{{ __('calendar.admin.list') }}: <a class="underline" href="{{ $row['list'] }}" target="_blank" rel="noopener">{{ $row['list'] }}</a></p>
                <pre class="text-xs" style="white-space:pre-wrap;overflow-wrap:anywhere;margin-top:.3rem;padding:.4rem;background:rgba(127,127,127,.12);border-radius:.4rem">{{ '<iframe src="'.$row['list'].(str_contains($row['list'], '?') ? '&' : '?').'embed=1" style="width:100%;height:700px;border:0"></iframe>' }}</pre>
            </div>
        @endforeach
        <p class="text-sm" style="margin-top:1rem">{{ \App\Support\People\Children::text('calendar.admin.personal') }}</p>
    </x-filament::section>
</x-filament-panels::page>
