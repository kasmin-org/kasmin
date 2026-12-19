{{-- N11 (42): the name of a group in the list – in the tree indented, with a button for its subgroups; in a search or another order
     with the groups above it (App\Filament\Resources\Groups\Tables\GroupsTable). --}}
<span class="kasmin-group" style="--level: {{ $tree ? $level : 0 }}">
    @if ($tree && $subgroups > 0)
        <button type="button" class="kasmin-group-toggle" wire:click="toggleBranch({{ $id }})" aria-expanded="{{ $open ? 'true' : 'false' }}" aria-label="{{ __($open ? 'admin.group.close_branch' : 'admin.group.open_branch', ['name' => $name]) }}">
            <x-filament::icon :icon="$open ? 'heroicon-m-chevron-down' : 'heroicon-m-chevron-right'" />
        </button>
    @elseif ($tree && $branches)
        <span class="kasmin-group-toggle"></span>
    @endif
    <span>
        @if ($tree && $level > 0)<span class="sr-only">{{ __('admin.group.level', ['level' => $level + 1]) }}</span>@endif
        @if (! $tree && $above !== '')<span class="kasmin-group-path">{{ $above }}</span>@endif
        <a href="{{ $url }}" class="hover:underline">{{ $name }}</a>
    </span>
</span>
