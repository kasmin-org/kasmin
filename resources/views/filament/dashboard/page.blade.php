@php($start = json_encode(['columns' => \App\Support\Dashboard\Grid::COLUMNS, 'minWidth' => \App\Support\Dashboard\Grid::MIN_WIDTH, 'minHeight' => \App\Support\Dashboard\Grid::MIN_HEIGHT, 'maxHeight' => \App\Support\Dashboard\Grid::MAX_HEIGHT, 'texts' => __('dashboard.said')]))
<x-filament-panels::page>
    {{-- The parts that come and go stand in elements that stay: a grid moved in the page would lose its behaviour. --}}
    <div wire:key="arranging" style="display:contents">
    @if ($arranging)
        {{-- Stays in sight while the page is scrolled: what to do, and the way out. --}}
        <div class="kasmin-arranging" data-arranging>
            <p>{{ __('dashboard.arranging') }} <span class="kasmin-only-wide">{{ __('dashboard.arranging_wide') }}</span></p>
            <x-filament::button wire:click="finish" icon="heroicon-m-check" size="sm">{{ __('dashboard.arrange_done') }}</x-filament::button>
        </div>
    @endif
    </div>
    @foreach ($areas as $area => $a)
        @continue($a['blocks'] === [] && ! $arranging)
        <section wire:key="area-{{ $area }}" class="kasmin-dashboard-area" data-dashboard-area="{{ $area }}" @if ($headings) aria-labelledby="area-{{ $area }}" @endif>
            <div wire:key="head-{{ $area }}">
            @if ($headings)
                <div class="kasmin-area-head">
                    <div>
                        <h2 id="area-{{ $area }}">{{ __('dashboard.areas.'.$area) }}</h2>
                        @if ($arranging)<p>{{ $a['changing'] ? __('dashboard.area_hints.'.$area) : __('dashboard.area_locked') }}</p>@endif
                    </div>
                    @if ($a['changing'])
                        <div class="kasmin-area-actions">
                            @if ($a['changed']){{ ($this->resetAreaAction)(['area' => $area]) }}@endif
                            {{ ($this->addBlockAction)(['area' => $area]) }}
                        </div>
                    @endif
                </div>
            @endif
            @if ($a['blocks'] === [])
                <p class="kasmin-area-empty">{{ __('dashboard.area_empty') }}</p>
            @endif
            </div>
            <div wire:key="grid-{{ $area }}" class="kasmin-grid" x-data="kasminDashboard({{ $start }})" data-grid="{{ $area }}" @if ($a['changing']) data-changing @endif>
                @foreach ($a['blocks'] as $b)
                    @php($block = $b['block'])
                    <article wire:key="block-{{ $area }}-{{ $block->id }}" class="kasmin-block" data-block="{{ $block->id }}" data-type="{{ $block->type }}" aria-labelledby="title-{{ $area }}-{{ $block->id }}"
                             data-x="{{ $block->x }}" data-y="{{ $block->y }}" data-w="{{ $block->w }}" data-h="{{ $block->h }}" @if ($block->fit) data-fit @endif
                             style="--x:{{ $block->x + 1 }};--y:{{ $block->y + 1 }};--w:{{ $block->w }};--h:{{ $block->h }}">
                        <div class="kasmin-block-inner">
                            <header>
                                @if ($a['changing'])
                                    <button type="button" class="kasmin-grip" id="grip-{{ $area }}-{{ $block->id }}" x-on:pointerdown="drag($event)" x-on:keydown="key($event)" aria-label="{{ __('dashboard.move_block', ['name' => $b['heading']]) }}" title="{{ __('dashboard.move') }}"><x-filament::icon icon="heroicon-m-bars-2" class="h-5 w-5" /></button>
                                @endif
                                <x-filament::icon :icon="$b['icon']" class="kasmin-block-sign h-5 w-5" />
                                <h3 id="title-{{ $area }}-{{ $block->id }}" @unless ($headings) aria-level="2" @endunless>{{ $b['heading'] }}</h3>
                                @if ($a['changing'])
                                    @include('filament.dashboard.menu')
                                @endif
                            </header>
                            @if ($b['hidden'] !== null)
                                <p class="kasmin-block-none" data-not-shown="{{ $b['hidden'] }}">{{ __('dashboard.hidden.'.$b['hidden']) }}</p>
                            @else
                                {{-- While arranging nothing in a block can be clicked by mistake; one with a height of its own scrolls with the keys, too. --}}
                                <div class="kasmin-block-body" @if ($a['changing']) inert @elseif (! $block->fit) tabindex="0" role="group" aria-labelledby="title-{{ $area }}-{{ $block->id }}" @endif>
                                    @if ($b['later'])
                                        @livewire(\App\Livewire\DashboardBlock::class, ['area' => $area, 'block' => $block->id, 'defer.bundle' => true], key($b['key']))
                                    @else
                                        @livewire(\App\Livewire\DashboardBlock::class, ['area' => $area, 'block' => $block->id], key($b['key']))
                                    @endif
                                </div>
                            @endif
                        </div>
                        @if ($a['changing'])<span class="kasmin-resize" x-on:pointerdown="resize($event)" title="{{ __('dashboard.resize') }}" aria-hidden="true"></span>@endif
                    </article>
                @endforeach
                <div class="kasmin-target" x-ref="target" x-show="moving" x-cloak wire:ignore></div>
                <p class="sr-only" role="status" x-text="said" wire:ignore></p>
            </div>
        </section>
    @endforeach
</x-filament-panels::page>
