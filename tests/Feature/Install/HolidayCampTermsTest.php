<?php

namespace Tests\Feature\Install;

use App\Models\EventTemplate;
use App\Models\Role;
use App\Support\Install\Defaults;
use App\Support\Install\EventTemplateDefaults;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * N10 (19): "Ferienlager" instead of "Lager" (glossary B9). The update renames the old standard names only where they are
 * unchanged; the German texts no longer use "Lager" or its compounds.
 */
class HolidayCampTermsTest extends TestCase
{
    use RefreshDatabase;

    private function migrate(): void
    {
        (require database_path('migrations/2028_05_30_000100_holiday_camp_terms.php'))->up(); // @phpstan-ignore method.nonObject
    }

    public function test_the_update_renames_the_unchanged_standard_names_only(): void
    {
        app(Defaults::class)->installRoles();
        $leader = Role::query()->where('key', 'camp_leader')->firstOrFail();
        DB::table('roles')->where('id', $leader->id)->update(['name' => '"Lagerleitung"']);
        $camp = app(EventTemplateDefaults::class)->installCamp(true);
        DB::table('events')->where('id', $camp->id)->update(['title' => 'Lager (Kinder, mit Übernachtung)']);
        $own = EventTemplate::query()->create(['title' => 'lager (kinder, mit übernachtung)', 'is_template' => true, 'status' => 'draft', 'starts_at' => '2027-07-03 09:00', 'ends_at' => '2027-07-10 16:00']);
        $event = EventTemplate::query()->create(['title' => 'Lager (Kinder, mit Übernachtung)', 'is_template' => false, 'status' => 'draft', 'starts_at' => '2027-07-03 09:00', 'ends_at' => '2027-07-10 16:00']);

        $this->migrate();
        $this->migrate(); // a second run changes nothing

        $this->assertSame('Leitung', $leader->refresh()->name);
        $this->assertSame('"Leitung"', DB::table('roles')->where('id', $leader->id)->value('name'));
        $this->assertSame('Ferienlager (Kinder, mit Übernachtung)', $camp->refresh()->title);
        // An event type the organisation renamed and an event (not a type) stay as they are.
        $this->assertSame('lager (kinder, mit übernachtung)', $own->refresh()->title);
        $this->assertSame('Lager (Kinder, mit Übernachtung)', $event->refresh()->title);
    }

    public function test_english_names_and_texts_per_language_are_renamed_and_changed_names_kept(): void
    {
        app(Defaults::class)->installRoles();
        $leader = Role::query()->where('key', 'camp_leader')->firstOrFail();
        DB::table('roles')->where('id', $leader->id)->update(['name' => '{"de":"Lagerleitung","en":"Camp leader"}']);
        $this->migrate();
        $stored = DB::table('roles')->where('id', $leader->id)->value('name');
        $this->assertIsString($stored);
        $this->assertSame(['de' => 'Leitung', 'en' => 'Leader'], json_decode($stored, true));

        DB::table('roles')->where('id', $leader->id)->update(['name' => '"Camp leader"']);
        $this->migrate();
        $this->assertSame('"Leader"', DB::table('roles')->where('id', $leader->id)->value('name'));

        DB::table('roles')->where('id', $leader->id)->update(['name' => '"Lagerleitung Sommer"']);
        $this->migrate();
        $this->assertSame('"Lagerleitung Sommer"', DB::table('roles')->where('id', $leader->id)->value('name'));
    }

    public function test_the_german_texts_say_ferienlager(): void
    {
        $files = glob(lang_path('de/*.php'));
        $this->assertNotFalse($files);
        foreach ($files as $file) {
            $text = (string) json_encode(require $file, JSON_UNESCAPED_UNICODE);
            // "lager.example.org" is an address, not a term.
            preg_match_all('/[\p{L}-]*Lager[\p{L}]*/u', $text, $found);
            $this->assertSame([], array_values(array_filter($found[0], fn (string $word) => ! str_starts_with(ltrim($word, '-'), 'Ferienlager'))), basename($file));
            $this->assertStringNotContainsString('Sommerlager', $text, basename($file));
        }
        $this->assertSame('Mappe der Veranstaltung', __('lists.folder', [], 'de'));
        $this->assertSame('Event folder', __('lists.folder', [], 'en'));
        $this->assertSame(['Leitung', 'Leader'], [Defaults::ROLES['camp_leader']['de'], Defaults::ROLES['camp_leader']['en']]);
    }
}
