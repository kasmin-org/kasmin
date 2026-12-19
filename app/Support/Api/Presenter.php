<?php

namespace App\Support\Api;

use App\Models\Account;
use App\Models\Automation;
use App\Models\AutomationRun;
use App\Models\CostCenter;
use App\Models\Event;
use App\Models\EventInstallment;
use App\Models\EventPrice;
use App\Models\EventRole;
use App\Models\Form;
use App\Models\Invoice;
use App\Models\MailTemplate;
use App\Models\Participation;
use App\Models\Person;
use App\Models\Role;
use App\Support\Automations\Engine;
use App\Support\Documents\SwissQr;
use App\Support\Events\Bus;
use App\Support\Finance\Currency;
use App\Support\People\Guardianships;
use App\Support\People\PersonFields;
use App\Support\People\RuleInput;

/**
 * Plain arrays for the REST API and MCP. Confidential data (safety sheets, health) is never included here; it has
 * its own scope and endpoints (FB08, X03).
 */
class Presenter
{
    /** @return array<string, mixed> */
    public static function person(Person $p, bool $details = false): array
    {
        $data = [
            'id' => $p->public_id, 'first_name' => $p->first_name, 'last_name' => $p->last_name,
            'birth_date' => $p->birth_date?->toDateString(), 'age' => $p->ageAt(), 'gender' => $p->gender,
            'postal_mail' => (bool) $p->postal_mail, // letters instead of mails (V10)
            'updated_at' => $p->updated_at?->toIso8601String(),
        ];
        if ($details) {
            // N3: one e-mail address (login, information, invoices) and one mobile number; email_confirmed: proved by a link or a login.
            $email = $p->contactPoints->firstWhere('type', 'email');
            $data['email'] = $email?->value;
            $data['email_confirmed'] = $email?->verified_at !== null;
            $data['mobile'] = $p->contactPoints->firstWhere('type', 'phone')?->value;
            $data['notes'] = $p->notes;
            // P38 (0.44): exactly one legal guardian, who also pays for the person; null: none (it pays for itself).
            $guardian = $p->guardians->isNotEmpty() ? Guardianships::guardianOf($p) : null;
            $data['legal_guardian'] = $guardian !== null ? ['id' => $guardian->public_id, 'name' => $guardian->fullName()] : null;
            $data['children'] = $p->wards->map(fn (Person $c) => ['id' => $c->public_id, 'name' => $c->fullName()])->values()->all();
            $data['address'] = ['street' => $p->street, 'postal_code' => $p->postal_code, 'city' => $p->city, 'country' => $p->country];
            $data['groups'] = $p->groups->map(fn ($g) => ['id' => $g->id, 'name' => $g->name])->values()->all();
            $data['participations'] = $p->participations->map(fn (Participation $x) => self::participation($x))->values()->all();
            $data['fields'] = app(PersonFields::class)->forApi($p); // own fields (V8) the token may see
        }

        return $data;
    }

