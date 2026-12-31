<?php

namespace App\Filament\Support;

use App\Support\Input\BrowserCheck;
use App\Support\Input\DateText;
use App\Support\Input\EmailWithDomain;
use App\Support\Input\KeepsStored;
use App\Support\Input\NotBelow;
use App\Support\Input\PhoneNumber;
use App\Support\Input\WebAddress;
use Closure;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Carbon;
use Illuminate\Support\MessageBag;
use Illuminate\Support\Str;
use Livewire\Component;
use Throwable;

use function Livewire\on;

/**
 * Every field of the administration that is typed into is checked when it is left – declared here once for all fields, nothing to add to a field.
 *
 *   TextInput::make('min_age')->numeric()->minValue(0)
 *     -> the rules the server checks, as far as a browser can check them, stand at the field: data-check='{"n":"Minimum age","r":[["numeric"],["min","0"]]}'
 *     -> resources/js/field-check-admin.js checks them when the field is left, without a request, and says the same as the server would
 *
 * Fields that need the server (an address somebody else has, the period of a booking) ask it with CheckOnBlur. What only saving can find out – a
 * name that is taken – is said then. FieldChecksTest walks through all forms and finds a field whose rules neither the browser nor CheckOnBlur checks.
 */
final class FieldChecks
{
    /** Checks that Laravel's rules of the same name bring; the texts are those of lang/<language>/validation.php. */
    private const array RULES = ['required', 'required_with', 'numeric', 'integer', 'min', 'max', 'after', 'after_or_equal', 'before', 'before_or_equal',
        'regex', 'starts_with', 'alpha_dash'];

    /** Rules that need no check of their own: they refuse nothing somebody can type, or another check says the same. */
    private const array SILENT = ['nullable', 'string', 'bail', 'sometimes', 'date', 'email', 'url'];

    public static function configure(): void
    {
        Field::configureUsing(fn (Field $field): Field => $field
            // Filament writes the first letter of the name small ("Das Feld passphrase …"): the name is written as the field shows it.
            ->validationAttribute(fn (Field $component): string => self::name($component))
            ->extraFieldWrapperAttributes(fn (Field $component): array => self::attributes($component), merge: true));
        TextInput::configureUsing(fn (TextInput $input): TextInput => $input
            ->telRegex('/^/') // PhoneNumber is the only rule
            ->rule(fn (TextInput $component): PhoneNumber => new PhoneNumber(StoredValue::of($component)), fn (TextInput $component): bool => $component->getType() === 'tel')
            ->rule(fn (TextInput $component): EmailWithDomain => new EmailWithDomain(StoredValue::of($component)), fn (TextInput $component): bool => $component->isEmail())
            ->rule(fn (TextInput $component): WebAddress => new WebAddress(StoredValue::of($component)), fn (TextInput $component): bool => $component->isUrl()));
        // A message goes with the value it was about: otherwise the answer to any later request of the page would bring it back.
        on('update', function (Component $livewire, string $path): void {
            $errors = $livewire->getErrorBag();
            if ($errors instanceof MessageBag && $errors->has($path)) {
                $livewire->setErrorBag(array_diff_key($errors->getMessages(), [$path => true]));
            }
        });
    }

    /**
     * For the second value of a pair, two numbers or two days: not smaller than the first one, a field beside it.
     *
     * @param  array{0: string, 1: string}|null  $stored  where the two values are stored, when that is not under the names of the fields
     */
    public static function notBelow(string $first, string $firstLabel, ?string $message = null, ?array $stored = null): Closure
    {
        return fn (Field $component): NotBelow => new NotBelow($component->resolveRelativeStatePath($first), $firstLabel, $message,
            [StoredValue::at($component, $stored[0] ?? $first), StoredValue::at($component, $stored[1] ?? $component->getName())]);
    }

    /** The name of the field in messages, as the page shows it. */
    public static function name(Field $field): string
    {
        $label = $field->getLabel();

        return trim($label instanceof Htmlable ? html_entity_decode(strip_tags($label->toHtml()), ENT_QUOTES | ENT_HTML5, 'UTF-8') : (string) $label);
    }

    /** Whether something is typed or chosen in one ordinary element, which the browser can read. */
    public static function typed(Field $field): bool
    {
        return $field instanceof TextInput || $field instanceof Textarea || $field instanceof DateTimePicker
            || ($field instanceof Select && $field->isNative() && ! $field->isMultiple() && ! $field->isSearchable());
    }

