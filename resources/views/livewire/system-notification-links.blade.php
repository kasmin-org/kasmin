{{-- Package 16: the button of a system notification (its goal in Kasmin) and the small second link (guide or system status).
     Review of package 16: a link to the documentation says to screen readers that it opens in a new tab. --}}
@php $links = $notification->links(); @endphp
@if ($links !== [])
    <p class="mt-2 flex flex-wrap items-center gap-3" data-notification-links>
        @foreach ($links as $i => $link)
            <a href="{{ $link['url'] }}" @if ($link['external']) target="_blank" rel="noopener" @endif
               @if ($i === 0) class="rounded-lg border px-3 py-1 font-semibold" style="border-color:currentColor;text-decoration:none" data-notification-button
               @else class="underline" style="font-size:.85em" data-notification-second @endif>{{ $link['label'] }}@if ($link['external'])<span class="sr-only"> {{ __('system.notifications.new_tab') }}</span>@endif</a>
        @endforeach
    </p>
@endif
