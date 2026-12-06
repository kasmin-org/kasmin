<?php

namespace App\Support\Demo;

use App\Models\Account;
use App\Models\Event;
use App\Models\EventSeries;
use App\Models\Form;
use App\Models\FormField;
use App\Models\FormResponse;
use App\Models\Invoice;
use App\Models\MembershipType;
use App\Models\Participation;
use App\Models\Payment;
use App\Models\Person;
use App\Models\PublicForm;
use App\Models\Refund;
use App\Models\Role;
use App\Support\Automations\Triggers;
use App\Support\Events\Bus;
use App\Support\Events\Divisions;
use App\Support\Events\Registrations;
use App\Support\Finance\Invoices;
use App\Support\LocalTime;
use App\Support\Settings;
use Faker\Factory as Faker;
use Faker\Generator;
use Illuminate\Support\Str;

/**
 * Random, fictitious demo data in German or English (DM01). Reproducible with a seed. Never real data.
 */
class DemoData
{
    private Generator $faker;

    /** The default safety sheet, false when the installation has none. */
    private Form|false|null $sheet = null;

    /**
     * The login address of a demo legal guardian: with the family and the guardian number, because two legal guardians of
     * one family can have the same name, and an address is the login of one person only (0.34).
     */
    public static function guardianEmail(string $firstName, string $lastName, int $family, int $guardian, string $domain): string
    {
        return Str::lower(Str::ascii($firstName.'.'.$lastName)).$family.($guardian > 1 ? '-'.$guardian : '').'@'.$domain;
    }

    /**
     * @return array{families: int, people: int}
     */
    public function generate(string $locale = 'de', int $families = 30, int $staff = 15, int $seed = 2026, string $emailDomain = 'example.org'): array
    {
        return Triggers::muted(fn () => $this->build($locale, $families, $staff, $seed, $emailDomain));
    }

    /** @return array{families: int, people: int} */
    private function build(string $locale, int $families, int $staff, int $seed, string $emailDomain): array
    {
        $this->faker = Faker::create($locale === 'en' ? 'en_GB' : 'de_AT');
        $this->faker->seed($seed);
        $types = MembershipType::query()->pluck('id', 'key');
        $people = 0;

        for ($i = 0; $i < $families; $i++) {
            $lastName = $this->faker->lastName();
            // Every person has its own address (R2); here the family lives together.
            $address = [
                'street' => $this->faker->streetAddress(),
                'postal_code' => $this->faker->postcode(),
                'city' => $this->faker->city(),
                'country' => $locale === 'en' ? 'GB' : 'AT',
            ];
            $guardians = [];
            foreach (range(1, $this->faker->numberBetween(1, 2)) as $g) {
                $guardian = $this->person($g === 1 ? $lastName : $this->faker->randomElement([$lastName, $this->faker->lastName()]), $this->faker->dateTimeBetween('-55 years', '-30 years'), $locale);
                $email = self::guardianEmail($guardian->first_name, $guardian->last_name, $i, $g, $emailDomain);
                // The address is the login (0.34); it counts as confirmed with the first login.
                $guardian->contactPoints()->create(['type' => 'email', 'value' => $email, 'purposes' => ['login', 'information', 'invoices'], 'is_primary' => true]);
                $guardian->contactPoints()->create(['type' => 'phone', 'value' => $this->faker->phoneNumber(), 'purposes' => ['emergency']]);
                $guardian->forceFill($address)->save();
                $guardians[] = $guardian;
                $people++;
            }
            // A further emergency contact for every third family, entered by the first legal guardian.
            if ($i % 3 === 0) {
                $guardians[0]->emergencyContacts()->create(['name' => ($locale === 'en' ? 'Grandparent ' : 'Großeltern ').$lastName, 'relation' => $this->relation('grandparents', $locale),
                    'phone' => ($locale === 'en' ? '+44 7700 90' : '+43 660 90').str_pad((string) ($i % 10000), 4, '0', STR_PAD_LEFT), 'sort' => 0]);
            }
            foreach (range(1, $this->faker->numberBetween(1, 3)) as $c) {
                $child = $this->person($lastName, $this->faker->dateTimeBetween('-15 years', '-7 years'), $locale);
                $child->forceFill($address)->save();
                // Exactly one legal guardian (P38), who also pays; the other legal guardian is an emergency contact of the child.
                $child->guardians()->attach($guardians[0]->id);
                foreach (array_slice($guardians, 1) as $sort => $other) {
                    $child->emergencyContacts()->create(['name' => $other->fullName(), 'relation' => $this->relation('legal_guardian', $locale),
                        'phone' => (string) $other->contactPoints()->where('type', 'phone')->value('value'), 'email' => $other->primaryEmail(), 'sort' => $sort, 'from_person_id' => $other->id]);
                }
                // Every second family has filled in the safety sheet, so the demo shows a prefilled sheet (package 02c).
                if ($i % 2 === 0) {
                    $this->safetySheet($child, $guardians[0], $locale, $i * 10 + $c);
                }
                if (isset($types['child'])) {
                    $child->memberships()->create(['membership_type_id' => $types['child'], 'starts_on' => now()->subYears($this->faker->numberBetween(0, 4))->startOfYear()]);
                }
                $people++;
            }
        }

        $counsellor = Role::query()->where('key', 'counsellor')->value('id');
        for ($i = 0; $i < $staff; $i++) {
            $person = $this->person($this->faker->lastName(), $this->faker->dateTimeBetween('-35 years', '-16 years'), $locale);
            $email = Str::lower(Str::ascii($person->first_name.'.'.$person->last_name)).'.team'.$i.'@'.$emailDomain;
            $person->contactPoints()->create(['type' => 'email', 'value' => $email, 'purposes' => ['login', 'information'], 'is_primary' => true]);
            if (isset($types['regular'])) {
                $person->memberships()->create(['membership_type_id' => $types['regular'], 'starts_on' => now()->subYears($this->faker->numberBetween(0, 6))->startOfYear()]);
            }
            if ($counsellor !== null) {
                $person->roleAssignments()->create(['role_id' => $counsellor]);
            }
            $people++;
        }

        $this->events($locale);
        // The demo shows the sign-up: its form is switched on there (on real installations it starts switched off, B16).
        PublicForm::query()->where('kind', 'signup')->update(['active' => true]);

        return ['families' => $families, 'people' => $people];
    }

