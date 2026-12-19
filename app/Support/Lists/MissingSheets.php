<?php

namespace App\Support\Lists;

use App\Models\Event;
use App\Models\Form;
use App\Models\OutgoingMail;
use App\Models\Participation;
use App\Models\Person;
use App\Support\Audit\Audit;
use App\Support\Automations\Families;
use App\Support\Forms\Forms;
use App\Support\Mail\Composer;
use Illuminate\Support\Collection;

/**
 * Families whose forms asked for for events (with "Send reminders") are missing or not confirmed, and the reminder to
 * selected ones (SF19a, N4).
 */
class MissingSheets
{
    /** A recipient is not reminded by hand again within this number of hours. */
    public const PAUSE_HOURS = 12;

    public function __construct(private readonly EventLists $lists, private readonly Forms $forms, private readonly Composer $composer) {}

    /** @return array<string, string> */
    public function labels(Event $event, ?string $role = null): array
    {
        return $this->families($event, $role)->map(fn (array $family) => Families::label($family))->all();
    }

    /**
     * One mail per recipient and missing form, with the reminder template of the form (N4).
     *
     * @param  list<string>  $keys
     * @return array{sent: int, skipped: int}
     */
    public function remind(Event $event, array $keys, ?string $role = null): array
    {
        $sent = $skipped = 0;
        $reminded = [];
        // The pause counts the mails sent before this reminder: two forms with the same template (e.g. the general one) each
        // get their mail now (review N4).
        $before = is_numeric($max = OutgoingMail::query()->max('id')) ? (int) $max : 0;
        $done = []; // recipient:form, once per call
        $forms = array_values(array_filter($this->lists->trackedForms(), fn (Form $form) => $form->send_reminders));
        foreach ($this->families($event, $role, $forms)->only($keys) as $family) {
            foreach ($forms as $form) {
                $template = $form->mailTemplate('reminder');
                $children = array_map(fn (Person $child) => $child->id, array_filter($family['children'], fn (Person $child) => in_array($this->forms->status($form, $child), ['missing', 'expired'], true)));
                if ($template === null || $children === []) {
                    continue;
                }
                foreach ($family['recipients'] as $recipient) {
                    $for = array_values(array_filter(Families::childrenFor($family, $recipient), fn (Person $child) => in_array($child->id, $children, true)));
                    if ($for === [] || isset($done[$recipient->id.':'.$form->id])) {
                        continue;
                    }
                    $done[$recipient->id.':'.$form->id] = true;
                    $recent = OutgoingMail::query()->where('person_id', $recipient->id)->where('created_at', '>', now()->subHours(self::PAUSE_HOURS))
                        ->where('id', '<=', $before)->where('mail_template_id', $template->id)->exists();
                    $mail = $recent ? null : $this->composer->queue($template, $recipient, ['event' => $event, 'children' => $for, 'form' => $form]);
                    $mail === null ? $skipped++ : $sent++;
                }
            }
            array_push($reminded, ...array_map(fn (Person $p) => $p->id, $family['children']));
        }
        // Who has not filled in a form with health data is health data as well (AuditCategories).
        Audit::record('form.reminded', $event, null, ['people' => $reminded, 'mails' => $sent, 'confidential' => collect($forms)->contains(fn (Form $form): bool => $form->health_data)]);

        return ['sent' => $sent, 'skipped' => $skipped];
    }

    /**
     * @param  list<Form>|null  $forms  the forms asked for for events (with "Send reminders" when reminding)
     * @return Collection<string, array{key: string, children: list<Person>, recipients: list<Person>, participations: list<Participation>, for: array<int, list<Person>>}>
     */
    private function families(Event $event, ?string $role, ?array $forms = null): Collection
    {
        $forms ??= array_values(array_filter($this->lists->trackedForms(), fn (Form $form) => $form->send_reminders));

        $participants = $this->lists->participants($event, $role);
        $people = new ListPeople($event, $participants);

        return Families::group($participants->filter(function (Participation $p) use ($forms, $people): bool {
            foreach ($forms as $form) {
                if ($p->person !== null && in_array($people->forms->status($form, $p->person), ['missing', 'expired'], true)) {
                    return true;
                }
            }

            return false;
        }));
    }
}
