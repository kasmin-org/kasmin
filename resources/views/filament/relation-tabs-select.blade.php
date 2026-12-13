{{-- G34 (N9c): the tabs below a record as a select list on a phone (App\Filament\Support\RelationTabsAsSelect). --}}
@php($id = 'kasmin-relation-tab-'.$this->getId())
<div class="kasmin-relation-select md:hidden" data-relation-select>
    <label for="{{ $id }}" class="fi-fo-field-label-content mb-1 block text-sm font-medium">{{ __('admin.relation_tabs') }}</label>
    <x-filament::input.wrapper>
        <x-filament::input.select id="{{ $id }}" wire:model.live="activeRelationManager">
            @foreach ($options as $key => $label)
                <option value="{{ $key }}">{{ $label }}</option>
            @endforeach
        </x-filament::input.select>
    </x-filament::input.wrapper>
</div>
