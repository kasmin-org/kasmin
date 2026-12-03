<?php

namespace Tests\Feature\Forms;

use App\Models\EmergencyContact;
use App\Models\Form;
use App\Models\FormResponse;
use App\Models\Person;
use App\Support\Demo\DemoData;
use App\Support\Forms\Forms;
use App\Support\Install\Defaults;
use App\Support\People\Relations;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The demo data show the reworked safety sheet (package 02c): filled in sheets that pass the rules of the form, and
 * relations of emergency contacts from the suggestions.
 */
class SafetySheetDemoTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, array{string}> */
    public static function locales(): array
    {
        return ['German' => ['de'], 'English' => ['en']];
    }

    #[DataProvider('locales')]
    public function test_demo_families_have_valid_safety_sheets_and_suggested_relations(string $locale): void
    {
        app()->setLocale($locale);
        app(Defaults::class)->install($locale);
        app(DemoData::class)->generate($locale, 4, 1);
        $sheet = Form::query()->where('key', 'safety_sheet')->with('fields')->firstOrFail();
        $responses = FormResponse::query()->where('form_id', $sheet->id)->get();
        $this->assertNotEmpty($responses, $locale);
        foreach ($responses as $response) {
            $child = Person::query()->findOrFail($response->person_id);
            $this->assertTrue(validator(['values' => $response->values], app(Forms::class)->rules($sheet, $child))->passes(), $locale.' '.json_encode($response->values));
            $this->assertNotNull($response->confirmed_at);
            $this->assertArrayNotHasKey('allergy_severity', $response->values);
        }
        $relations = EmergencyContact::query()->pluck('relation')->unique()->values()->all();
        $this->assertNotEmpty($relations);
        $this->assertSame([], array_values(array_diff($relations, Relations::suggestions())), $locale);
    }
}
