<?php

namespace App\Filament\Support;

use App\Filament\Resources\People\Pages\ListPeople;
use App\Filament\Resources\People\PersonResource;
use App\Models\Person;
use App\Support\Mail\Newsletter;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;

/**
 * The newsletter in the list of people (N11, 43): a filter, and people from outside who only get the newsletter are left out of the
 * list – with their number and a click to show them. A search, the filter of the newsletter and the click show them, with a badge.
 */
final class NewsletterColumns
{
    public static function filter(): SelectFilter
    {
        return SelectFilter::make('newsletter')->label(__('newsletter.mailing'))->options(fn (): array => array_filter((array) __('newsletter.states'), is_string(...)))->visible(fn (): bool => Newsletter::enabled())
            ->query(fn (Builder $query, array $data): Builder => Newsletter::limit($query, is_string($data['value'] ?? null) ? $data['value'] : ''));
    }

    /**
     * @param  Builder<Person>  $query
     * @return Builder<Person>
     */
    public static function hide(Builder $query, HasTable $livewire): Builder
    {
        return $livewire instanceof ListPeople && Newsletter::enabled() && ! $livewire->newsletterOnly && blank($livewire->getTableSearch()) && blank($livewire->getTableFilterState('newsletter')['value'] ?? null)
            ? Newsletter::without($query) : $query;
    }

    /** How many people of the list only get the newsletter, with the button to show or hide them; null without any. */
    public static function notice(HasTable $livewire): ?View
    {
        if (! $livewire instanceof ListPeople || ! Newsletter::enabled()) {
            return null;
        }
        $count = Newsletter::limit(PersonResource::getEloquentQuery()->whereNull('anonymised_at'), 'only')->count();

        return $count === 0 ? null : view('filament.newsletter-only', ['count' => $count, 'shown' => $livewire->newsletterOnly]);
    }

    /** Whether the person only gets the newsletter, for the badge in the column of the membership. */
    public static function only(Person $person): bool
    {
        return Newsletter::enabled() && isset(once(fn (): array => array_flip(Newsletter::ids('only')))[$person->id]);
    }
}
