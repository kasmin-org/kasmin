<?php

namespace App\Support\Automations\Actions;

use App\Models\Automation;
use App\Models\Event;
use App\Models\Form;
use App\Models\MailTemplate;
use App\Models\Participation;
use App\Models\Person;
use App\Support\Automations\Action;
use App\Support\Automations\Families;
use App\Support\Automations\Finishes;
use App\Support\Automations\Subjects;
use App\Support\Forms\Forms;
use App\Support\Mail\Composer;
use App\Support\Mail\Notifier;
use Illuminate\Support\Collection;

/**
 * A08, SF17–SF19, N4: reminders for missing or unconfirmed person forms of participants of upcoming events – every active
 * form with "Send reminders", or only the form of the setting "form" if it has "Send reminders" –, one mail per family and form, repeated every
 * interval_days (default 7), at most max (default 4) times; afterwards a "still missing" notification to the team. The
 * mails are the templates of the form (request or yearly confirmation first, then reminders). Config: form (optional),
 * window_days (default 60), interval_days, max. The action keeps its key "safety_sheet_reminder".
 *
 *   form:<form>:event:<event>:<family>   one counter per form, event and family
 */
class FormReminder implements Action, Finishes
{
    public function __construct(private readonly Forms $forms, private readonly Subjects $subjects) {}

    public function plan(Automation $automation, ?Event $event): array
    {
        $items = [];
        foreach ($this->missing($automation, $event) as $key => [$e, $family, $form]) {
            $subject = $this->subjects->get($automation, $key);
            if ($subject['count'] >= (int) $automation->setting('max', 4)
                || ($subject['last_at'] !== null && $subject['last_at']->gt(now()->subDays((int) $automation->setting('interval_days', 7))->addHour()))) {
                continue;
            }
            $items[] = [
                'key' => $key,
                'label' => Families::label($family),
                'details' => $form->label().' · '.$e->title.' · '.__('automations.items.reminder_no', ['no' => $subject['count'] + 1]),
            ];
        }

        return $items;
    }

    public function execute(Automation $automation, array $item, ?Event $event): string
    {
        $entry = $this->missing($automation, $event)->get($item['key']);
        if ($entry === null) {
            return 'skipped: complete';
        }
        [$e, $family, $form] = $entry;
        $template = $this->template($automation, $item['key'], $form, $family['children']);
        if ($template === null) {
            return 'skipped: no template';
        }
        foreach ($family['recipients'] as $recipient) {
            app(Composer::class)->queue($template, $recipient, ['event' => $e, 'children' => Families::childrenFor($family, $recipient), 'form' => $form]);
        }
        $this->subjects->touch($automation, $item['key']);

        return count($family['recipients']).' mail(s)';
    }

    /**
     * First mail: the request to fill in, or the yearly confirmation if every form only has to be confirmed; then
     * reminders (SF18) – the templates of the form, else the general ones (N4).
     *
     * @param  list<Person>  $children
     */
    private function template(Automation $automation, string $key, Form $form, array $children): ?MailTemplate
    {
        if ($this->subjects->get($automation, $key)['count'] > 0) {
            return $form->mailTemplate('reminder');
        }
        $expired = collect($children)->every(fn (Person $child) => $this->forms->status($form, $child) === 'expired');

        return $form->mailTemplate($expired ? 'confirm' : 'request');
    }

    /** @return Collection<int, Form> */
    private function remindedForms(Automation $automation): Collection
    {
        $chosen = $automation->setting('form');
        if (is_string($chosen) && $chosen !== '') {
            // Only while the form has "Send reminders": switching it off stops its reminders (review N4).
            return Form::withSetting('send_reminders')->where('key', $chosen)->with('fields')->get();
        }

        return Form::withSetting('send_reminders')->with('fields')->get();
    }

    public function finish(Automation $automation, ?Event $event): void
    {
        /** @var array<string, array{event: Event, form: Form, count: int, names: list<string>}> $groups one notice per form and event */
        $groups = [];
        foreach ($this->missing($automation, $event) as [$e, $family, $form]) {
            $group = $groups[$form->id.':'.$e->id] ?? ['event' => $e, 'form' => $form, 'count' => 0, 'names' => []];
            $group['count']++;
            array_push($group['names'], ...array_map(fn (Person $c) => $c->fullName(), $family['children']));
            $groups[$form->id.':'.$e->id] = $group;
        }
        foreach ($groups as $group) {
            // A form with health data goes to who receives "safety data changed", the others to "profile changes".
            app(Notifier::class)->event($group['form']->health_data ? 'safety_updates' : 'profile_updates', __('automations.notify.form_missing', [
                'event' => $group['event']->title, 'form' => $group['form']->label(), 'count' => $group['count'], 'names' => implode(', ', $group['names']),
            ]), url('/admin/events/'.$group['event']->id.'/edit'));
        }
    }

    /** @return Collection<string, array{0: Event, 1: array{key: string, children: list<Person>, recipients: list<Person>, participations: list<Participation>, for: array<int, list<Person>>}, 2: Form}> */
    private function missing(Automation $automation, ?Event $event): Collection
    {
        $forms = $this->remindedForms($automation);
        if ($forms->isEmpty()) {
            return collect();
        }
        $events = $event !== null ? collect([$event]) : Event::query()->where('starts_at', '>', now())
            ->where('starts_at', '<=', now()->addDays((int) $automation->setting('window_days', 60)))->whereNotIn('status', ['draft', 'cancelled'])->get();
        $result = collect();
        foreach ($events as $e) {
            $all = Participation::query()->where('event_id', $e->id)->whereIn('status', ['registered', 'confirmed', 'offered'])->with('person')->get();
            foreach ($forms as $form) {
                $participations = $all->filter(fn (Participation $p) => $p->person !== null && in_array($this->forms->status($form, $p->person), ['missing', 'expired'], true));
                foreach (Families::group($participations) as $key => $family) {
                    $result->put('form:'.$form->id.':event:'.$e->id.':'.$key, [$e, $family, $form]);
                }
            }
        }

        return $result;
    }
}
