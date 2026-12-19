{{-- N11 (S4): the functions switched on and off on other pages, with their state and the way there. --}}
<ul class="divide-y divide-gray-200 text-sm dark:divide-white/10" data-functions>
    @foreach (\App\Filament\Support\Functions::elsewhere() as $function)
        <li class="flex min-h-11 items-center justify-between gap-4 py-2" data-function="{{ $function['key'] }}">
            <a href="{{ $function['url'] }}" class="min-w-0 font-medium underline">{{ $function['name'] }}</a>
            <x-filament::badge class="shrink-0" :color="$function['on'] ? 'success' : 'gray'">{{ __($function['on'] ? 'switches.state.on' : 'switches.state.off') }}</x-filament::badge>
        </li>
    @endforeach
</ul>
