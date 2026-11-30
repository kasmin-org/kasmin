<?php

namespace App\Support\People;

use App\Models\Consent;
use App\Models\Invoice;
use App\Models\Person;
use App\Support\Auth\Logins;
use App\Support\Auth\Permissions;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * Everything about a person (AD20) on one page: each block only for people with the right for it.
 * Blocks the viewer may not see are null. No answers of forms – those stay with the safety role.
 */
class Overview
{
    /** @return array<string, mixed> */
    public function person(Person $person, Person $viewer): array
    {
        $link = fn (Person $p) => ['name' => $p->fullName(), 'url' => url('/admin/people/'.$p->id)];

        return [
            'guardians' => $person->guardians()->get()->map($link)->all(),
            'children' => $person->wards()->get()->map($link)->all(),
            'payer' => Children::used() && ($payer = Guardianships::payerOf($person)) !== null ? $link($payer) : null,
            'events' => ! Permissions::allows($viewer, 'events') ? null : $person->participations()->with('event.roles')->get()->filter(fn ($p) => $p->event !== null)->sortByDesc(fn ($p) => $p->event?->starts_at)
                ->map(fn ($p) => ['title' => (string) $p->event?->title, 'role' => $p->roleName(), 'status' => $p->status,
                    'url' => Permissions::allowsEvent($viewer, $p->event_id, 'edit') ? url('/admin/events/'.$p->event_id.'/edit') : null])->values()->all(),
            'groups' => $person->groups()->orderBy('name')->pluck('name')->all(),
            'memberships' => $person->memberships()->with('type')->get()->filter(fn ($m) => $m->getAttribute('ends_on') === null || Carbon::parse($m->getAttribute('ends_on'))->isFuture())
                ->map(fn ($m) => (string) ($m->type?->label() ?? '–'))->values()->all(),
            'roles' => $person->activeRoleKeys(),
            'invoices' => ! $viewer->canViewFinance() ? null : $this->invoices(Invoice::query()->where(fn ($q) => $q->where('payer_id', $person->id)->orWhereHas('lines', fn ($l) => $l->where('person_id', $person->id)))),
            'consents' => ! Permissions::allows($viewer, 'privacy') ? null : Consent::query()->where('person_id', $person->id)->latest('id')->limit(10)->get()
                ->map(fn (Consent $c) => ['kind' => $c->kind, 'granted' => (bool) $c->granted, 'at' => $c->created_at])->all(),
            'login' => self::login($person, $viewer),
        ];
    }

    /**
     * The login of the person (0.34): may it log in now or why not, its login addresses (confirmed or not yet), the last
     * login and the second factor. The reason of a lock only for administrators (V17).
     *
     * @return array{allowed: bool, refusal: string|null, addresses: list<array{address: string, confirmed: bool}>, last: Carbon|null, second_factor: bool, locked: array{at: Carbon, reason: string|null, by: string|null}|null, early: Carbon|null}
     */
    public static function login(Person $person, Person $viewer): array
    {
        $refusal = Logins::refusal($person);
        $locked = $person->login_locked_at !== null ? [
            'at' => $person->login_locked_at,
            'reason' => $viewer->isAdministrator() ? $person->login_locked_reason : null,
            'by' => $viewer->isAdministrator() ? Person::query()->find($person->login_locked_by_id)?->fullName() : null,
        ] : null;

        return [
            'allowed' => $refusal === null, 'refusal' => $refusal,
            'addresses' => array_values(Logins::addresses($person)->map(fn ($c) => ['address' => (string) $c->value, 'confirmed' => $c->getAttribute('verified_at') !== null])->all()),
            'last' => $person->last_login_at, 'second_factor' => $person->two_factor_confirmed_at !== null,
            'locked' => $locked, 'early' => $person->early_login_allowed_at,
        ];
    }

    /**
     * @param  Builder<Invoice>  $query
     * @return list<array<string, mixed>>
     */
    private function invoices(Builder $query): array
    {
        return array_values($query->where('status', '!=', 'draft')->latest('id')->limit(20)->get()->map(fn (Invoice $i) => [
            'number' => $i->number, 'total' => Invoice::money($i->total_cents, $i->currency), 'open' => Invoice::money($i->openCents(), $i->currency),
            'status' => $i->isOverdue() ? 'overdue' : $i->status, 'url' => url('/admin/invoices/'.$i->id),
        ])->all());
    }
}