    /** A relation of an emergency contact as suggested in the language of the demo (0.44 item 11). */
    private function relation(string $key, string $locale): string
    {
        return (string) __('forms.relations.'.$key, [], $locale);
    }

    /**
     * A filled in and confirmed safety sheet of the default form, with answers of its own random generator (the other demo
     * data stay the same for a seed). Written directly: no notifications or webhooks for demo answers.
     */
    private function safetySheet(Person $child, Person $guardian, string $locale, int $seed): void
    {
        $this->sheet ??= Form::query()->where('key', 'safety_sheet')->with('fields')->first() ?? false;
        if ($this->sheet === false || $child->birth_date === null) {
            return;
        }
        $faker = Faker::create($locale === 'en' ? 'en_GB' : 'de_AT');
        $faker->seed($seed);
        $de = $locale !== 'en';
        $born = $child->birth_date->year;
        $values = [
            'diet' => $faker->randomElement(['none', 'none', 'vegetarian', 'no_pork']),
            'intolerances' => $faker->boolean(80) ? FormField::NONE : ($de ? 'Laktose' : 'Lactose'),
            'allergies' => $faker->boolean(70) ? FormField::NONE : $faker->randomElement($de ? ['Nüsse', 'Wespenstiche', 'Pollen'] : ['Nuts', 'Wasp stings', 'Pollen']),
            'medication' => $faker->boolean(80) ? null : ($de ? 'Asthmaspray, 2 Hübe, morgens und abends, selbst' : 'Asthma spray, 2 puffs, mornings and evenings, self'),
            'medical_needs' => FormField::NONE,
            'tetanus' => (string) $faker->numberBetween($born, (int) LocalTime::now()->year),
            'tbe' => $faker->randomElement(['unknown', 'no', (string) $faker->numberBetween($born, (int) LocalTime::now()->year)]),
            'swimmer' => $faker->randomElement(['yes', 'yes', 'no']), 'photos_internal' => 'yes', 'photos_public' => $faker->randomElement(['yes', 'no']),
            'notes' => $faker->boolean(75) ? null : ($de ? 'Schläft gern mit Nachtlicht.' : 'Likes to sleep with a night light.'),
        ];
        $keys = $this->sheet->fields->pluck('key')->all();
        FormResponse::query()->create([
            'form_id' => $this->sheet->id, 'person_id' => $child->id, 'form_version' => $this->sheet->version,
            'values' => array_filter(array_intersect_key($values, array_flip($keys)), fn ($v) => $v !== null),
            'changed_keys' => [], 'confirmed_at' => now()->subDays($faker->numberBetween(30, 300)), 'confirmed_by_id' => $guardian->id,
        ]);
    }

