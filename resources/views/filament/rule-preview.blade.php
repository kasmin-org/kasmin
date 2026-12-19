{{-- N11 (37): the rules in plain words and how many people they fit, before they are saved (App\Filament\Support\RuleEditor). --}}
<div role="status" class="text-sm" data-rule-preview>
    @if ($sentence !== '')
        <p><span class="font-medium">{{ __('rules.in_words') }}</span> {{ $sentence }}</p>
    @endif
    @if ($locked)
        <p class="mt-2" data-rules-locked>{{ __('rules.locked') }}</p>
    @endif
    @if ($count !== null)
        <p class="font-medium" data-rule-count="{{ $count }}">{{ trans_choice('rules.fit', $count, ['count' => $count]) }}</p>
    @endif
</div>
