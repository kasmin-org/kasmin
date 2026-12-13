<?php

namespace App\Support\People;

use App\Models\EmergencyContact;
use App\Models\Form;
use App\Models\Invoice;
use App\Models\Participation;
use App\Models\Person;
use App\Support\Forms\Audience;
use App\Support\Forms\Forms;
use App\Support\Forms\RegistrationAnswers;
use Illuminate\Support\Collection;

/**
 * Open tasks on the start page of the portal (GP13), most urgent first.
 */
class Tasks
{
    public function __construct(private readonly Forms $forms, private readonly RegistrationAnswers $answers) {}

    /**
     * @param  Collection<int, Invoice>  $invoices
     * @return list<array{text: string, url: string, urgent: bool}>
     */
    public function for(Person $person, Collection $invoices): array
    {
        $tasks = [];
        $forms = Form::withSetting('track_missing')->with('fields')->get(); // N4: the forms asked for for events
        // G27: the other forms of a person (e.g. "General information") are asked for always, not only for an event.
        $other = Form::query()->where('kind', 'person')->where('active', true)->where('track_missing', false)->orderBy('sort')->get();
        foreach ([$person, ...$person->wards()->get()->all()] as $member) {
            $active = $member->participations()->with('event')->get()->filter(fn (Participation $p) => $p->visibleInPortal($person) && $p->event !== null && $p->event->ends_at->isFuture());
            foreach ($active->where('status', 'offered') as $p) {
                $tasks[] = ['text' => (string) __('portal.task_offer', ['name' => $member->first_name, 'event' => $p->event?->title, 'date' => $p->offer_expires_at?->isoFormat('LL') ?? '–']), 'url' => route('portal.child', $member->public_id), 'urgent' => true];
            }
            $taking = $active->whereIn('status', ['registered', 'confirmed', 'requested']);
            foreach ($taking as $p) {
                if ($p->event === null) {
                    continue;
                }
                $form = $this->answers->form($p->event, $p->role_key);
                if ($form !== null && $this->answers->editable($p->event) && array_diff($form->fields->where('required', true)->pluck('key')->all(), array_keys($this->answers->values($p, $form))) !== []) {
                    $tasks[] = ['text' => (string) __('portal.task_answers', ['name' => $member->first_name, 'event' => $p->event->title]), 'url' => route('portal.child.answers', [$member->public_id, $p->id]), 'urgent' => false];
                }
            }
            // The forms asked for for events (e.g. the safety sheet) of the children, and the own ones of an adult (V7, N4).
            $own = $member->is($person);
            if (! $own || Audience::fillsInOwn($person)) {
                foreach ($taking->isNotEmpty() ? $forms : [] as $form) {
                    if (in_array($this->forms->status($form, $member), ['missing', 'expired'], true)) {
                        $tasks[] = ['text' => (string) __($own ? 'portal.task_own_form' : 'portal.task_form', ['name' => $member->first_name, 'form' => $form->label()]), 'url' => route('portal.form.edit', [$member->public_id, $form->id]), 'urgent' => true];
                    }
                }
                foreach ($other as $form) {
                    if (in_array($this->forms->status($form, $member), ['missing', 'expired'], true)) {
                        $tasks[] = ['text' => (string) __($own ? 'portal.task_own_form' : 'portal.task_form', ['name' => $member->first_name, 'form' => $form->label()]), 'url' => route('portal.form.edit', [$member->public_id, $form->id]), 'urgent' => false];
                    }
                }
            }
        }
        foreach ($invoices->whereIn('status', ['issued', 'partially_paid'])->where('type', 'invoice') as $invoice) {
            $tasks[] = ['text' => (string) __('portal.task_invoice', ['number' => $invoice->number, 'amount' => Invoice::money($invoice->openCents(), $invoice->currency), 'date' => $invoice->due_on?->isoFormat('LL') ?? '–']), 'url' => route('portal').'#invoices', 'urgent' => $invoice->isOverdue()];
        }
        // Review 0.44, 10A: an emergency contact has a phone number. Older ones without (e.g. the other legal guardian with an
        // e-mail address only, from the change to one legal guardian) ask for it here and on the page, which requires it.
        $missing = EmergencyContact::query()->whereIn('person_id', [$person->id, ...$person->wards()->pluck('people.id')->all()])
            ->where(fn ($q) => $q->whereNull('phone')->orWhere('phone', ''))->orderBy('name')->pluck('name')->unique()->values();
        if ($missing->isNotEmpty()) {
            $tasks[] = ['text' => trans_choice('portal.task_contact_phone', $missing->count(), ['names' => $missing->implode(', ')]), 'url' => route('portal.emergency'), 'urgent' => false];
        }
        // The address goes on the invoices of the person and of the children it pays for (R2).
        if (! $person->hasAddress() && ($invoices->isNotEmpty() || $person->wards()->exists())) {
            $tasks[] = ['text' => (string) __('portal.task_address'), 'url' => route('portal.profile'), 'urgent' => false];
        }
        usort($tasks, fn (array $a, array $b) => (int) $b['urgent'] <=> (int) $a['urgent']);

        return $tasks;
    }
}
