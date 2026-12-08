<?php

namespace Tests\Feature\Schema;

use App\Models\Event;
use App\Models\Form;
use App\Models\FormResponse;
use App\Models\Person;
use App\Models\PersonField;
use App\Models\RegistrationAnswer;
use App\Support\System\UpgradeReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Package 07: the one-time migration removes the spaces at the beginning and end of what was stored before input was
 * trimmed everywhere – plain and encrypted values, in blocks – and reports how many; values that would then be the same as
 * another e-mail address or unique field value stay and are reported instead.
 */
class TrimStoredValuesMigrationTest extends TestCase
{
    use RefreshDatabase;

    private const string MIGRATION = 'migrations/2028_01_20_000100_trim_stored_values.php';

    private function migrate(): void
    {
        $migration = require database_path(self::MIGRATION);
        $this->assertTrue(is_object($migration) && method_exists($migration, 'up'));
        $migration->up();
    }

    public function test_a_new_installation_has_nothing_to_trim_and_no_report(): void
    {
        $this->migrate();
        $this->assertSame([], UpgradeReport::pull());
    }

    public function test_stored_values_are_trimmed_and_counted(): void
    {
        app()->setLocale('en');
        $kim = Person::factory()->create(['first_name' => 'Kim', 'last_name' => 'Ash', 'birth_date' => '2015-01-01']);
        DB::table('people')->where('id', $kim->id)->update(['first_name' => ' Kim', 'last_name' => "Ash\u{00A0}\n", 'city' => ' Vienna ', 'street' => "Lane 1\nback house"]);
        $mail = $kim->contactPoints()->create(['type' => 'email', 'value' => 'kim@example.org']);
        $phone = $kim->contactPoints()->create(['type' => 'phone', 'value' => '+43 1 2']);
        DB::table('contact_points')->where('id', $mail->id)->update(['value' => ' kim@example.org ']);
        DB::table('contact_points')->where('id', $phone->id)->update(['value' => "\t+43 1 2"]);
        $kim->emergencyContacts()->create(['name' => 'Gil', 'phone' => '+43 2', 'note' => 'x']);
        DB::table('emergency_contacts')->where('person_id', $kim->id)->update(['name' => ' Gil ', 'note' => " first line\nsecond line \n"]);

        $spirit = new PersonField;
        $spirit->fill(['name' => 'Spirit name', 'type' => 'text'])->save();
        DB::table('person_field_values')->insert(['person_id' => $kim->id, 'person_field_id' => $spirit->id, 'text_value' => " Swift  Otter \u{200B}", 'created_at' => now(), 'updated_at' => now()]);

        $form = Form::query()->create(['name' => 'Questions', 'kind' => 'person']);
        $event = Event::query()->create(['title' => 'Camp', 'starts_at' => '2027-07-01 10:00', 'ends_at' => '2027-07-08 16:00', 'status' => 'open']);
        $answer = RegistrationAnswer::query()->create(['event_id' => $event->id, 'form_id' => $form->id, 'person_id' => $kim->id, 'form_version' => 1,
            'values' => ['arrival' => ' Friday ', 'days' => [' Mon', 'Tue '], 'bus' => true], 'confidential' => ['meds' => " Asthma\n", 'food' => 'veggie']]);
        $response = FormResponse::query()->create(['form_id' => $form->id, 'person_id' => $kim->id, 'form_version' => 1, 'values' => ['allergy' => ' nuts ']]);
        $unreadable = FormResponse::query()->create(['form_id' => $form->id, 'person_id' => $kim->id, 'form_version' => 1, 'values' => ['allergy' => 'none']]);
        DB::table('form_responses')->where('id', $unreadable->id)->update(['values' => 'encrypted with another key']);
        DB::table('payments')->insert(['amount_cents' => 4000, 'paid_on' => '2027-07-05', 'method' => 'bank', 'payer_name' => ' Alex Ash', 'reference' => 'Camp Kim ', 'match' => 'unmatched', 'created_at' => now(), 'updated_at' => now()]);

        $this->migrate();

        $kim->refresh();
        $this->assertSame(['Kim', 'Ash', 'Vienna', "Lane 1\nback house"], [$kim->first_name, $kim->last_name, $kim->city, $kim->street], 'only at the ends, never inside');
        $this->assertSame(['kim@example.org', '+43 1 2'], [$mail->fresh()?->value, $phone->fresh()?->value]);
        $this->assertSame(['Gil', "first line\nsecond line"], [$kim->emergencyContacts()->value('name'), $kim->emergencyContacts()->value('note')]);
        $this->assertSame('Swift  Otter', DB::table('person_field_values')->where('person_field_id', $spirit->id)->value('text_value'));
        $answer->refresh();
        $this->assertEquals(['arrival' => 'Friday', 'days' => ['Mon', 'Tue'], 'bus' => true], $answer->values);
        $this->assertEquals(['meds' => 'Asthma', 'food' => 'veggie'], $answer->confidential, 'encrypted: decrypted and encrypted again');
        $this->assertEquals(['allergy' => 'nuts'], $response->fresh()?->values);
        $this->assertSame('encrypted with another key', DB::table('form_responses')->where('id', $unreadable->id)->value('values'), 'not readable: left as it is');
        $this->assertSame(['Alex Ash', 'Camp Kim'], [DB::table('payments')->value('payer_name'), DB::table('payments')->value('reference')]);

        // 3 people values, 2 contacts, 2 emergency values, 1 field, 3 answer rows, 2 bank values.
        $this->assertSame([
            'Spaces at the beginning and end removed from 13 stored values: names and addresses 3, e-mail addresses and phone numbers 2, emergency contacts 2, own fields 1, form answers 3, bank lines 2.',
            '1 encrypted values could not be read with the key of the installation and were left as they are.',
        ], UpgradeReport::pull());
        $this->assertSame([], UpgradeReport::pull(), 'the report is shown once');

        // A second run changes nothing.
        $this->migrate();
        $this->assertStringContainsString('from 0 stored values', implode(' ', UpgradeReport::pull()));
    }

