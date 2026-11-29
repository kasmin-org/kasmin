<?php

namespace App\Support\Automations\Actions;

use App\Models\Automation;
use App\Models\Event;
use App\Models\Person;
use App\Models\RegistrationRound;
use App\Support\Automations\Action;
use App\Support\Events\Rounds;
use App\Support\Finance\Billing;
use App\Support\Finance\Invoices;
use App\Support\Mail\Composer;
use App\Support\Mail\Routing;
use App\Support\People\Families;
use App\Support\Settings;
use Illuminate\Support\Collection;

/**
 * RR01–RR03: offers of the active rounds, one per family (everybody linked through legal guardians). Accepting in the portal or – mode "payment" – paying the first
 * instalment by the deadline takes the place; otherwise it goes on to the next ones.
 */
class RegistrationRounds implements Action
{
    public function __construct(private readonly Rounds $rounds, private readonly Invoices $invoices) {}

    public function plan(Automation $automation, ?Event $event): array
    {
        $items = [];
        foreach ($this->active($event) as $round) {
            foreach ($this->families($round) as $key => $people) {
                $items[] = [
                    'key' => $round->id.':'.$key,
                    'label' => (string) __('automations.items.round', ['names' => $people->map(fn (Person $p) => $p->fullName())->implode(', '), 'event' => $round->event?->title]),
                    'details' => __('admin.event.round_kinds.'.$round->kind).' · '.__('automations.items.offer_until', ['date' => $round->closes_at?->isoFormat('L')]),
                ];
            }
        }

        return $items;
    }

    public function execute(Automation $automation, array $item, ?Event $event): string
    {
        [$id, $key] = explode(':', $item['key'], 2);
        $round = RegistrationRound::query()->with('event')->find((int) $id);
        $e = $round?->event;
        $people = $round !== null && $round->active() ? $this->families($round)->get($key) : null;
        if ($round === null || $e === null || $people === null || $round->closes_at === null) {
            return 'skipped';
        }
        $offered = [];
        foreach ($people as $person) {
            $p = $this->rounds->offer($e, $person, $round->role_key, $round->closes_at, $round->mode === 'payment' ? 'payment' : null);
            if ($p !== null) {
                $offered[] = $p;
            }
        }
        if ($offered === []) {
            return 'skipped: no free place';
        }
        // Mode "payment": the invoice of the first instalment, one per paying person (R2), goes with the offer.
        $invoices = [];
        $installment = $round->mode === 'payment' ? $e->installments()->first() : null;
        if ($installment !== null) {
            $groups = $this->invoices->pendingGroups($e->refresh(), $installment);
            foreach ($offered as $p) {
                $group = $groups->get($groupKey = Billing::groupKey($p->loadMissing('person', 'event')));
                if ($group !== null && ! isset($invoices[$groupKey]) && ($draft = $this->invoices->draftFor($e, $installment, $group)) !== null) {
                    $invoices[$groupKey] = $this->invoices->issue($draft);
                }
            }
        }
        // Each recipient hears about its own children only, with the invoices it pays.
        $for = [];
        foreach ($offered as $p) {
            $child = $people->firstWhere('id', $p->person_id);
            if ($child === null) {
                continue;
            }
            foreach (Routing::recipients('round_offer', $child) as $recipient) {
                $for[$recipient->id] ??= ['recipient' => $recipient, 'children' => [], 'participation' => $p];
                $for[$recipient->id]['children'][] = $child;
            }
        }
        foreach ($for as $mail) {
            $attachments = array_values(array_map(fn ($invoice) => ['invoice_id' => $invoice->id, 'paid' => false], array_filter($invoices, fn ($invoice) => $invoice->payer_id === $mail['recipient']->id)));
            app(Composer::class)->queue('round_offer', $mail['recipient'], [
                'event' => $e, 'participation' => $mail['participation']->load('event', 'person'), 'children' => $mail['children'],
            ], attachments: $attachments ?: null);
        }

        return 'offered: '.count($offered);
    }

    /** @return iterable<RegistrationRound> */
    private function active(?Event $event): iterable
    {
        return RegistrationRound::query()->whereIn('kind', ['returning', 'selection'])->whereNotNull('closes_at')->when($event, fn ($q) => $q->where('event_id', $event?->id))
            ->whereHas('event', fn ($q) => $q->whereIn('status', ['announced', 'open'])->where('starts_at', '>', now()))->with('event')->orderBy('sort')->get()
            ->filter(fn (RegistrationRound $r) => $r->active());
    }

    /**
     * Candidates of a round by family (everybody linked through legal guardians, R2); people of legal age on their own.
     *
     * @return Collection<string, Collection<int, Person>>
     */
    private function families(RegistrationRound $round): Collection
    {
        $groups = [];
        $adult = Settings::int('guardian_until_age');
        $candidates = $this->rounds->candidates($round);
        $keys = Families::keys($candidates->filter(fn (Person $p) => ($p->ageAt($round->event?->starts_at) ?? 0) < $adult)->pluck('id')->all());
        foreach ($candidates as $person) {
            $groups[isset($keys[$person->id]) ? 'f'.$keys[$person->id] : 'p'.$person->id][] = $person;
        }

        return collect($groups)->mapWithKeys(fn (array $g, int|string $k) => [(string) $k => collect($g)]);
    }
}