    /** A camp series and an alumni series with an open next event; children are registered until the waitlist starts. */
    private function events(string $locale): void
    {
        $de = $locale !== 'en';
        $year = (int) LocalTime::now()->addYear()->format('Y');
        $camp = EventSeries::query()->create(['name' => $de ? 'Sommerlager' : 'Summer camp']);
        $alumni = EventSeries::query()->create(['name' => $de ? 'Alumni-Wochenende' : 'Alumni weekend']);

        $next = Event::query()->create([
            'event_series_id' => $camp->id, 'title' => ($de ? 'Sommerlager ' : 'Summer camp ').$year,
            'starts_at' => LocalTime::now()->addYear()->setDate($year, 8, 15)->setTime(9, 0), 'ends_at' => LocalTime::now()->addYear()->setDate($year, 8, 22)->setTime(16, 0),
            'location' => $this->faker->city(), 'meeting_point' => $this->faker->streetAddress(), 'status' => 'open',
            'sibling_mode' => 'staggered', 'sibling_amount_cents' => 2500, 'sibling_cap_position' => 3,
            'cancellation_fee_cents' => 2000, 'cancellation_text' => [
                'de' => 'Die Anzahlung wird nicht erstattet. Bis 30 Tage vor Beginn wird der Restbetrag abzüglich der Stornogebühr zurückgezahlt.',
                'en' => 'The deposit is not refunded. Until 30 days before the start, the balance is refunded minus the cancellation fee.',
            ],
        ]);
        $next->roles()->createMany([
            ['role_key' => 'child', 'capacity' => 20, 'reserve_places' => 1, 'min_age' => 8, 'max_age' => 13, 'price_cents' => 42000],
            ['role_key' => 'junior_counsellor', 'capacity' => 4, 'min_age' => 14, 'max_age' => 15, 'price_cents' => 42000, 'role_discount_cents' => 15000],
            ['role_key' => 'staff', 'capacity' => null, 'min_age' => 16, 'registered_by' => 'admin', 'counts_as_sibling' => false],
        ]);
        $next->installments()->createMany([
            ['key' => 'deposit', 'label' => ['de' => 'Anzahlung', 'en' => 'Deposit'], 'kind' => 'fixed', 'amount_cents' => 10000, 'due_days' => 14, 'discounts_apply' => false, 'refundable' => false, 'confirms_place' => true, 'sort' => 1],
            ['key' => 'balance', 'label' => ['de' => 'Restbetrag', 'en' => 'Balance'], 'kind' => 'rest', 'due_date' => LocalTime::now()->addYear()->setDate($year, 6, 1)->toDateString(), 'discounts_apply' => true, 'refundable' => true, 'refund_until_days' => 30, 'sort' => 2],
        ]);
        $next->prices()->create(['role_key' => 'child', 'until_date' => LocalTime::today()->subDay()->toDateString(), 'price_cents' => 39000, 'sort' => 1]);
        // Flat rates of the camp (R39), on the accounts of the standard chart when they are there.
        $account = fn (string $key) => Account::query()->where('name', trans('accounting.defaults.accounts.'.$key, [], $de ? 'de' : 'en'))->value('id');
        $next->flatRates()->createMany([
            ['name' => $de ? 'Kilometergeld' : 'Mileage', 'amount_cents' => 42, 'unit' => 'km', 'account_id' => $account('travel'), 'sort' => 1],
            ['name' => $de ? 'Zusätzliche Nacht' : 'Extra night', 'amount_cents' => 2500, 'unit' => 'night', 'account_id' => $account('accommodation'), 'sort' => 2],
        ]);
        Event::query()->create([
            'event_series_id' => $alumni->id, 'title' => ($de ? 'Alumni-Wochenende ' : 'Alumni weekend ').$year,
            'starts_at' => LocalTime::now()->addYear()->setDate($year, 7, 4)->setTime(15, 0), 'ends_at' => LocalTime::now()->addYear()->setDate($year, 7, 6)->setTime(14, 0),
            'location' => $this->faker->city(), 'status' => 'announced',
        ])->roles()->create(['role_key' => 'guest', 'capacity' => 40, 'min_age' => 15, 'registered_by' => 'self']);

        $registrations = app(Registrations::class);
        $children = Person::query()->whereHas('guardians')->get()->filter(fn (Person $p) => ($age = $p->ageAt($next->starts_at)) !== null && $age >= 8 && $age <= 13);
        foreach ($children as $child) {
            $registrations->register($next, $child, 'child', $child->guardians()->first());
        }

        $this->invoices($next, $locale);
        $this->travelAndGroups($next, $locale);
    }