    /** @return array<string, mixed> */
    public static function event(Event $e, bool $details = false): array
    {
        $data = [
            'id' => $e->public_id, 'title' => $e->title, 'status' => $e->status, 'series' => $e->series?->name, 'series_id' => $e->getAttribute('event_series_id'),
            'starts_at' => $e->starts_at->toIso8601String(), 'ends_at' => $e->ends_at->toIso8601String(), 'location' => $e->getAttribute('location'),
            // V14: the organiser, and the recurrence the event is a date of.
            'organiser' => $e->organiser !== null && $e->organiser->getAttribute('anonymised_at') === null ? ['id' => $e->organiser->public_id, 'name' => $e->organiser->fullName()] : null,
            'recurrence' => $e->getAttribute('recurrence_id') !== null ? ['id' => (int) $e->getAttribute('recurrence_id'), 'day' => $e->recurrence_date?->toDateString()] : null,
        ];
        if ($details) {
            foreach (['meeting_point', 'return_point', 'address', 'map_url', 'contact_name', 'contact_email', 'contact_phone', 'description', 'safety_confirm_days'] as $key) {
                $data[$key] = $e->getAttribute($key);
            }
            $data += [
                'registration_binding' => $e->registration_binding, 'public_page' => $e->public_page,
                'announce_at' => $e->announce_at?->toIso8601String(), 'registration_opens_at' => $e->registration_opens_at?->toIso8601String(),
                'registration_closes_at' => $e->registration_closes_at?->toIso8601String(), 'age_reference_date' => $e->age_reference_date?->toDateString(),
                'answers_until' => $e->answers_until?->toDateString(),
            ];
            $data += ['bus_booked' => (bool) $e->getAttribute('bus_booked'), 'bus_seats' => $e->getAttribute('bus_seats'), 'bus' => Bus::status($e)];
            $data['roles'] = $e->roles->map(fn (EventRole $r) => [
                'id' => $r->id, 'name' => $r->label(), 'kind' => $r->kind, 'capacity' => $r->capacity, 'reserve_places' => $r->reserve_places, 'occupied' => $r->occupied(),
                'bookable_left' => $r->bookableLeft(), 'waitlist' => $r->waitlistLength(), 'waitlist_first' => $r->waitlist_first,
                'direct_left' => $r->directLeft(), // what a new registration gets at once: 0 while somebody waits or with waitlist_first
                'min_age' => $r->min_age, 'max_age' => $r->max_age,
                'price' => $r->price_cents / 100, 'registered_by' => $r->registered_by,
                'member_discount' => $r->member_discount_cents / 100, 'member_discount_percent' => $r->member_discount_percent, // V5
                'registration_form' => $r->registration_form_id,
                'event_membership_type' => $r->event_membership_type_id, // V3
            ])->values()->all();
            $centers = CostCenter::query()->pluck('name', 'id');
            $accounts = Account::query()->where('type', 'income')->pluck('name', 'id');
            $data['installments'] = $e->installments->map(fn (EventInstallment $i) => [
                'id' => (int) $i->getKey(), 'label' => $i->label, 'kind' => $i->kind, 'amount' => $i->amount_cents !== null ? $i->amount_cents / 100 : null, 'due_date' => $i->due_date?->toDateString(),
                'due_days' => $i->due_days, 'membership_type' => $i->membership_type_id, 'refundable' => $i->refundable,
                'refund_until_days' => $i->refund_until_days, 'confirms_place' => $i->confirms_place, 'paid_add_group' => $i->paid_add_group_id, 'paid_remove_group' => $i->paid_remove_group_id,
                'discounts_apply' => $i->discounts_apply,
                'revenue_account' => $i->revenue_account_id !== null ? $accounts->get($i->revenue_account_id) : null, 'revenue_account_id' => $i->revenue_account_id,
                'cost_center' => $i->cost_center_id !== null ? $centers->get($i->cost_center_id) : null, 'cost_center_id' => $i->cost_center_id,
            ])->values()->all();
            $data['prices'] = $e->prices->map(fn (EventPrice $p) => [
                'role' => EventRole::nameIn($e, $p->role_key), 'role_id' => $e->roles->firstWhere('role_key', $p->role_key)?->id, 'min_age' => $p->min_age, 'max_age' => $p->max_age, 'from_date' => $p->from_date?->toDateString(), 'until_date' => $p->until_date?->toDateString(), 'price' => $p->price_cents / 100,
            ])->values()->all();
            $data += [
                'currency' => Currency::code(), 'sibling_mode' => $e->sibling_mode, 'sibling_amount' => $e->sibling_amount_cents / 100,
                'sibling_cap_position' => $e->sibling_cap_position, 'sibling_min_children' => $e->sibling_min_children, 'reminder_days_before' => $e->getAttribute('reminder_days_before'),
                'cancellation_fee' => ((int) $e->getAttribute('cancellation_fee_cents')) / 100, 'cancellation_text' => $e->getAttribute('cancellation_text'),
                'membership_fee' => $e->membership_fee, // V3: included or extra
                // The cost centre of the series (read only: there is no cost centre per event).
                'cost_center' => $e->costCenterId() !== null ? $centers->get($e->costCenterId()) : null, 'cost_center_id' => $e->costCenterId(),
            ];
        }

        return $data;
    }

