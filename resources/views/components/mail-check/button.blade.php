{{-- Checks again. "mode": livewire – calls checkMail() of the page; form – sends the form around it with check=<name>; null – no button. --}}
@props(['check' => 'all', 'mode' => 'livewire', 'label' => null, 'what' => null])
@php $text = $label ?? __($check === 'all' ? 'mail_check.check_all' : 'mail_check.check'); $spoken = $what !== null ? __('mail_check.check_what', ['what' => $what]) : null; @endphp
@if ($mode === 'livewire')
    <button type="button" {{ $attributes->class('mc-button') }} wire:click="checkMail(@js($check))" wire:loading.attr="disabled" wire:target="checkMail" @if ($spoken) aria-label="{{ $spoken }}" @endif data-check-again="{{ $check }}">{{ $text }}</button>
@elseif ($mode === 'form')
    <button type="submit" {{ $attributes->class('mc-button') }} name="check" value="{{ $check }}" formnovalidate @if ($spoken) aria-label="{{ $spoken }}" @endif data-check-again="{{ $check }}">{{ $text }}</button>
@endif
