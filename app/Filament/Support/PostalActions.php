<?php

namespace App\Filament\Support;

use App\Filament\Resources\Letters\LetterResource;
use App\Models\Group;
use App\Models\Person;
use App\Support\Auth\Permissions;
use App\Support\Mail\Labels;
use App\Support\Mail\Letters;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\Checkbox;
use Filament\Notifications\Notification;
use Filament\Tables\Filters\SelectFilter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Letters for people without e-mail on the pages of people and groups (V10): address labels for a selection or a group,
 * "by post" switched on or off for a selection, and the filter that finds who has no e-mail address.
 */
class PostalActions
{
    /** @return list<BulkAction> */
    public static function bulk(): array
    {
        return [
            BulkAction::make('labels')->label(__('letters.labels.action'))->modalSubmitActionLabel(__('admin.do.pdf'))->icon('heroicon-o-tag')->visible(fn (): bool => Letters::used())
                ->schema(LetterResource::labelFields(people: true))
                ->action(fn (Collection $records, array $data) => self::labels(Person::query()->whereKey($records->modelKeys())->orderBy('last_name')->orderBy('first_name')->get(), $data, 'people')),
            BulkAction::make('postal_mail')->label(__('letters.bulk_postal'))->modalSubmitActionLabel(__('filament-actions::edit.single.modal.actions.save.label'))->icon('heroicon-o-envelope-open')
                ->visible(fn () => Letters::used() && Permissions::current('people', 'edit'))
                ->schema([Checkbox::make('postal_mail')->label(__('letters.postal_mail'))->helperText(__('letters.postal_mail_hint'))->default(true)])
                ->action(function (Collection $records, array $data) {
                    $count = 0;
                    foreach (Person::query()->whereKey($records->modelKeys())->whereNull('anonymised_at')->get() as $person) {
                        $person->postal_mail = (bool) ($data['postal_mail'] ?? false);
                        $count += $person->isDirty('postal_mail') && $person->save() ? 1 : 0;
                    }
                    Notification::make()->title(__('letters.bulk_postal_done', ['count' => $count]))->success()->send();
                })->deselectRecordsAfterCompletion(),
        ];
    }

    /**
     * The filter of the list of people: by post, without e-mail address and not by post (the ones to look at), by e-mail; without letters
     * (N11, 34) who can be reached at all.
     */
    public static function filter(): SelectFilter
    {
        $noEmail = fn (Builder $q) => $q->whereDoesntHave('contactPoints', fn (Builder $c) => $c->where('type', 'email'));

        return SelectFilter::make('post')->label(fn (): string => (string) __(Letters::used() ? 'letters.filter' : 'letters.reachable'))
            ->options(fn (): array => Letters::used() ? ['post' => __('letters.filter_post'), 'unreachable' => __('letters.filter_unreachable'), 'email' => __('letters.filter_email')]
                : ['unreachable' => __('letters.not_reachable'), 'email' => __('letters.filter_email')])
            ->query(fn (Builder $query, array $data) => match ($data['value'] ?? null) {
                'post' => $query->where('postal_mail', true),
                'unreachable' => $noEmail($query->when(Letters::used(), fn (Builder $q) => $q->where('postal_mail', false)))->whereDoesntHave('guardians'),
                'email' => $query->when(Letters::used(), fn (Builder $q) => $q->where('postal_mail', false))->whereHas('contactPoints', fn (Builder $c) => $c->where('type', 'email')),
                default => $query,
            });
    }

    /** Address labels of the members of a group (with its subgroups). */
    public static function groupLabels(): Action
    {
        return Action::make('labels')->label(__('letters.labels.action'))->modalSubmitActionLabel(__('admin.do.pdf'))->icon('heroicon-o-tag')->color('gray')
            ->visible(fn () => Letters::used() && Permissions::current('people'))
            ->schema(fn (Group $record) => LetterResource::labelFields(Labels::membersOf($record)->count(), Labels::$perPdf, people: true))
            // A big group in parts (F10): "1–200", "201–400" …
            ->action(fn (Group $record, array $data) => self::labels(Letters::part(Labels::membersOf($record), (int) ($data['part'] ?? 1), Labels::$perPdf), $data, 'group '.$record->id));
    }

    /**
     * @param  iterable<Person>  $people
     * @param  array<string, mixed>  $data
     */
    private static function labels(iterable $people, array $data, string $about): ?StreamedResponse
    {
        $found = Labels::forPeople($people, (bool) ($data['merge'] ?? false));
        try {
            $pdf = app(Labels::class)->pdf($found['addresses'], (string) ($data['layout'] ?? '3x8'), (int) ($data['start'] ?? 1), $about);
        } catch (RuntimeException $e) {
            Notification::make()->title($e->getMessage())->warning()->send();

            return null;
        }
        if ($found['missing'] > 0) {
            Notification::make()->title(__('letters.labels.missing', ['count' => $found['missing']]))->warning()->send();
        }

        return response()->streamDownload(fn () => print ($pdf), __('letters.labels.file').'.pdf', ['Content-Type' => 'application/pdf']);
    }
}