    /** @return array<string, mixed> */
    public static function participation(Participation $p): array
    {
        return [
            'id' => $p->id, 'event' => $p->event?->public_id, 'event_title' => $p->event?->title, 'person' => $p->person?->public_id,
            'name' => $p->person?->fullName(), 'role' => $p->roleName(), 'role_id' => $p->eventRole()?->id, 'status' => $p->status, 'waitlist_position' => $p->waitlistPosition(),
            'priority' => $p->priority, 'skipped' => $p->skipped_at !== null, // on the waitlist; the reasons stay in the admin interface
            'travel' => Bus::travel($p), 'registered_at' => $p->registered_at->toIso8601String(), 'offer_expires_at' => $p->offer_expires_at?->toIso8601String(),
            'membership_consent_at' => $p->membership_consent_at?->toIso8601String(), // V3
        ] + (ApiContext::allows('finance:read') ? ['reduced_price' => $p->price_cents !== null ? $p->price_cents / 100 : null] : []); // a price set by hand, instead of the one of the role
    }

    /** @return array<string, mixed> */
    public static function invoice(Invoice $i, bool $details = false): array
    {
        $data = [
            'id' => $i->id, 'number' => $i->number, 'type' => $i->type, 'status' => $i->isOverdue() ? 'overdue' : $i->status, 'currency' => $i->currency,
            'total' => $i->total_cents / 100, 'paid' => $i->paid_cents / 100, 'open' => $i->openCents() / 100,
            'reference' => $i->reference, 'payment_reference' => SwissQr::paymentReference($i), 'issued_on' => $i->issued_on?->toDateString(), 'due_on' => $i->due_on?->toDateString(),
            'payer' => $i->payer_name, 'event' => $i->event?->public_id, 'installment' => $i->installment_id, 'installment_name' => $i->installmentName(),
            // An invoice to an organisation of the address book (V11): its id, and its VAT number as on the invoice.
            'organisation' => $i->organisation_id, 'payer_vat_id' => $i->payer_vat_id,
            // 152B (package 18): a cancelled invoice of membership fees whose fee was waived (its periods count as paid).
            'fee_waived' => $i->fee_waived,
        ];
        if ($details) {
            // What a line of a single invoice is booked on (R20); null for lines booked by the rules of events and membership fees.
            $accounts = Account::query()->whereIn('id', $i->lines->pluck('revenue_account_id')->filter()->unique()->all())->pluck('name', 'id');
            $centers = CostCenter::query()->whereIn('id', $i->lines->pluck('cost_center_id')->filter()->unique()->all())->pluck('name', 'id');
            $data['lines'] = $i->lines->map(fn ($l) => ['description' => $l->description, 'amount' => $l->amount_cents / 100, 'gross' => $l->grossCents() / 100,
                'discount' => $l->discount_cents / 100, 'discount_kind' => $l->discount_kind, 'discount_label' => $l->discount_label,
                'member_discount' => (int) $l->member_discount_cents / 100, 'member_discount_label' => $l->member_discount_label, 'kind' => $l->kind, // V5, V3
                'revenue_account' => $accounts->get((int) $l->revenue_account_id), 'revenue_account_id' => $l->revenue_account_id,
                'cost_center' => $centers->get((int) $l->cost_center_id), 'cost_center_id' => $l->cost_center_id])->values()->all();
            $data['payments'] = $i->payments->map(fn ($p) => ['amount' => $p->amount_cents / 100, 'paid_on' => $p->paid_on->toDateString(), 'method' => $p->method])->values()->all();
        }

        return $data;
    }

