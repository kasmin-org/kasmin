<?php

namespace App\Support\Lists;

use App\Models\Event;
use App\Models\Participation;
use App\Models\Person;
use App\Support\Forms\FormValue;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonInterface;
use RuntimeException;

/**
 * Event folder (SF26): one page per child with emergency contacts and safety sheet, confidential.
 *
 * DomPDF builds a PDF in memory as a whole, so a folder grows with the camp: in one piece it took more than 30 seconds from
 * about 200 children, and 0.48 asked for 256 MB. Since 0.49 the folder of more than EventFolderJobs::$perBlock children is
 * made in the background in blocks (EventFolderJobs), each block well within 128 MB; a small camp and the page of one child
 * are still made at once in the request.
 */
class EventFolder
{
    public function __construct(private readonly EventLists $lists) {}

    /**
     * The PDF of a small camp (up to EventFolderJobs::$perBlock people, one block) or of one person ($only: one page).
     *
     * @throws RuntimeException for a larger camp: it is made in the background (EventFolderJobs)
     */
    public function render(Event $event, ?Person $only = null): string
    {
        if ($only === null && EventFolderJobs::inBackground(count($this->people($event)))) {
            throw new RuntimeException((string) __('lists.folder_jobs.too_large', ['max' => EventFolderJobs::$perBlock]));
        }

        return $this->output($event, $this->sheets($event, $only));
    }

    /**
     * The people of the event folder in the order of its pages (0.49): who takes part, by name – the job in the background
     * keeps this list, so that a block always has the same people however the event changes meanwhile.
     *
     * @return list<int>
     */
    public function people(Event $event): array
    {
        return array_values(Participation::query()->where('event_id', $event->id)->whereIn('status', EventLists::STATUSES)->with('person:id,first_name,last_name')->get(['id', 'person_id'])
            ->filter(fn (Participation $p) => $p->person !== null)
            ->sortBy(fn (Participation $p) => mb_strtolower($p->person?->last_name.' '.$p->person?->first_name))
            ->map(fn (Participation $p) => (int) $p->person_id)->unique()->all());
    }

    /**
     * The pages of some people (a block of the job in the background, 0.49), in the order given; who no longer takes part
     * or has no safety sheet gets no page. $at: the time in the footer (the same on every page of the file).
     *
     * @param  list<int>  $people
     * @return array{pdf: string|null, pages: int}
     */
    public function block(Event $event, array $people, ?CarbonInterface $at = null): array
    {
        $order = array_flip($people);
        $sheets = $this->sheets($event, null, $people);
        usort($sheets, fn (array $a, array $b) => ($order[$a['person']->id] ?? 0) <=> ($order[$b['person']->id] ?? 0));
        $sheets = array_values(array_filter($sheets, function (array $sheet) use (&$order) { // one page per person (two roles: one page)
            $first = isset($order[$sheet['person']->id]);
            unset($order[$sheet['person']->id]);

            return $first;
        }));

        return ['pdf' => $sheets === [] ? null : $this->output($event, $sheets, $at), 'pages' => count($sheets)];
    }

    /** @param  list<array<string, mixed>>  $sheets */
    private function output(Event $event, array $sheets, ?CarbonInterface $at = null): string
    {
        return Pdf::loadView('pdf.event-folder', ['event' => $event, 'sheets' => $sheets, 'at' => $at ?? now()])->setPaper('a4')->output();
    }

    /**
     * @param  list<int>|null  $people  only these people (a block of the job in the background)
     * @return list<array{person: Person, contacts: list<array{name: string, relation: string, phone: string}>, forms: list<array{title: string, status: string, fields: list<array{label: string, value: string, changed: bool}>}>}>
     */
    public function sheets(Event $event, ?Person $only = null, ?array $people = null): array
    {
        $sheets = [];
        $healthForms = $this->lists->healthForms(); // once, not once per person
        $participants = $this->lists->participants($event, null, $only !== null ? [(int) $only->id] : $people);
        $read = new ListPeople($event, $participants);
        foreach ($participants as $participation) {
            $person = $participation->person;
            if ($person === null || ($only !== null && ! $person->is($only))) {
                continue;
            }
            $forms = [];
            foreach ($healthForms as $form) {
                $status = $read->forms->status($form, $person);
                if ($status === 'not_applicable') {
                    continue;
                }
                $current = $read->forms->current($form, $person);
                $changed = $read->forms->changedSince($form, $person, $event) ?? [];
                $fields = [];
                foreach ($current === null ? [] : $form->fields as $field) {
                    $fields[] = ['label' => $field->labelText(), 'value' => FormValue::cell($field, $current->values[$field->key] ?? null, $person, $read->names($form, $field)), 'changed' => in_array($field->key, $changed, true)];
                }
                $forms[] = ['title' => $form->label(), 'status' => (string) __('forms.status.'.$status), 'fields' => $fields];
            }
            if ($forms !== []) {
                $sheets[] = ['person' => $person, 'contacts' => $read->forms->emergencyContacts($person), 'forms' => $forms];
            }
        }

        return $sheets;
    }
}
