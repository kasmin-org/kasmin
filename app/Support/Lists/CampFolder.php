<?php

namespace App\Support\Lists;

use App\Models\Event;
use App\Models\Participation;
use App\Models\Person;
use App\Support\Forms\Forms;
use App\Support\Forms\FormValue;
use App\Support\Install\Requirements;
use App\Support\System\Docs;
use Barryvdh\DomPDF\Facade\Pdf;
use RuntimeException;

/**
 * Camp folder (SF26): one page per child with emergency contacts and safety sheet, confidential.
 *
 * The only function of Kasmin that needs more than 128 MB (0.48, review 0.45 / 5): one PDF with a page per person, which
 * DomPDF builds in memory as a whole – more than about 60 people need more than 128 MB. It asks for MEMORY_MB for its
 * request; where the server does not allow that, the button is greyed out, the system status says so and REST answers
 * with a clear error instead of breaking off in the middle of the PDF (docs/admin/hosting.md).
 */
class CampFolder
{
    /** The memory_limit the camp folder needs (the exception to the 128 MB of every other function; never more). */
    public const MEMORY_MB = 256;

    public function __construct(private readonly EventLists $lists, private readonly Forms $forms) {}

    /** The memory_limit in MB that is too small for the camp folder and cannot be raised; null when it can be made. */
    public static function memoryShortfall(): ?int
    {
        return Requirements::canRaiseMemory(self::MEMORY_MB) ? null : Requirements::memoryLimitMb();
    }

    /** Why the camp folder cannot be made here (for the tooltip, the system status and the API), or null. */
    public static function unavailableReason(?string $locale = null): ?string
    {
        $mb = self::memoryShortfall();

        return $mb === null ? null : (string) __('lists.folder_unavailable', ['mb' => $mb, 'needed' => self::MEMORY_MB], $locale);
    }

    public static function docsUrl(?string $locale = null): string
    {
        $locale ??= app()->getLocale();

        return Docs::url('admin/hosting', $locale).($locale === 'de' ? '#die-lagermappe-braucht-256-mb' : '#the-camp-folder-needs-256-mb');
    }

    /**
     * The PDF of the whole camp, or of one person ($only: one page, which fits into 128 MB).
     *
     * @throws RuntimeException when the memory of the server is not enough for the whole camp (see memoryShortfall())
     */
    public function render(Event $event, ?Person $only = null): string
    {
        $reason = $only === null ? self::unavailableReason() : null;
        if ($reason !== null) {
            throw new RuntimeException($reason);
        }
        Requirements::moreMemory(self::MEMORY_MB); // one page per person: grows with the camp

        return Pdf::loadView('pdf.camp-folder', ['event' => $event, 'sheets' => $this->sheets($event, $only)])->setPaper('a4')->output();
    }

    /** @return list<array{person: Person, contacts: list<array{name: string, relation: string, phone: string}>, forms: list<array{title: string, status: string, fields: list<array{label: string, value: string, changed: bool}>}>}> */
    public function sheets(Event $event, ?Person $only = null): array
    {
        $sheets = [];
        foreach ($this->lists->participants($event) as $participation) {
            /** @var Participation $participation */
            $person = $participation->person;
            if ($person === null || ($only !== null && ! $person->is($only))) {
                continue;
            }
            $forms = [];
            foreach ($this->lists->safetyForms() as $form) {
                $status = $this->forms->status($form, $person);
                if ($status === 'not_applicable') {
                    continue;
                }
                $current = $this->forms->current($form, $person);
                $changed = $this->lists->changedSince($form, $person, $event) ?? [];
                $fields = [];
                foreach ($current === null ? [] : $form->fields as $field) {
                    $fields[] = ['label' => $field->labelText(), 'value' => FormValue::text($field, $current->values[$field->key] ?? null) ?? '–', 'changed' => in_array($field->key, $changed, true)];
                }
                $forms[] = ['title' => $form->label(), 'status' => (string) __('forms.status.'.$status), 'fields' => $fields];
            }
            if ($forms !== []) {
                $sheets[] = ['person' => $person, 'contacts' => $this->forms->emergencyContacts($person), 'forms' => $forms];
            }
        }

        return $sheets;
    }
}