    /** The team takes part, the bus is a little too small, and the children are divided into groups and rooms. */
    private function travelAndGroups(Event $event, string $locale): void
    {
        $team = Person::query()->whereHas('roleAssignments', fn ($q) => $q->whereHas('role', fn ($r) => $r->whereIn('key', ['counsellor', 'camp_leader'])))->limit(8)->get();
        foreach ($team as $person) {
            Participation::query()->create(['event_id' => $event->id, 'person_id' => $person->id, 'role_key' => 'staff', 'status' => 'registered', 'registered_at' => now()]);
        }
        $children = Participation::query()->where('event_id', $event->id)->where('role_key', 'child')->whereIn('status', Bus::STATUSES)->count();
        $event->update(['bus_booked' => true, 'bus_seats' => $children + max(1, $team->count() - 3)]);
        $driver = Participation::query()->where('event_id', $event->id)->where('role_key', 'staff')->first();
        if ($driver !== null) {
            Bus::set($driver, 'car');
        }
        $de = $locale !== 'en';
        $divisions = app(Divisions::class);
        $divisions->propose($divisions->create($event, $de ? 'Gruppen' : 'Groups', 'groups', 4));
        $divisions->propose($divisions->create($event, $de ? 'Zimmer' : 'Rooms', 'rooms', (int) ceil($children / 4) + 2, 4));
    }

    /** Organisation data with an example IBAN, deposit invoices for the camp, about two thirds paid (0.6). */
    private function invoices(Event $event, string $locale): void
    {
        $de = $locale !== 'en';
        Settings::set('organisation_name', $de ? 'Demo-Feriencamp' : 'Demo Holiday Camp');
        Settings::set('organisation_address', $de ? "Beispielgasse 1\n1010 Wien" : "1 Example Street\nLondon W1A 1AA");
        Settings::set('organisation_iban', 'AT611904300234573201');
        Settings::set('organisation_legal_footer', $de ? 'Demo-Daten – kein echter Verein. Beispiel-IBAN, bitte nicht überweisen.' : 'Demo data – not a real organisation. Example IBAN, please do not transfer money.');
        $service = app(Invoices::class);
        $event->load('roles', 'installments');
        $deposit = $event->installments->firstWhere('key', 'deposit');
        if ($deposit === null) {
            return;
        }
        $service->draftRun($event, $deposit);
        foreach (Invoice::query()->where('status', 'draft')->get() as $invoice) {
            $issued = $service->issue($invoice);
            if ($this->faker->boolean(65)) {
                // Booked directly, so the demo set-up does not queue payment confirmation mails.
                $issued->payments()->create(['amount_cents' => $issued->total_cents, 'paid_on' => now()->subDays($this->faker->numberBetween(0, 10))->toDateString(),
                    'method' => 'bank', 'reference' => $issued->reference, 'payer_name' => $issued->payer_name, 'match' => 'auto']);
                $issued->forceFill(['paid_cents' => $issued->total_cents, 'status' => 'paid'])->save();
            }
        }
        // An overpaid deposit: the rest is a credit of the payer with a refund proposal (R22).
        $family = Invoice::query()->where('status', 'paid')->first();
        if ($family !== null) {
            $credit = Payment::query()->create(['amount_cents' => 2000, 'paid_on' => LocalTime::today()->subDays(3)->toDateString(), 'method' => 'bank', 'match' => 'credit',
                'payer_id' => $family->payer_id, 'reference' => $family->reference, 'payer_name' => $family->payer_name, 'iban' => 'AT611904300234573201']);
            Refund::query()->create(['payer_id' => $family->payer_id, 'payment_id' => $credit->id, 'amount_cents' => 2000,
                'iban' => $credit->iban, 'payer_name' => $credit->payer_name, 'reason' => __('finance.overpaid', ['number' => $family->number], $locale)]);
        }
    }

    /** A person with a first name that fits the gender, so that lists by gender and group proposals show something. */
    private function person(string $last, \DateTimeInterface $birth, string $locale): Person
    {
        $gender = $this->faker->randomElement(['female', 'male']);

        return Person::query()->create(['first_name' => $this->faker->firstName($gender), 'gender' => $gender, 'last_name' => $last, 'birth_date' => $birth->format('Y-m-d'), 'locale' => $locale]);
    }
}