    /**
     * What the browser checks when the field is left.
     *
     * @return array{n: string, p: string|null, r: list<array<int, mixed>>}|null
     */
    public static function of(Field $field): ?array
    {
        if (! ($field instanceof TextInput || $field instanceof Textarea || $field instanceof DateTimePicker || $field instanceof Select) || ! self::typed($field) || $field->isDisabled() || (! $field instanceof Select && $field->isReadOnly())) {
            return null;
        }
        $messages = $field->getValidationMessages();
        $checks = $field instanceof DateTimePicker ? [['date', null, $field->hasDate() ? DateText::message() : (string) __('dates.invalid_time')]] : [];
        foreach ($field->getValidationRules() as $rule) {
            $check = self::check($field, $rule);
            if ($check !== null) {
                $kept = $rule instanceof KeepsStored ? $rule->kept() : [];
                $check[2] = $rule instanceof BrowserCheck ? $check[2] : ($messages[$check[0]] ?? $check[2]); // such a rule brings its own message
                $checks[] = match (true) {
                    $kept !== [] => [...$check, $kept],
                    $check[2] !== null => $check,
                    default => $check[1] === null ? [$check[0]] : [$check[0], $check[1]],
                };
            }
        }

        return $checks === [] ? null : ['n' => $field->getValidationAttribute(), 'p' => $field->getStatePath(), 'r' => $checks];
    }

    /**
     * The rules of the field that the browser cannot check, by a name that says which one it is.
     *
     * @return list<string>
     */
    public static function onlyOnTheServer(Field $field): array
    {
        $left = [];
        foreach ($field->getValidationRules() as $rule) {
            $name = is_string($rule) ? Str::before($rule, ':') : get_debug_type($rule);
            // Closures of Filament (textual state, finite numbers) and of DateField refuse only what a browser never sends, or what the check of the date says.
            $file = $rule instanceof Closure ? (string) (new \ReflectionFunction($rule))->getFileName() : '';
            $own = str_starts_with($file, base_path('vendor/')) || str_ends_with($file, 'DateField.php');
            if (! $own && ! in_array($name, self::SILENT, true) && self::check($field, $rule) === null && ($name !== 'max' || self::numeric($field))) {
                $left[] = $name;
            }
        }

        return $left;
    }

    /** @return array{data-check?: string} */
    private static function attributes(Field $field): array
    {
        $checks = self::of($field);

        // Filament prints these attributes as they are.
        return $checks === null ? [] : ['data-check' => e(json_encode($checks, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR))];
    }

    private static function numeric(Field $field): bool
    {
        return $field instanceof TextInput && ($field->isNumeric() || $field->isInteger());
    }

    /** @return array{0: string, 1: mixed, 2: string|null}|null name, what the check needs to know, and its message where it is not the usual one */
    private static function check(Field $field, mixed $rule): ?array
    {
        if ($rule instanceof BrowserCheck) {
            return $rule->browserCheck();
        }
        if (! is_string($rule)) {
            return null;
        }
        [$name, $parameter] = [...explode(':', $rule, 2), ''];
        if (! in_array($name, self::RULES, true)) {
            return null;
        }

        return match ($name) {
            // A text cannot get longer than allowed (maxlength).
            'max' => self::numeric($field) ? [$name, $parameter, null] : null,
            'regex' => ($pattern = self::pattern($parameter)) === null ? null : [$name, $pattern, null],
            'required_with' => [$name, array_map(fn (string $path): string => '@'.$path, explode(',', $parameter)), null],
            'starts_with' => [$name, explode(',', $parameter), null],
            'after', 'after_or_equal', 'before', 'before_or_equal' => [$name, self::day($field, $parameter), null],
            default => [$name, $parameter === '' ? null : $parameter, null],
        };
    }

    /** Another field ("@data.starts_at") or a day and time as this field writes it. */
    private static function day(Field $field, string $parameter): string
    {
        if (preg_match('/^[+-]?\d|^(now|today|tomorrow|yesterday)\b/', $parameter) !== 1) {
            return '@'.$parameter;
        }
        try {
            $time = $field instanceof DateTimePicker && $field->hasTime();
            $day = Carbon::parse($parameter);

            return $time ? $day->setTimezone($field->getTimezone())->format('Y-m-d H:i') : $day->format('Y-m-d');
        } catch (Throwable) {
            return '@'.$parameter;
        }
    }

    /**
     * A pattern of PHP for the browser, or null where the two languages differ.
     *
     * @return array{0: string, 1: string}|null source and flags
     */
    private static function pattern(string $pattern): ?array
    {
        $end = strrpos($pattern, $pattern[0] ?? '/');
        $flags = str_replace('D', '', substr($pattern, (int) $end + 1)); // without the flag "m" $ is the very end there anyway
        $source = substr($pattern, 1, (int) $end - 1);
        if ($end === false || $end === 0 || preg_match('/[^iu]/', $flags) === 1 || preg_match('/\\\\[AZzhHRQE]|\\\\x\{|\[\[:|\(\?[^:=!]|[*+?}]\+/', $source) === 1) {
            return null;
        }

        return [$source, $flags];
    }
}
