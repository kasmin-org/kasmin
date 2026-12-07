<?php

namespace Tests\Webhoster;

use App\Filament\Resources\Invoices\Pages\ListInvoices;
use App\Models\Event;
use App\Models\Invoice;
use App\Models\OutgoingMail;
use App\Models\Participation;
use App\Models\Person;
use App\Support\Finance\Invoices;
use App\Support\People\Guardianships;
use App\Support\Settings;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

/**
 * A camp of 400 participants – here children in 250 families, the case with the most people around one event (a camp of
 * adults has no paying legal guardians): the attendance list and the participant list as PDF, the invoice run of an
 * instalment (drafts), "issue and send" of all drafts at once and the first run of the mail queue, which makes the invoice
 * PDFs. Up to the test review (December 2026) CampOf400ChildrenTest.
 *
 * WEBHOSTER_CAMP_SIZE sets another number of participants (measuring where 128 MB end, docs/development/ci.md); the
 * assertions follow it.
 */
class CampOf400PeopleTest extends WebhosterTestCase
{
    public function test_attendance_list_and_invoice_run(): void
    {
        $size = (int) getenv('WEBHOSTER_CAMP_SIZE');
        $size = $size > 0 ? $size : 400;
        $families = self::families($size);
        Settings::set('organisation_iban', 'AT61 1904 3002 3457 3201');
        $this->admin();
        $event = Event::query()->create(['title' => 'Summer camp 2027', 'starts_at' => '2027-07-11 09:00', 'ends_at' => '2027-07-24 16:00', 'status' => 'open',
            'sibling_mode' => 'staggered', 'sibling_amount_cents' => 2000, 'sibling_cap_position' => 3]);
        $event->roles()->create(['role_key' => 'child', 'capacity' => $size, 'price_cents' => 45000]);
        $event->installments()->create(['key' => 'deposit', 'label' => ['en' => 'Deposit'], 'kind' => 'fixed', 'amount_cents' => 10000, 'due_days' => 14, 'refundable' => false, 'discounts_apply' => false, 'sort' => 1]);
        $balance = $event->installments()->create(['key' => 'balance', 'label' => ['en' => 'Balance'], 'kind' => 'rest', 'due_date' => '2027-06-01', 'refundable' => true, 'discounts_apply' => true, 'sort' => 2]);
        $guardians = $this->people($families, fn (int $n) => ['first_name' => 'Guardian'.$n, 'last_name' => 'Family'.$n, 'birth_date' => '1985-01-01',
            'street' => 'Main street '.$n, 'postal_code' => '1010', 'city' => 'Vienna', 'country' => 'AT']);
        DB::transaction(function () use ($guardians) {
            foreach ($guardians as $n => $id) {
                DB::table('contact_points')->insert(['person_id' => $id, 'type' => 'email', 'value' => 'guardian'.$n.'@example.org', 'purposes' => '["login","information","invoices"]', 'is_primary' => true, 'verified_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
                DB::table('contact_points')->insert(['person_id' => $id, 'type' => 'phone', 'value' => '+43 660 '.(1000000 + $n), 'purposes' => '["emergency"]', 'is_primary' => true, 'created_at' => now(), 'updated_at' => now()]);
            }
        });
        // The children: families with one or two of them.
        $children = $this->people($size, fn (int $n) => ['first_name' => 'Child'.$n, 'last_name' => 'Family'.self::family($n, $size), 'birth_date' => (2014 + $n % 5).'-0'.(1 + $n % 9).'-15']);
        DB::transaction(function () use ($children, $guardians, $event, $size) {
            foreach ($children as $n => $id) {
                app(Guardianships::class)->add(Person::query()->findOrFail($id), Person::query()->findOrFail($guardians[self::family($n, $size)]), 'admin');
                Participation::query()->create(['event_id' => $event->id, 'person_id' => $id, 'role_key' => 'child', 'status' => 'registered', 'registered_at' => now()]);
            }
        });

        $this->measure("Attendance list PDF, {$size} participants, all standard columns", fn () => $this->get(route('admin.lists.export', [$event, 'attendance', 'pdf']))->assertOk());
        $this->measure("Participant list PDF, {$size} participants", fn () => $this->get(route('admin.lists.export', [$event, 'participants', 'pdf']))->assertOk());

        $created = $this->measure("Invoice run (drafts), {$size} participants, {$families} paying people", fn () => app(Invoices::class)->draftRun($event, $balance));
        $this->assertSame($families, $created);
        $drafts = Invoice::query()->where('status', 'draft')->get();
        $this->measure("Issue and send {$families} drafts at once (bulk action)", fn () => Livewire::test(ListInvoices::class)->callTableBulkAction('issue_send', $drafts)->assertHasNoErrors());
        $this->assertSame($families, OutgoingMail::query()->where('status', 'queued')->count());
        $this->measure('Mail queue: one run of the cron with the invoice PDFs', fn () => Artisan::call('kasmin:mail:send'));
        $this->assertGreaterThan(0, OutgoingMail::query()->where('status', 'sent')->count());
    }

    /** Children in families of two (the first three quarters) and of one: 400 children in 250 families. */
    private static function families(int $size): int
    {
        $paired = 2 * intdiv(3 * $size, 8);

        return intdiv($paired, 2) + $size - $paired;
    }

    /** The family of the n-th child: with 400, children 0–299 in 150 families of two, 300–399 in 100 families of one. */
    private static function family(int $child, int $size): int
    {
        $paired = 2 * intdiv(3 * $size, 8);

        return $child < $paired ? intdiv($child, 2) : intdiv($paired, 2) + ($child - $paired);
    }
}
