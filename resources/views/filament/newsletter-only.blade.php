{{-- N11 (43): people who only get the newsletter are not in the list of people until asked for (App\Filament\Support\NewsletterColumns). --}}
<span data-newsletter-only="{{ $count }}">
    {{ trans_choice($shown ? 'newsletter.only_shown' : 'newsletter.only_hidden', $count, ['count' => $count]) }}
    <button type="button" class="underline" wire:click="$toggle('newsletterOnly')">{{ __($shown ? 'newsletter.hide_only' : 'newsletter.show_only') }}</button>
</span>
