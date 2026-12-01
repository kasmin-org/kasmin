<?php

namespace Tests\Feature\People;

use App\Models\Group;
use App\Models\MembershipType;
use App\Models\Person;
use App\Models\PersonField;
use App\Support\Import\PeopleImporter;
use App\Support\Install\Defaults;
use App\Support\People\GroupMembers;
use App\Support\People\PersonFields;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Review before 0.43: findings on custom fields for groups (P8) and the modes of automatic numbers (P7).
 */
class PersonFieldGroupsReviewTest extends TestCase
{
    use RefreshDatabase;

    private Group $team;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2027-03-01 10:00'));
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        $this->team = Group::query()->create(['name' => 'Team', 'kind' => 'manual']);
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @param  list<int>|null  $groups  null: for everybody
     */
    private function field(string $name, string $type, array $attributes = [], ?array $groups = null): PersonField
    {
        $field = new PersonField;
        $field->fill(['name' => $name, 'type' => $type] + $attributes)->save();
        if ($groups !== null) {
            PersonFields::setAppliesTo($field, 'groups', $groups);
        }

        return $field->refresh();
    }

    /**
     * F1: an automatic number only for some groups with a number in the file – the membership of the row gave out the next
     * automatic number first (and the counter moved on), as the fields for groups are set after the membership. A number from
     * the file is taken as it is; a person the field is not for gets the number the membership gives, as without the file.
     */
    public function test_the_import_takes_the_number_of_the_file_for_a_number_field_for_groups(): void
    {
        MembershipType::query()->create(['name' => 'Member', 'validity' => 'year']);
        $number = $this->field('Member number', 'auto_number', ['number_format' => 'M-{number}', 'auto_assign' => 'year_membership'], [$this->team->id]);

        app(PeopleImporter::class)->import([
            ['source_id' => '1', 'first_name' => 'Mia', 'last_name' => 'Doe', 'groups' => 'Team', 'membership_type' => 'Member', 'field:Member number' => 'M-100'],
            ['source_id' => '2', 'first_name' => 'Otto', 'last_name' => 'Doe', 'membership_type' => 'Member', 'field:Member number' => 'M-200'],
        ], 'old');
        $mia = Person::query()->where('first_name', 'Mia')->sole();
        $otto = Person::query()->where('first_name', 'Otto')->sole();

        $this->assertSame([$number->id => 'M-100'], app(PersonFields::class)->values($mia, all: true), 'the number of the file, no automatic one');
        $this->assertSame([$number->id => 'M-1'], app(PersonFields::class)->values($otto, all: true), 'not for Otto: the number of his membership');
        $this->assertSame(2, (int) $number->refresh()->next_number, 'only one number was given out');
    }
}
