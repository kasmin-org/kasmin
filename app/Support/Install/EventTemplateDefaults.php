<?php

namespace App\Support\Install;

use App\Models\EventRole;
use App\Models\EventTemplate;

/**
 * Event types installed with the defaults (ET02). N10 (17): the camp with the event roles of children and the sibling discount
 * is part of the children content (ChildrenDefaults::install() → installCamp()).
 */
class EventTemplateDefaults
{
    public function install(string $locale = 'de'): void
    {
        if (EventTemplate::query()->exists()) {
            return;
        }
        $de = $locale !== 'en';
        $make = self::maker();
        $this->installCamp($de);
        $alumni = $make($de ? 'Ehemaligen-/Team-Veranstaltung' : 'Alumni / team event', ['ends_at' => '2027-07-05 14:00']);
        $alumni->roles()->createMany([
            ['min_age' => 15, 'registered_by' => 'self'] + EventRole::template('staff'),
            ['min_age' => 15] + EventRole::template('guest'),
        ]);
        $alumni->installments()->create(['key' => 'price', 'label' => $de ? 'Teilnahmebeitrag' : 'Price', 'kind' => 'rest', 'due_days' => 14, 'sort' => 1]);
        $make($de ? 'Treffen / Infoabend (gratis)' : 'Meeting / information evening (free)', ['starts_at' => '2027-07-03 18:00', 'ends_at' => '2027-07-03 20:00'])
            ->roles()->create(EventRole::template('guest'));
    }

    /** The camp: children, junior counsellors and staff by age, a deposit and the balance, the sibling discount. */
    public function installCamp(bool $de): EventTemplate
    {
        $camp = self::maker()($de ? 'Ferienlager (Kinder, mit Übernachtung)' : 'Camp (children, overnight)', ['sibling_mode' => 'staggered', 'sibling_amount_cents' => 0, 'sibling_cap_position' => 3]);
        $camp->roles()->createMany([
            ['capacity' => 30, 'min_age' => 8, 'max_age' => 13] + EventRole::template('child'),
            ['capacity' => 5, 'min_age' => 14, 'max_age' => 15] + EventRole::template('junior_counsellor'),
            ['min_age' => 16] + EventRole::template('staff'),
        ]);
        $camp->installments()->createMany([
            ['key' => 'deposit', 'label' => $de ? 'Anzahlung' : 'Deposit', 'kind' => 'fixed', 'amount_cents' => 0, 'due_days' => 14, 'discounts_apply' => false, 'refundable' => false, 'sort' => 1],
            ['key' => 'balance', 'label' => $de ? 'Restbetrag' : 'Balance', 'kind' => 'rest', 'due_date' => '2027-05-01', 'discounts_apply' => true, 'refundable' => true, 'refund_until_days' => 30, 'sort' => 2],
        ]);

        return $camp;
    }

    /** @return \Closure(string, array<string, mixed>=): EventTemplate */
    private static function maker(): \Closure
    {
        return fn (string $title, array $more = []): EventTemplate => EventTemplate::query()->create($more + [
            'title' => $title, 'status' => 'draft', 'is_template' => true, 'starts_at' => '2027-07-03 09:00', 'ends_at' => '2027-07-10 16:00',
        ]);
    }
}
