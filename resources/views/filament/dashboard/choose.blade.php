{{-- The blocks to add, each with one sentence. --}}
<ul class="kasmin-choose">
    @foreach ($types as $type => $about)
        <li>
            <button type="button" wire:click="addBlock('{{ $area }}', '{{ $type }}')" wire:loading.attr="disabled" @disabled($about['there']) data-add="{{ $type }}">
                <x-filament::icon :icon="$about['icon']" class="h-6 w-6 shrink-0" />
                <span><strong>{{ __('dashboard.blocks.'.$type.'.name') }}</strong><span>{{ $about['there'] ? __('dashboard.is_there') : __('dashboard.blocks.'.$type.'.about') }}</span></span>
            </button>
        </li>
    @endforeach
</ul>