    public function test_values_that_would_be_the_same_as_another_stay_and_are_reported(): void
    {
        app()->setLocale('en');
        $alex = Person::factory()->create(['first_name' => 'Alex', 'last_name' => 'Ash']);
        $sam = Person::factory()->create(['first_name' => 'Sam', 'last_name' => 'Birch']);
        $alex->contactPoints()->create(['type' => 'email', 'value' => 'alex@example.org']);
        $copy = $sam->contactPoints()->create(['type' => 'email', 'value' => 'x@example.org']);
        DB::table('contact_points')->where('id', $copy->id)->update(['value' => ' Alex@example.org']);

        $number = new PersonField;
        $number->fill(['name' => 'Member number', 'type' => 'text', 'is_unique' => true])->save();
        DB::table('person_field_values')->insert([
            // A leading space: MariaDB and MySQL ignore trailing spaces in unique keys (PAD SPACE), so 'm-1 ' could not exist there.
            ['person_id' => $alex->id, 'person_field_id' => $number->id, 'text_value' => 'M-1', 'unique_value' => 'm-1', 'created_at' => now(), 'updated_at' => now()],
            ['person_id' => $sam->id, 'person_field_id' => $number->id, 'text_value' => ' M-1', 'unique_value' => ' m-1', 'created_at' => now(), 'updated_at' => now()],
            ['person_id' => $sam->id, 'person_field_id' => $number->id, 'text_value' => ' M-2', 'unique_value' => ' m-2', 'created_at' => now(), 'updated_at' => now()],
        ]);

        $this->migrate();

        $this->assertSame(' Alex@example.org', $copy->fresh()?->value, 'another person has this address');
        $this->assertSame(['M-1', ' M-1', 'M-2'], DB::table('person_field_values')->orderBy('id')->pluck('text_value')->all());
        $this->assertSame('m-2', DB::table('person_field_values')->where('text_value', 'M-2')->value('unique_value'), 'the lower-case copy follows');
        $lines = UpgradeReport::pull();
        $this->assertCount(2, $lines);
        $this->assertStringContainsString('own fields 1', $lines[0]);
        $this->assertSame('2 values were not trimmed because they would then be the same as another e-mail address or unique field value (people: #'.$sam->id.'). Please check these people (duplicates) and correct the values by hand.', $lines[1]);
    }

    public function test_the_upgrade_prints_the_report(): void
    {
        UpgradeReport::add('trimmed_unreadable', ['count' => 2]);
        Artisan::call('kasmin:upgrade', ['--no-backup' => true]);
        $this->assertStringContainsString('2 encrypted values could not be read', Artisan::output());
        $this->assertSame([], UpgradeReport::pull());
        // The self-update calls kasmin:upgrade and puts the same lines on the page that ends the update (Updater::finish()).
        // Other migrations of the same run may add their own lines (e.g. package N3 on a database with several addresses).
        $this->assertContains('2 encrypted values could not be read with the key of the installation and were left as they are.', UpgradeReport::pulled());
        $this->assertSame([], UpgradeReport::pulled());
    }
}
