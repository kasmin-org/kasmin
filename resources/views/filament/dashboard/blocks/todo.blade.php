@php($done = collect($items)->where('done', true)->pluck('id'))
@if ($items === [])<p class="kasmin-block-none">{{ __($mayChange ? 'dashboard.empty.todo' : 'dashboard.empty.general') }}</p>@endif
<ul class="kasmin-todos">
    @foreach ($items as $item)
        <li wire:key="todo-{{ $item['id'] }}">
            @if ($mayChange)
                <label><input type="checkbox" class="fi-checkbox-input" @checked($item['done']) wire:change="tick('{{ $item['id'] }}', $event.target.checked)"><span @if ($item['done']) data-done @endif>{{ $item['text'] }}</span></label>
                <button type="button" wire:click="removeTodo('{{ $item['id'] }}')" class="kasmin-block-icon" aria-label="{{ __('dashboard.remove_todo', ['text' => $item['text']]) }}" title="{{ __('dashboard.remove') }}"><x-filament::icon icon="heroicon-m-x-mark" class="h-4 w-4" /></button>
            @else
                <span class="kasmin-todo-state"><x-filament::icon :icon="$item['done'] ? 'heroicon-m-check-circle' : 'heroicon-o-stop'" class="h-5 w-5 shrink-0" /><span class="sr-only">{{ __($item['done'] ? 'dashboard.done' : 'dashboard.open_todo') }}</span><span @if ($item['done']) data-done @endif>{{ $item['text'] }}</span></span>
            @endif
        </li>
    @endforeach
</ul>
@if ($mayChange)
    <form wire:submit="addTodo" class="kasmin-todo-new">
        <input type="text" class="kasmin-input" wire:model="newTodo" maxlength="200" aria-label="{{ __('dashboard.new_todo') }}" placeholder="{{ __('dashboard.new_todo') }}">
        <x-filament::button type="submit" size="sm" color="gray">{{ __('dashboard.add_todo') }}</x-filament::button>
    </form>
    @if ($done->isNotEmpty())<button type="button" wire:click="removeDone({{ $done->toJson() }})" class="kasmin-block-link">{{ trans_choice('dashboard.remove_done', $done->count(), ['count' => $done->count()]) }}</button>@endif
@endif
