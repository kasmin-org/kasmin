<?php

namespace App\Filament\Support;

use Closure;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\HtmlString;
use Throwable;

/**
 * "Change several" (since 0.66): rows are ticked, the button names their number ("Change 3"), and a window lists every property
 * that can be set for all of them (BulkProperty). Each property is ticked on its own; what is not ticked stays as it is.
 * Before saving, the window says how many rows change and which do not, with the reason; the rows that can change are
 * changed one by one, each in a transaction of its own, the others are named afterwards.
 */
final class BulkEdit
{
    /** At most this many rows in one go: more would not fit into one request on simple web hosting. */
    public const int MAX = 500;

    /** Rows named per reason in the window and the message. */
    private const int NAMED = 5;

    /**
     * @param  list<BulkProperty>  $properties
     * @param  Closure  $title  fn (Model $record): string, the name of a row in the reasons, e.g. "No. 412" or a name
     * @param  list<Component>  $extra  more fields below the properties (e.g. a reason)
     * @param  Closure|null  $preview  fn (Collection $records, array $data, list<string> $keys): array{ok: int, refused: array<string, list<string>>}, instead of asking every property
     * @param  Closure|null  $apply  fn (Collection $records, array $data, list<string> $keys): array{changed: int, refused: array<string, list<string>>}, instead of every property one by one
     */
    public static function make(array $properties, Closure $title, array $extra = [], ?string $footer = null, int $max = self::MAX, ?Closure $preview = null, ?Closure $apply = null): BulkAction
    {
        $name = function (mixed $record) use ($title): string {
            $named = $title($record);

            return is_scalar($named) ? (string) $named : '';
        };
        $allowed = fn (): array => array_values(array_filter($properties, fn (BulkProperty $p) => $p->isAllowed()));
        /** @var Closure(array<string, mixed>): list<string> $ticked */
        $ticked = fn (array $data): array => array_values(array_map(fn (BulkProperty $p) => $p->key, array_filter($allowed(), fn (BulkProperty $p) => (bool) ($data['change_'.$p->key] ?? false))));
        $preview ??= function (Collection $records, array $data, array $keys) use ($allowed, $name): array {
            $ok = 0;
            $refused = [];
            foreach ($records as $record) {
                if (! $record instanceof Model) {
                    continue;
                }
                $why = self::firstReason($allowed(), self::strings($keys), $record, self::data($data));
                if ($why === null) {
                    $ok++;
                } else {
                    $refused[$why][] = $name($record);
                }
            }

            return ['ok' => $ok, 'refused' => $refused];
        };
        $apply ??= function (Collection $records, array $data, array $keys) use ($allowed, $name): array {
            $changed = 0;
            $refused = [];
            $keys = self::strings($keys);
            $data = self::data($data);
            foreach ($records as $record) {
                if (! $record instanceof Model) {
                    continue;
                }
                try {
                    $why = DB::transaction(function () use ($allowed, $keys, $record, $data): ?string {
                        $fresh = $record->fresh() ?? $record; // read again: somebody may have changed it while the window was open
                        $why = self::firstReason($allowed(), $keys, $fresh, $data);
                        if ($why !== null) {
                            return $why;
                        }
                        foreach ($allowed() as $property) {
                            if (in_array($property->key, $keys, true)) {
                                $property->applyTo($fresh, $data);
                            }
                        }

                        return null;
                    });
                } catch (Throwable $e) {
                    report($e);
                    $why = (string) __('admin.bulk_edit.failed');
                }
                if ($why === null) {
                    $changed++;
                } else {
                    $refused[$why][] = $name($record);
                }
            }

            return ['changed' => $changed, 'refused' => $refused];
        };

        return BulkAction::make('bulk_edit')->label(__('admin.bulk_edit.button'))->icon('heroicon-o-pencil-square')->color('primary')
            ->extraAttributes(fn () => ListDefaults::countingAttributes((string) __('admin.bulk_edit.counted')), merge: true)
            ->visible(fn (): bool => $allowed() !== [])
            ->modalHeading(fn (Collection $records): string => trans_choice('admin.bulk_edit.heading', $records->count(), ['count' => $records->count()]))
            ->modalWidth('2xl')
            ->modalSubmitActionLabel(__('admin.bulk_edit.submit'))
            ->modalSubmitAction(fn ($action, Collection $records) => $records->count() > $max ? false : $action)
            ->schema(function (Collection $records) use ($allowed, $ticked, $extra, $footer, $max, $preview): array {
                if ($records->count() > $max) {
                    return [Text::make(__('admin.bulk_edit.too_many', ['max' => $max]))];
                }
                $rows = [];
                foreach ($allowed() as $property) {
                    $on = fn (Get $get): bool => (bool) $get('change_'.$property->key);
                    $rows[] = Group::make([
                        Checkbox::make('change_'.$property->key)->label($property->label)->live()
                            ->helperText($property->getHint()),
                        // Live, so that "What happens" is right before saving.
                        Group::make(array_map(fn (Component $c) => match (true) {
                            $c instanceof TextInput => $c->live(debounce: 500), $c instanceof Field => $c->live(), default => $c
                        }, $property->components($on)))->visible($on),
                    ]);
                }

                return [
                    ...$rows,
                    ...array_map(fn (Component $c) => $c->visible(fn (Component $component) => $ticked(self::state($component)) !== []), $extra),
                    Section::make(__('admin.bulk_edit.what_happens'))->compact()->visible(fn (Component $component) => $ticked(self::state($component)) !== [])->schema([
                        Text::make(function (Component $component) use ($records, $ticked, $preview, $footer): HtmlString {
                            $data = self::state($component);
                            $result = self::result($preview($records, $data, $ticked($data)), 'ok');

                            return self::summary($result['count'], $result['refused'], $footer);
                        }),
                    ]),
                ];
            })
            ->action(function (Collection $records, array $data) use ($ticked, $max, $apply): void {
                $keys = $ticked($data);
                if ($records->count() > $max) {
                    Notification::make()->title(__('admin.bulk_edit.too_many', ['max' => $max]))->danger()->send();

                    throw new Halt;
                }
                if ($keys === []) {
                    Notification::make()->title(__('admin.bulk_edit.nothing'))->warning()->send();

                    throw new Halt;
                }
                $result = self::result($apply($records, $data, $keys), 'changed');
                Notification::make()->title(trans_choice('admin.bulk_edit.done', $result['count'], ['count' => $result['count']]))
                    ->body($result['refused'] !== [] ? self::summary(null, $result['refused']) : null)
                    ->color($result['refused'] === [] ? 'success' : 'warning')->send();
            })
            ->deselectRecordsAfterCompletion();
    }

