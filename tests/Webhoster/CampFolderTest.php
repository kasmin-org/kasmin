<?php

namespace Tests\Webhoster;

use App\Models\ApiToken;
use App\Models\Event;
use App\Models\Form;
use App\Models\Participation;
use App\Models\Person;
use App\Support\Forms\Forms;
use App\Support\Lists\CampFolder;
use App\Support\People\Guardianships;
use Illuminate\Support\Facades\DB;

/**
 * The camp folder (0.48, review 0.45 / 5): the one function that needs more than 128 MB – 256 MB, never more. With 128 MB
 * that cannot be raised (the setting of this suite) it is refused with a clear answer; where PHP may raise the limit (the
 * shipped public/.user.ini, or ini_set()), the camp folder of 100 children fits into 256 MB and 30 seconds.
 */
class CampFolderTest extends WebhosterTestCase
{
    public function test_camp_folder_of_one_hundred_children(): void
    {
        $admin = $this->admin();
        $token = ApiToken::issue($admin, 'folder', ['events:read', 'health:read'], false, null, true)['plain'];
        $event = Event::query()->create(['title' => 'Summer camp 2027', 'starts_at' => '2027-07-11 09:00', 'ends_at' => '2027-07-24 16:00', 'status' => 'open']);
        $event->roles()->create(['role_key' => 'child', 'capacity' => 100]);
        $sheet = Form::query()->where('key', 'safety_sheet')->with('fields')->firstOrFail();
        $guardians = $this->people(100, fn (int $n) => ['first_name' => 'Guardian'.$n, 'last_name' => 'Family'.$n, 'birth_date' => '1985-01-01']);
        $children = $this->people(100, fn (int $n) => ['first_name' => 'Child'.$n, 'last_name' => 'Family'.$n, 'birth_date' => '2016-05-15']);
        DB::transaction(function () use ($children, $guardians, $event, $sheet) {
            foreach ($children as $n => $id) {
                $child = Person::query()->findOrFail($id);
                app(Guardianships::class)->add($child, Person::query()->findOrFail($guardians[$n]), 'admin');
                DB::table('contact_points')->insert(['person_id' => $guardians[$n], 'type' => 'phone', 'value' => '+43 660 '.(1000000 + $n), 'purposes' => '["emergency"]', 'is_primary' => true, 'created_at' => now(), 'updated_at' => now()]);
                Participation::query()->create(['event_id' => $event->id, 'person_id' => $id, 'role_key' => 'child', 'status' => 'registered', 'registered_at' => now()]);
                app(Forms::class)->save($sheet, $child, ['diet' => 'none', 'allergies' => 'Nuts and pollen', 'intolerances' => ':none', 'medical_needs' => 'Inhaler before sports', 'swimmer' => 'yes'], null);
            }
        });

        // 128 MB that cannot be raised: a clear answer, no PDF that breaks off.
        $this->assertSame(self::MEMORY_MB, CampFolder::memoryShortfall());
        $this->measure('Camp folder at 128 MB that cannot be raised: refused (REST)', fn () => $this->withToken($token)->get('/api/v1/events/'.$event->public_id.'/camp-folder')
            ->assertStatus(503)->assertJson(['error' => 'memory_limit', 'memory_limit_mb' => self::MEMORY_MB, 'needed_mb' => CampFolder::MEMORY_MB]));

        // The hoster lets PHP raise it (.user.ini or ini_set()): 100 children within 256 MB and 30 seconds.
        config(['kasmin.memory_raise' => true]);
        $this->assertNull(CampFolder::memoryShortfall());
        $this->assertSame(self::MEMORY_MB.'M', ini_get('memory_limit'), 'only asked, not changed');
        $pdf = $this->measure('Camp folder PDF, 100 children with safety sheets (REST, 256 MB)', fn () => $this->withToken($token)->get('/api/v1/events/'.$event->public_id.'/camp-folder')->assertOk(),
            CampFolder::MEMORY_MB);
        $this->assertStringStartsWith('%PDF', (string) $pdf->getContent());
    }
}
