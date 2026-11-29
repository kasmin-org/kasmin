@php
    $badge = fn ($s) => match ($s) { 'ok' => 'background:#dcf1dd;color:#14501c', 'warning' => 'background:#fdf0d5;color:#7a4b00', 'error' => 'background:#fde2e2;color:#8a1c1c', default => 'background:#e8eef6;color:#1f3b63' };
@endphp
<x-filament-panels::page>
    <x-filament::section :heading="__('system.status.checks')">
        <div class="divide-y divide-gray-200 dark:divide-white/10">
            @foreach ($checks as $check)
                <div class="flex flex-wrap items-baseline justify-between gap-2 py-2">
                    <div>
                        <span class="font-medium">{{ $check['label'] }}</span>
                        @if ($check['detail'])<span class="text-sm text-gray-500"> – {{ $check['detail'] }}</span>@endif
                        @if (! empty($check['url']))<a class="text-sm underline" href="{{ $check['url'] }}" target="_blank" rel="noopener">{{ __('system.status.docs') }}</a>@endif
                        @if (! empty($check['convert']))
                            <form method="post" action="{{ route('admin.system.tables') }}" class="mt-2" data-convert-tables>@csrf
                                <x-filament::button type="submit" color="danger" size="sm" onclick="return confirm(@js(__('system.engine.convert_hint')))">{{ __('system.engine.convert') }}</x-filament::button>
                                <span class="ml-2 text-xs text-gray-500">{{ __('system.engine.convert_hint') }}</span>
                            </form>
                        @endif
                        @if (! empty($check['items']))
                            <details class="mt-1 text-sm" data-requirements>
                                <summary class="cursor-pointer underline">{{ __('system.requirements.show') }}</summary>
                                <table class="mt-2" style="border-collapse:collapse">
                                    @foreach ($check['items'] as $item)
                                        <tr style="border-top:1px solid rgba(128,128,128,.2)">
                                            <td style="padding:.25rem .75rem .25rem 0;white-space:nowrap;color:{{ $item['ok'] ? '#15803d' : ($item['required'] ? '#b91c1c' : '#b45309') }};font-weight:600">{{ $item['ok'] ? '✓' : '✗' }}</td>
                                            <td style="padding:.25rem .75rem .25rem 0;font-family:ui-monospace,monospace;white-space:nowrap">{{ $item['name'] }}</td>
                                            <td style="padding:.25rem 0;overflow-wrap:anywhere">{{ $item['purpose'] }}@if (! $item['required']) <span class="text-gray-500">({{ __('system.requirements.recommended') }})</span>@endif</td>
                                        </tr>
                                    @endforeach
                                </table>
                            </details>
                        @endif
                    </div>
                    <span class="rounded-full px-2 py-0.5 text-xs font-semibold" style="{{ $badge($check['status']) }}">{{ __('system.status.levels.'.$check['status']) }}</span>
                </div>
            @endforeach
        </div>
    </x-filament::section>

    <x-filament::section :heading="__('system.phpinfo.title')" :description="__('system.phpinfo.intro')" collapsible collapsed>
        <div data-phpinfo x-data="{ shown: false }">
            <x-filament::button color="gray" x-on:click="shown = ! shown">{{ __('system.phpinfo.show') }}</x-filament::button>
            <a class="ml-3 text-sm underline" href="{{ route('admin.phpinfo') }}" target="_blank" rel="noopener">{{ __('system.phpinfo.new_tab') }}</a>
            <template x-if="shown">
                <iframe src="{{ route('admin.phpinfo') }}" title="phpinfo" style="width:100%;height:70vh;border:1px solid rgba(128,128,128,.3);border-radius:.5rem;margin-top:.75rem;background:#fff"></iframe>
            </template>
        </div>
    </x-filament::section>

    <x-filament::section :heading="__('system.dns.title')" :description="__('system.dns.intro')">
        @forelse ($dns as $row)
            <h3 class="mt-2 font-semibold">{{ $row['domain'] }} <span class="text-sm font-normal text-gray-500">({{ $row['account'] }}{{ $row['direct'] ? ', '.__('system.dns.direct') : '' }})</span></h3>
            @foreach ($row['checks'] as $c)
                <div class="flex flex-wrap items-start justify-between gap-2 border-b border-gray-100 py-2 dark:border-white/10">
                    <div class="min-w-0">
                        <span class="font-medium">{{ $c['record'] }}</span>
                        @if ($c['found'])<code class="block break-all text-xs text-gray-500">{{ $c['found'] }}</code>@endif
                        @if ($c['detail'])<p class="text-sm">{{ $c['detail'] }}</p>@endif
                        @if ($c['suggestion'])<p class="text-sm">{{ __('system.dns.suggestion') }}</p><code class="block break-all rounded bg-gray-100 p-2 text-xs dark:bg-white/5">{{ $c['suggestion'] }}</code>@endif
                    </div>
                    <span class="rounded-full px-2 py-0.5 text-xs font-semibold" style="{{ $badge($c['status']) }}">{{ __('system.status.levels.'.$c['status']) }}</span>
                </div>
            @endforeach
        @empty
            <p class="text-sm">{{ __('system.dns.none') }}</p>
        @endforelse
    </x-filament::section>

    <x-filament::section :heading="__('system.about.title')" data-about>
        <div class="space-y-3 text-sm">
            <p>{{ __('system.about.positioning') }}</p>
            <p><span class="font-medium">{{ __('system.about.version') }}:</span> Kasmin {{ config('kasmin.version') }} ·
                <span class="font-medium">{{ __('system.about.licence') }}:</span> <a class="underline" href="https://www.gnu.org/licenses/agpl-3.0.html" target="_blank" rel="noopener">GNU AGPL-3.0</a> ·
                <a class="underline" href="https://github.com/kasmin-org/kasmin" target="_blank" rel="noopener">{{ __('system.about.source') }}</a> ·
                <a class="underline" href="{{ $aboutDocs }}" target="_blank" rel="noopener">{{ __('system.about.docs') }}</a></p>
            <div class="rounded-lg border border-gray-200 p-3 dark:border-white/10" data-disclaimer>
                <h3 class="mb-1 font-semibold">{{ __('system.disclaimer.title') }}</h3>
                <p>{{ \App\Support\System\Disclaimer::text() }}</p>
                @if ($disclaimer !== null)
                    <p class="mt-2 text-gray-500" data-disclaimer-accepted>{{ __('system.disclaimer.accepted', ['date' => $disclaimer['at']->isoFormat('LL'), 'name' => $disclaimer['name'], 'via' => __('system.disclaimer.via.'.$disclaimer['via'])]) }}</p>
                @else
                    <form method="post" action="{{ route('admin.system.disclaimer') }}" class="mt-3 space-y-2" data-disclaimer-form>@csrf
                        <p class="font-medium" style="color:#7a4b00">{{ __('system.disclaimer.not_accepted') }}</p>
                        <label class="flex items-start gap-2"><input type="checkbox" name="disclaimer" value="1" required class="mt-1"> <span>{{ __('system.disclaimer.accept') }}</span></label>
                        <x-filament::button type="submit" size="sm">{{ __('system.disclaimer.confirm') }}</x-filament::button>
                    </form>
                @endif
            </div>
        </div>
    </x-filament::section>

</x-filament-panels::page>
