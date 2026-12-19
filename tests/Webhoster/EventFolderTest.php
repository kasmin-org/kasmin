<?php

namespace Tests\Webhoster;

use App\Models\ApiToken;
use App\Models\Event;
use App\Models\Form;
use App\Models\Participation;
use App\Models\Person;
use App\Models\PrintJob;
use App\Support\Forms\Forms;
use App\Support\Lists\EventFolderJobs;
use App\Support\People\Guardianships;
use App\Support\System\TimeBudget;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\AnswersChoices;

/**
 * The event folder (0.49, review 0.48 / 1A): 300 children with safety sheets in the background, in blocks of
 * EventFolderJobs::$perBlock – every request (start, cron job, continue) within 128 MB that cannot be raised and 30 seconds,
 * the file joined from the blocks. 0.48 made it in one piece and needed 256 MB (and more than 30 s from about 200 children).
 * The page of one child and a camp of one block are still made at once.
 */
class EventFolderTest extends WebhosterTestCase
{
    use AnswersChoices;

    public function test_event_folder_of_three_hundred_children_in_blocks(): void
    {
        Storage::fake('local');
        $admin = $this->admin();
        $token = ApiToken::issue($admin, 'folder', ['events:read', 'health:read'], false, null, true)['plain'];
        $event = Event::query()->create(['title' => 'Summer camp 2027', 'starts_at' => '2027-07-11 09:00', 'ends_at' => '2027-07-24 16:00', 'status' => 'open']);
        $event->roles()->create(['role_key' => 'child', 'name' => 'Child', 'capacity' => 300]);
        $sheet = Form::query()->where('key', 'safety_sheet')->with('fields')->firstOrFail();
        $guardians = $this->people(300, fn (int $n) => ['first_name' => 'Guardian'.$n, 'last_name' => 'Family'.$n, 'birth_date' => '1985-01-01']);
        $children = $this->people(300, fn (int $n) => ['first_name' => 'Child'.$n, 'last_name' => 'Family'.$n, 'birth_date' => '2016-05-15']);
        DB::transaction(function () use ($children, $guardians, $event, $sheet) {
            foreach ($children as $n => $id) {
                $child = Person::query()->findOrFail($id);
                app(Guardianships::class)->add($child, Person::query()->findOrFail($guardians[$n]), 'admin');
                DB::table('contact_points')->insert(['person_id' => $guardians[$n], 'type' => 'phone', 'value' => '+43 660 '.(1000000 + $n), 'created_at' => now(), 'updated_at' => now()]);
                Participation::query()->create(['event_id' => $event->id, 'person_id' => $id, 'role_key' => 'child', 'status' => 'registered', 'registered_at' => now()]);
                app(Forms::class)->save($sheet, $child, ['diet' => 'No restrictions', 'allergies' => self::yes('Nuts and pollen'), 'intolerances' => 'None', 'medical_needs' => self::yes('Inhaler before sports'), 'swimmer' => 'Yes'], null);
            }
        });
        $blocks = (int) ceil(300 / EventFolderJobs::$perBlock);
        $url = '/api/v1/events/'.$event->public_id.'/folder';

        // At once: the page of one child; the whole camp is refused with a clear answer (it is made in the background).
        $this->measure('Event folder: the page of one child (REST)', fn () => $this->withToken($token)->get($url.'?person='.Person::query()->findOrFail($children[0])->public_id)->assertOk());
        $this->withToken($token)->getJson($url)->assertStatus(422)->assertJson(['error' => 'too_large', 'participants' => 300]);

        // One block per request (the time budget used up after each): every request within 128 MB and 30 s.
        TimeBudget::$seconds = 0.0;
        $start = $this->measure('Event folder, 300 children: block 1 of '.$blocks.' (REST, start)', fn () => $this->withToken($token)->postJson($url.'/jobs')->assertStatus(202));
        $job = (int) $start->json('data.id');
        for ($n = 2; $n < $blocks; $n++) {
            $this->measure('Event folder: block '.$n.' of '.$blocks.' (cron job)', fn () => Artisan::call('kasmin:continue'));
        }
        $this->measure('Event folder: block '.$blocks.' of '.$blocks.' and joining the file (cron job)', fn () => Artisan::call('kasmin:continue'));
        $done = PrintJob::query()->findOrFail($job);
        $this->assertSame(['done', 300, 300], [$done->status, (int) ($done->stats['children'] ?? 0), (int) ($done->stats['pages'] ?? 0)]);
        $this->measure('Event folder: download of the file (REST)', fn () => $this->withToken($token)->get('/api/v1/event-folder/jobs/'.$job.'/download')->assertOk());

        // With the time budget of a request: as many blocks as fit into it, every request within the limits.
        TimeBudget::$seconds = null;
        $again = $this->measure('Event folder, 300 children: one request with the time budget (REST, start)', fn () => $this->withToken($token)->postJson($url.'/jobs')->assertSuccessful());
        $requests = 1;
        $job = PrintJob::query()->latest('id')->firstOrFail()->id;
        while ($again->json('data.status') === 'running') {
            $this->assertLessThan(12, ++$requests);
            $again = $this->measure('Event folder: request '.$requests.' with the time budget (REST, continue)', fn () => $this->withToken($token)->postJson('/api/v1/event-folder/jobs/'.$job.'/continue')->assertSuccessful());
        }
        $this->assertSame(['done', 300], [$again->json('data.status'), $again->json('data.pages')]);
    }
}
