{{-- Puts a value into the clipboard. Over plain http browsers have no clipboard for scripts: then a hidden field does it. Without JavaScript it is not
     shown (styles), the text can be marked by hand. --}}
@props(['value', 'what'])
<button type="button" {{ $attributes->class('mc-button mc-copy') }} aria-label="{{ __('mail_check.copy_what', ['what' => $what]) }}" data-copy="{{ $value }}" data-copied="{{ __('mail_check.copied') }}"
    onclick="(function (b) { var done = function () { var before = b.textContent; b.textContent = b.dataset.copied; b.nextElementSibling.textContent = b.dataset.copied; setTimeout(function () { b.textContent = before; b.nextElementSibling.textContent = ''; }, 2500); };
        var old = function () { var f = document.createElement('textarea'); f.value = b.dataset.copy; f.style.position = 'fixed'; f.style.opacity = '0'; b.after(f); f.select(); if (document.execCommand('copy')) { f.remove(); b.focus(); done(); } else { f.remove(); } };
        navigator.clipboard ? navigator.clipboard.writeText(b.dataset.copy).then(done, old) : old(); })(this)">{{ __('mail_check.copy') }}</button><span class="mc-hidden" role="status"></span>
