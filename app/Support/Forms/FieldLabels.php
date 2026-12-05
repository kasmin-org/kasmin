<?php

namespace App\Support\Forms;

use App\Casts\OneText;
use App\Models\Form;
use App\Models\FormField;
use App\Support\System\SystemNotifications;
use App\Support\System\SystemStatus;

/**
 * A label appears only once in a form (R14): two fields "Allergies" in one form cannot be told apart in lists, exports, mail
 * placeholders and the summary. Labels count as the same without regard to case and spaces at the ends or in between.
 * Forms made before 0.34 may still have the same label twice: Kasmin does not rename them, it reports them (system status
 * and a system notification) until somebody changes one of them.
 */
final class FieldLabels
{
    public const string NOTIFICATION = 'form_duplicate_labels';

    public static function normalise(mixed $label): string
    {
        return mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', (string) (OneText::of($label) ?? ''))));
    }

    /**
     * The labels that appear more than once, as written the first time.
     *
     * @param  iterable<mixed>  $labels
     * @return list<string>
     */
    public static function duplicates(iterable $labels): array
    {
        $seen = [];
        $double = [];
        foreach ($labels as $label) {
            $key = self::normalise($label);
            if ($key === '') {
                continue;
            }
            if (isset($seen[$key]) && ! isset($double[$key])) {
                $double[$key] = $seen[$key];
            }
            $seen[$key] ??= trim((string) OneText::of($label));
        }

        return array_values($double);
    }

    /**
     * The message for a form with these labels twice.
     *
     * @param  list<string>  $duplicates
     */
    public static function message(array $duplicates): string
    {
        return (string) __('forms.duplicate_labels', ['labels' => implode(', ', $duplicates)]);
    }

    /**
     * Forms that have a label twice today.
     *
     * @return list<array{form: Form, labels: list<string>}>
     */
    public static function existing(): array
    {
        $found = [];
        foreach (Form::query()->with('fields')->orderBy('id')->get() as $form) {
            $labels = self::duplicates($form->fields->map(fn (FormField $f) => $f->label));
            if ($labels !== []) {
                $found[] = ['form' => $form, 'labels' => $labels];
            }
        }

        return $found;
    }

    /** @return list<array<string, mixed>> a check of the system status, only while there are such forms */
    public static function checks(): array
    {
        $found = self::existing();
        if ($found === []) {
            return [];
        }

        return [[
            'key' => 'form_labels', 'label' => __('forms.duplicate_labels_check'), 'status' => 'warning', 'url' => SystemStatus::docsUrl('admin/forms'),
            'detail' => implode(' · ', array_map(fn (array $f) => $f['form']->label().': '.implode(', ', $f['labels']), $found)),
        ]];
    }

    /** Raises the system notification while a form has a label twice, resolves it afterwards. */
    public static function notify(SystemNotifications $notifications): void
    {
        $found = self::existing();
        if ($found === []) {
            $notifications->resolve(self::NOTIFICATION);

            return;
        }
        $forms = implode(', ', array_map(fn (array $f) => $f['form']->label(), $found));
        $notifications->raise(self::NOTIFICATION, 'warning',
            ['de' => (string) trans('forms.duplicate_labels_title', [], 'de'), 'en' => (string) trans('forms.duplicate_labels_title', [], 'en')],
            ['de' => (string) trans('forms.duplicate_labels_notice', ['forms' => $forms], 'de'), 'en' => (string) trans('forms.duplicate_labels_notice', ['forms' => $forms], 'en')],
            url('/admin/forms'));
    }
}
