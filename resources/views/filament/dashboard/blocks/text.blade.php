{{-- $html is an HtmlString of the sanitiser (BlockText): simple formatting and links only. --}}
@if ($html !== null)<div class="kasmin-block-text">{{ $html }}</div>@else<p class="kasmin-block-none">{{ __('dashboard.empty.text') }}</p>@endif
