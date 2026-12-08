<?php

namespace Tests\Feature\Forms;

use App\Models\Automation;
use App\Models\Form;
use App\Models\MailTemplate;
use App\Support\Install\Defaults;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * N4: the update gives the safety sheet and every form with emergency contacts the settings that stand for what they did
 * by their key – health data, reminders, asked for for events, their mail templates – and turns "applies until age 16"
 * into "maximum age 15". Mail templates of the category "Safety sheet" are in "Forms" afterwards, with unchanged texts.
 */
class FormSettingsMigrationTest extends TestCase
{
    use RefreshDatabase;

    private const string MIGRATION = 'database/migrations/2028_04_20_000100_form_settings_instead_of_the_fixed_safety_sheet.php';

    protected function useSchemaSnapshot(): bool
    {
        return false;
    }

    /** The tables as they were before N4. */
    private function before(): void
    {
        Schema::table('forms', function (Blueprint $table) {
            foreach (['request', 'confirm', 'reminder', 'thanks'] as $kind) {
                $table->dropConstrainedForeignId($kind.'_template_id');
            }
        });
        Schema::table('forms', fn (Blueprint $table) => $table->dropColumn(['health_data', 'send_reminders', 'track_missing', 'min_age']));
        Schema::table('forms', fn (Blueprint $table) => $table->renameColumn('max_age', 'applies_until_age'));
    }

    public function test_the_safety_sheet_keeps_working_as_before(): void
    {
        app(Defaults::class)->install('en');
        $sheet = Form::query()->where('key', 'safety_sheet')->value('id');
        $general = Form::query()->where('key', 'general_information')->value('id');
        $emergency = Form::query()->create(['name' => 'Contacts', 'kind' => 'person', 'family_emergency_contacts' => true])->id;
        $reminders = Automation::query()->where('action', 'safety_sheet_reminder')->firstOrFail();
        $reminders->update(['config' => ['form' => 'safety_sheet']]);
        DB::table('automation_subjects')->insert(['automation_id' => $reminders->id, 'subject' => 'event:3:family:5', 'count' => 2, 'last_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        $template = MailTemplate::query()->where('key', 'safety_sheet_request')->firstOrFail();
        $text = $template->contents()->where('locale', 'en')->value('html');
        DB::table('mail_templates')->whereIn('key', ['safety_sheet_request', 'safety_sheet_confirm', 'safety_sheet_thanks'])->update(['category' => 'safety_sheet', 'group' => 'event']);
        $this->before();
        DB::table('forms')->where('id', $sheet)->update(['applies_until_age' => 16]);

        (require base_path(self::MIGRATION))->up();
        (require base_path(self::MIGRATION))->up(); // a second run changes nothing

        $row = fn (int $id) => (array) DB::table('forms')->where('id', $id)->first();
        $ids = MailTemplate::query()->pluck('id', 'key');
        $this->assertEquals([1, 1, 1, 15, $ids['safety_sheet_request'], $ids['safety_sheet_confirm'], $ids['safety_sheet_reminder'], $ids['safety_sheet_thanks']],
            array_map(fn (string $column) => $row($sheet)[$column], ['health_data', 'send_reminders', 'track_missing', 'max_age', 'request_template_id', 'confirm_template_id', 'reminder_template_id', 'thanks_template_id']));
        $this->assertEquals([1, 1, 1], [$row($emergency)['health_data'], $row($emergency)['send_reminders'], $row($emergency)['track_missing']], 'every form with emergency contacts');
        $this->assertEquals([0, 0, 0, null], [$row($general)['health_data'], $row($general)['send_reminders'], $row($general)['track_missing'], $row($general)['reminder_template_id']]);
        $this->assertSame(['forms', 'form'], [(string) DB::table('mail_templates')->where('id', $template->id)->value('category'), (string) DB::table('mail_templates')->where('id', $template->id)->value('group')]);
        $this->assertSame($text, $template->contents()->where('locale', 'en')->value('html'), 'the text stays');
        $this->assertSame(['form:'.$sheet.':event:3:family:5'], DB::table('automation_subjects')->where('automation_id', $reminders->id)->pluck('subject')->all());
        $this->assertSame(0, DB::table('mail_templates')->where('category', 'safety_sheet')->count());
    }

    /** Review N4: an automation that named another form keeps reminding of it, with the mails of the safety sheet as before. */
    public function test_review_n4_the_form_a_reminder_automation_names_keeps_its_reminders(): void
    {
        app(Defaults::class)->install('en');
        $general = Form::query()->where('key', 'general_information')->value('id');
        Automation::query()->where('action', 'safety_sheet_reminder')->firstOrFail()->update(['config' => ['form' => 'general_information']]);
        $this->before();

        $migration = require base_path(self::MIGRATION);
        $this->assertInstanceOf(Migration::class, $migration);
        $this->assertTrue(method_exists($migration, 'up'));
        $migration->up();

        $row = (array) DB::table('forms')->where('id', $general)->first();
        $ids = MailTemplate::query()->pluck('id', 'key');
        $this->assertEquals([1, 0, 0, $ids['safety_sheet_request'], $ids['safety_sheet_reminder'], null],
            [$row['send_reminders'], $row['health_data'], $row['track_missing'], $row['request_template_id'], $row['reminder_template_id'], $row['thanks_template_id']]);
    }
}
