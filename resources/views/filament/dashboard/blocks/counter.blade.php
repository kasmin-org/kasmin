@if ($group === false)
    <p class="kasmin-block-none">{{ __('dashboard.group_gone') }}</p>
@else
    <p class="kasmin-count" data-count>{{ \Illuminate\Support\Number::format($count, locale: app()->getLocale()) }}</p>
@endif
