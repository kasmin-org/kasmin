<?php

namespace Tests\Webhoster;

use App\Models\Event;
use App\Models\Group;
use App\Models\MembershipType;
use App\Models\PersonField;
use App\Models\PersonFieldValue;
use App\Support\Backup\Backups;
use App\Support\People\PersonFields;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

/**
 * An organisation of 4,000 people: the hourly recalculation of the groups with rules, numbers for everybody, and the
 * daily backup.
 */
class FourThousandPeopleTest extends WebhosterTestCase
{
    public const PEOPLE = 4000;

    public function test_groups_numbers_and_backup(): void
    {
        $this->admin();
        $this->people(self::PEOPLE, fn (int $n) => ['first_name' => 'Person'.$n, 'last_name' => 'Family'.intdiv($n, 3),
            'birth_date' => now()->subYears(6 + $n % 60)->subDays($n % 300)->toDateString(), 'street' => 'Main street '.$n, 'postal_code' => '1010', 'city' => 'Vienna']);
        $manual = Group::query()->create(['name' => 'Team', 'kind' => 'manual']);
        DB::transaction(fn () => DB::table('group_memberships')->insert(array_map(fn (int $id) => ['group_id' => $manual->id, 'person_id' => $id, 'ended_id' => 0, 'source' => 'manual', 'starts_on' => '2026-01-01', 'created_at' => now(), 'updated_at' => now()],
            DB::table('people')->whereRaw('id % 4 = 0')->limit(800)->pluck('id')->map(fn ($id) => (int) $id)->all())));
        // Half of them are members, a quarter was at last year's camp: what the rules read for every person.
        $type = MembershipType::query()->where('validity', 'year')->orderBy('id')->firstOrFail();
        $camp = Event::query()->create(['title' => 'Camp 2026', 'starts_at' => '2026-07-12 09:00', 'ends_at' => '2026-07-25 16:00', 'status' => 'closed']);
        DB::transaction(function () use ($type, $camp) {
            foreach (DB::table('people')->orderBy('id')->pluck('id') as $n => $id) {
                if ($n % 2 === 0) {
                    DB::table('memberships')->insert(['person_id' => $id, 'membership_type_id' => $type->id, 'starts_on' => '2020-01-01', 'joining_fee_cents' => 0, 'created_at' => now(), 'updated_at' => now()]);
                }
                if ($n % 4 === 1) {
                    DB::table('participations')->insert(['event_id' => $camp->id, 'person_id' => $id, 'role_key' => 'child', 'status' => 'attended', 'registered_at' => '2026-03-01', 'created_at' => now(), 'updated_at' => now()]);
                }
            }
        });
        Group::query()->create(['name' => 'Children 8 to 14', 'kind' => 'dynamic', 'filter' => ['match' => 'all', 'rules' => [['field' => 'age', 'min' => 8, 'max' => 14]]]]);
        Group::query()->create(['name' => 'Members who were at a camp', 'kind' => 'dynamic', 'filter' => ['match' => 'all', 'rules' => [['field' => 'membership', 'value' => $type->id], ['field' => 'events', 'min' => 1]]]]);
        Group::query()->create(['name' => 'Adults in the team', 'kind' => 'dynamic', 'filter' => ['match' => 'all', 'rules' => [['field' => 'age', 'min' => 18], ['field' => 'group', 'value' => $manual->id]]]]);

        $this->measure('Groups with rules: first calculation, 4,000 people (cron)', fn () => Artisan::call('kasmin:groups:update'));
        $this->assertGreaterThan(600, DB::table('group_memberships')->where('ended_id', 0)->where('group_id', '!=', $manual->id)->count());
        $this->measure('Groups with rules: hourly run without changes, 4,000 people (cron)', fn () => Artisan::call('kasmin:groups:update'));

        $field = PersonField::query()->create(['name' => 'Member number', 'type' => 'auto_number', 'auto_assign' => 'manual', 'number_format' => 'M-{number}']);
        $result = $this->measure('Numbers for everybody without one, 4,000 people: the request', fn () => app(PersonFields::class)->assignInTime($field));
        $runs = 0;
        while ($result['remaining'] > 0) {
            $this->assertNotNull($field->refresh()->numbers_pending, 'the rest waits for the cron job');
            $this->assertLessThan(10, ++$runs);
            $this->measure('Numbers, the rest: run '.$runs.' of the cron job', fn () => Artisan::call('kasmin:continue'));
            $result['remaining'] = app(PersonFields::class)->pendingCount($field->refresh());
        }
        $this->assertNull($field->refresh()->numbers_pending);
        $this->assertSame(self::PEOPLE + 1, PersonFieldValue::query()->where('person_field_id', $field->id)->count());
        $this->assertSame(['M-1', 'M-'.(self::PEOPLE + 1)], [PersonFieldValue::query()->where('person_field_id', $field->id)->orderBy('id')->value('text_value'), PersonFieldValue::query()->where('person_field_id', $field->id)->orderByDesc('id')->value('text_value')]);

        $this->measure('Daily backup, 4,000 people (cron)', fn () => app(Backups::class)->daily());
    }
}