    /** @return array<string, mixed> */
    public static function automation(Automation $a): array
    {
        $roles = Role::query()->whereIn('key', $a->approverRoles())->pluck('id', 'key');

        return [
            'id' => $a->id, 'name' => $a->label(), 'action' => $a->action, 'trigger' => $a->trigger, 'trigger_config' => self::roleNames($a->trigger_config, ['roles']),
            'config' => self::automationConfig($a->config), 'mode' => $a->mode, 'active' => $a->active, 'standard' => $a->is_standard, 'max_items' => $a->max_items,
            'approvals_needed' => max(1, (int) $a->approvals_needed), 'approver_roles' => array_values(array_filter(array_map(fn (string $key) => $roles->get($key), $a->approverRoles()))),
            'approver_roles_default' => ! $a->approver_roles, 'last_run_at' => $a->last_run_at?->toIso8601String(),
            'left_out' => app(Engine::class)->leftOutCount($a), // follow-up N1 (163B)
        ];
    }

    /**
     * The settings of an automation with the ids of the mail templates and the form they name; the automation itself
     * stores their internal keys (B8).
     *
     * @param  array<string, mixed>|null  $config
     * @return array<string, mixed>|null
     */
    private static function automationConfig(?array $config): ?array
    {
        if ($config === null) {
            return null;
        }
        $config = self::roleNames($config, ['role', 'next_role', 'roles']) ?? [];
        if (is_array($config['target'] ?? null)) {
            $config['target'] = self::roleNames($config['target'], ['roles']);
        }
        if (is_array($config['conditions'] ?? null)) {
            $config['conditions'] = RuleInput::withNames($config['conditions']);
        }
        $templates = MailTemplate::query()->pluck('id', 'key');
        if (is_string($config['template'] ?? null)) {
            $config['template'] = $templates->get($config['template']);
        }
        if (is_string($config['form'] ?? null)) {
            $config['form'] = Form::query()->where('key', $config['form'])->value('id');
        }
        foreach (is_array($config['steps'] ?? null) ? $config['steps'] : [] as $i => $step) {
            if (is_array($step) && is_string($step['template'] ?? null)) {
                $config['steps'][$i]['template'] = $templates->get($step['template']);
            }
            // What an invoice draft is booked on (Q2): the names next to the ids, as for membership types; null = the suggestion.
            if (is_array($step) && ($step['type'] ?? null) === 'invoice') {
                $account = filled($step['revenue_account_id'] ?? null) ? Account::query()->whereKey((int) $step['revenue_account_id'])->value('name') : null;
                $center = filled($step['cost_center_id'] ?? null) ? CostCenter::query()->whereKey((int) $step['cost_center_id'])->value('name') : null;
                $config['steps'][$i] = $step + ['revenue_account' => $account, 'revenue_account_id' => null, 'cost_center' => $center, 'cost_center_id' => null];
            }
        }

        return $config;
    }

    /**
     * Participant roles of all events by their name (V4); automations store their internal keys.
     *
     * @param  array<string, mixed>|null  $config
     * @param  list<string>  $keys
     * @return array<string, mixed>|null
     */
    private static function roleNames(?array $config, array $keys): ?array
    {
        if ($config === null) {
            return null;
        }
        $catalogue = null;
        foreach ($keys as $key) {
            if (is_string($config[$key] ?? null)) {
                $catalogue ??= EventRole::catalogue();
                $config[$key] = $catalogue[$config[$key]] ?? $config[$key];
            } elseif (is_array($config[$key] ?? null)) {
                $catalogue ??= EventRole::catalogue();
                $config[$key] = array_map(fn ($k) => is_string($k) ? ($catalogue[$k] ?? $k) : $k, $config[$key]);
            }
        }

        return $config;
    }

    /** @return array<string, mixed> */
    public static function run(AutomationRun $r): array
    {
        return [
            'id' => $r->id, 'automation' => $r->automation_id, 'automation_name' => $r->automation?->label(), 'status' => $r->status, 'trigger' => $r->trigger, 'event' => $r->event?->public_id,
            'plan' => $r->plan, 'excluded' => $r->excluded ?? [], 'result' => $r->result, 'expires_at' => $r->expires_at?->toIso8601String(),
            'decided_by' => $r->decidedBy?->fullName(), 'decided_at' => $r->decided_at?->toIso8601String(), 'comment' => $r->comment,
        ];
    }
}
