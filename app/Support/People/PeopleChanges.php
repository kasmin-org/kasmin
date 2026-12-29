<?php

namespace App\Support\People;

use App\Models\Person;
use App\Models\PersonField;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * "Change several" for people – the same rules for the admin interface and for REST and MCP: "by post" and the own fields of
 * the kinds text, number, date and choice in the area people. Never unique fields, automatic numbers or fields of another
 * area (e.g. health): a value shared by many is wrong there, or the data is confidential. What is not named stays as it is.
 * Each person is changed in a transaction of its own; who cannot be changed is named with the reason. Who may change which
 * property is checked by the caller (rights of the person in the interface, scopes of the token).
 */
final class PeopleChanges
{
    /** Own fields check more per person: fewer at once than in other lists. */
    public const int MAX = 200;

    /**
     * The own fields that can be set for many people at once.
     *
     * @return list<PersonField>
     */
    public static function fields(): array
    {
        return array_values(PersonField::query()->where('active', true)->whereIn('type', ['text', 'number', 'date', 'choice'])
            ->where('view_area', 'people')->with('choices')->orderBy('sort')->orderBy('name')->get()
            ->reject(fn (PersonField $f) => $f->isUnique())->all());
    }

    /** Why the person cannot be changed, in plain words; null: it can. */
    public static function whyNot(Person $person): ?string
    {
        return $person->getAttribute('anonymised_at') !== null ? (string) __('admin.bulk_edit.anonymised') : null;
    }

    /**
     * What a change would do: how many people change, and who does not with the reason.
     *
     * @param  iterable<Person>  $people
     * @return array{changed: int, refused: array<string, list<string>>}
     */
    public static function preview(iterable $people): array
    {
        $ok = 0;
        $refused = [];
        foreach ($people as $person) {
            $why = self::whyNot($person);
            if ($why === null) {
                $ok++;
            } else {
                $refused[$why][] = $person->fullName();
            }
        }

        return ['changed' => $ok, 'refused' => $refused];
    }

    /**
     * Changes the people one by one.
     *
     * @param  iterable<Person>  $people
     * @param  array{postal_mail?: bool, fields?: array<int, mixed>}  $set  fields: field id => value
     * @return array{changed: int, refused: array<string, list<string>>}
     */
    public static function apply(iterable $people, array $set): array
    {
        $changed = 0;
        $refused = [];
        foreach ($people as $person) {
            try {
                $why = DB::transaction(function () use ($person, $set): ?string {
                    $fresh = $person->fresh() ?? $person; // read again: somebody may have changed it in the meantime
                    $why = self::whyNot($fresh);
                    if ($why === null) {
                        self::set($fresh, $set);
                    }

                    return $why;
                });
            } catch (ValidationException $e) {
                $first = Arr::first(Arr::flatten($e->errors()));
                $why = is_string($first) ? $first : (string) __('admin.bulk_edit.failed');
            } catch (Throwable $e) {
                report($e);
                $why = (string) __('admin.bulk_edit.failed');
            }
            if ($why === null) {
                $changed++;
            } else {
                $refused[$why][] = $person->fullName();
            }
        }

        return ['changed' => $changed, 'refused' => $refused];
    }

    /**
     * Sets the properties for one person, through the services that change them one by one.
     *
     * @param  array{postal_mail?: bool, fields?: array<int, mixed>}  $set
     *
     * @throws ValidationException
     */
    public static function set(Person $person, array $set): void
    {
        if (array_key_exists('postal_mail', $set)) {
            $person->postal_mail = $set['postal_mail'];
            $person->save();
        }
        if (($set['fields'] ?? []) !== []) {
            app(PersonFields::class)->setMany($person, $set['fields']);
        }
    }
}