    /**
     * Everything typed into the window so far.
     *
     * @return array<string, mixed>
     */
    private static function state(Component $component): array
    {
        $state = $component->getRootContainer()->getRawState();

        return self::data(is_array($state) ? $state : $state->toArray());
    }

    /**
     * @param  array<mixed>  $data
     * @return array<string, mixed>
     */
    private static function data(array $data): array
    {
        $out = [];
        foreach ($data as $key => $value) {
            $out[(string) $key] = $value;
        }

        return $out;
    }

    /**
     * @param  array<mixed>  $values
     * @return list<string>
     */
    private static function strings(array $values): array
    {
        return array_values(array_filter($values, is_string(...)));
    }

    /**
     * The result of a preview or a change, as the window shows it.
     *
     * @return array{count: int, refused: array<string, list<string>>}
     */
    private static function result(mixed $result, string $count): array
    {
        $result = is_array($result) ? $result : [];
        $refused = [];
        foreach (is_array($result['refused'] ?? null) ? $result['refused'] : [] as $reason => $titles) {
            $refused[(string) $reason] = self::strings(is_array($titles) ? $titles : []);
        }

        return ['count' => is_int($result[$count] ?? null) ? $result[$count] : 0, 'refused' => $refused];
    }

    /**
     * @param  list<BulkProperty>  $properties
     * @param  list<string>  $keys
     * @param  array<string, mixed>  $data
     */
    private static function firstReason(array $properties, array $keys, Model $record, array $data): ?string
    {
        foreach ($properties as $property) {
            if (in_array($property->key, $keys, true) && ($why = $property->whyNot($record, $data)) !== null) {
                return $why;
            }
        }

        return null;
    }

    /**
     * "2 change. 1 does not: No. 398 – lies in the closed period 2026." Escaped text, one reason per line.
     *
     * @param  array<string, list<string>>  $refused
     */
    public static function summary(?int $ok, array $refused, ?string $footer = null): HtmlString
    {
        $lines = [];
        if ($ok !== null) {
            $lines[] = e(trans_choice('admin.bulk_edit.will_change', $ok, ['count' => $ok]));
        }
        foreach ($refused as $reason => $titles) {
            $named = implode(', ', array_slice($titles, 0, self::NAMED)).(count($titles) > self::NAMED ? ' …' : '');
            $lines[] = e(trans_choice('admin.bulk_edit.will_not', count($titles), ['count' => count($titles), 'reason' => $reason, 'names' => $named]));
        }
        if ($footer !== null) {
            $lines[] = e($footer);
        }

        return new HtmlString(implode('<br>', $lines));
    }
}
