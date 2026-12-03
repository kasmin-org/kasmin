<?php

namespace Tests\Webhoster;

use App\Models\ApiToken;
use App\Models\Group;
use App\Models\ImportBatch;
use App\Models\Person;
use App\Models\PersonField;
use App\Support\People\RuleGroupRefresh;
use Illuminate\Support\Facades\Artisan;

/**
 * An import of 2,000 people (half of them children with a legal guardian), with groups and two custom fields: the dry
 * run in one request, the import in blocks over several requests – none of them over the limits. Three groups with rules
 * (G3, 0.50): every request recalculates them at its end for the people it imported (at most 5 s, the rest goes to the
 * next call of the cron job), within the same limits.
 */
class ImportOfTwoThousandPeopleTest extends WebhosterTestCase
{
    public const ROWS = 2000;

    public function test_two_thousand_people_in_blocks(): void
    {
        $admin = $this->admin();
        $size = PersonField::query()->create(['name' => 'T-shirt size', 'type' => 'choice', 'choices' => ['S', 'M', 'L']]);
        $since = PersonField::query()->create(['name' => 'Member since', 'type' => 'date']);
        $newsletter = Group::query()->create(['name' => 'Newsletter', 'kind' => 'manual']);
        $grownUps = Group::query()->create(['name' => 'Grown-ups (rules)', 'kind' => 'dynamic', 'filter' => ['match' => 'all', 'rules' => [['field' => 'age', 'min' => 18]]]]);
        $kids = Group::query()->create(['name' => 'Kids with size M (rules)', 'kind' => 'dynamic', 'filter' => ['match' => 'all', 'rules' => [['field' => 'age', 'max' => 17], ['field' => 'person_field', 'person_field' => $size->id, 'op' => 'equals', 'field_value' => 'M']]]]);
        $readers = Group::query()->create(['name' => 'Grown-ups in the newsletter (rules)', 'kind' => 'dynamic', 'filter' => ['match' => 'all', 'rules' => [['field' => 'group', 'value' => $grownUps->id], ['field' => 'group', 'value' => $newsletter->id]]]]);
        $rows = [];
        for ($i = 0; $i < self::ROWS; $i++) {
            $child = $i % 2 === 1;
            $rows[] = ['source_id' => 'p'.$i, 'first_name' => 'First'.$i, 'last_name' => 'Family'.intdiv($i, 2), 'birth_date' => $child ? '2016-05-'.sprintf('%02d', 1 + $i % 28) : '1984-02-'.sprintf('%02d', 1 + $i % 28),
                'email' => $child ? null : 'person'.$i.'@example.org', 'phone' => '+43 660 '.(2000000 + $i), 'street' => 'Lane '.$i, 'postal_code' => '1010', 'city' => 'Vienna',
                'groups' => $child ? 'Children' : 'Adults, Newsletter', 'field:'.$size->id => ['S', 'M', 'L'][$i % 3], 'field:'.$since->id => '2019-0'.(1 + $i % 9).'-01',
                'guardian1_first_name' => $child ? 'First'.($i - 1) : null, 'guardian1_last_name' => $child ? 'Family'.intdiv($i, 2) : null, 'guardian1_email' => $child ? 'person'.($i - 1).'@example.org' : null];
        }
        $token = ApiToken::issue($admin, 'import', ['import:write', 'people:read', 'people:write'])['plain'];

        $this->measure('Import dry run, 2,000 rows (REST)', fn () => $this->withToken($token)->postJson('/api/v1/imports/people/preview', ['source' => 'club', 'rows' => $rows])->assertOk());
        $answer = $this->measure('Import, 2,000 rows: first request (REST)', fn () => $this->withToken($token)->postJson('/api/v1/imports/people', ['source' => 'club', 'rows' => $rows])->assertStatus(202));
        $batch = (int) $answer->json('data.batch');
        $this->assertSame('running', $answer->json('data.status'));
        $this->assertGreaterThan(0, $answer->json('data.stats.done'));
        $requests = 1;
        while (ImportBatch::query()->findOrFail($batch)->status === 'running') {
            $requests++;
            $this->assertLessThan(30, $requests, 'the import goes on');
            $this->measure('Import, 2,000 rows: request '.$requests.' (REST, continue)', fn () => $this->withToken($token)->postJson('/api/v1/imports/'.$batch.'/continue')->assertSuccessful());
        }
        $batch = ImportBatch::query()->findOrFail($batch);
        $stats = (array) $batch->stats;
        $this->assertSame(['imported', self::ROWS, self::ROWS, []], [$batch->status, $stats['done'] ?? null, $stats['created'] ?? null, $stats['errors'] ?? null]);
        $this->assertNull($batch->pending, 'the rows are not kept');
        $this->assertSame(self::ROWS + 1, Person::query()->count());

        // Groups with rules: what the requests did not manage in their 5 s, the next call of the cron job does.
        $handedOver = app(RuleGroupRefresh::class)->handedOver;
        $this->measure('Groups with rules after the import: hourly run, '.$handedOver.' people were left for it (cron)', fn () => Artisan::call('kasmin:groups:update'));
        $imported = fn (Group $group) => $group->people()->where('first_name', 'like', 'First%')->count();
        $this->assertSame([1000, 334, 1000], [$imported($grownUps), $imported($kids), $imported($readers)]);
    }
}
