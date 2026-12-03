{{-- The logo at the top left (02d): it links to the dashboard, which has no entry among the areas, so its text names
     the target of the link for screen readers and as a tooltip. --}}
<img src="{{ asset($dark ? 'brand/kasmin-logo-horizontal-on-dark.svg' : 'brand/kasmin-logo-horizontal.svg') }}"
     alt="{{ __('admin.areas.home') }}" title="{{ __('admin.areas.home') }}" class="h-full w-auto" data-brand>
