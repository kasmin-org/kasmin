@if ($newer !== null)<p class="kasmin-block-small"><a href="{{ $newer['url'] }}">{{ __('dashboard.newer', ['version' => $newer['version']]) }}</a></p>@endif
<ul class="kasmin-rows">
    @foreach ($versions as $v)
        <li><span><a href="{{ $v['url'] }}" target="_blank" rel="noopener noreferrer">Kasmin {{ $v['version'] }}<span class="sr-only"> {{ __('dashboard.new_tab') }}</span></a>@if ($v['version'] === $installed) <small>{{ __('dashboard.installed') }}</small>@endif</span>@if ($v['date'])<span>{{ $v['date']->isoFormat('L') }}</span>@endif</li>
    @endforeach
</ul>
<p class="kasmin-block-small"><a href="{{ $changelog }}" target="_blank" rel="noopener noreferrer">{{ __('dashboard.changelog') }}<span class="sr-only"> {{ __('dashboard.new_tab') }}</span></a></p>
