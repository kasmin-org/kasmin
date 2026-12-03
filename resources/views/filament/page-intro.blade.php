{{-- 02h: what the page is for (PageExplanation), with the link to its help right after it. --}}
@if ($explanation)
    <p class="fi-header-subheading" data-page-explanation style="margin-top:.35rem;font-size:.95rem;line-height:1.45">{{ $explanation }}</p>
@endif
@include('filament.help-link', ['url' => $url])
