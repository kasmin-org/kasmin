<?php

namespace Tests\Feature\System;

use App\Filament\Pages\EventListsPage;
use App\Filament\Pages\SeasonWizardPage;
use App\Filament\Resources\EventSeries\EventSeriesResource;
use App\Filament\Support\PageExplanation;
use App\Models\Person;
use App\Models\Role;
use App\Support\Install\Defaults;
use DOMDocument;
use DOMXPath;
use Filament\Http\Middleware\AuthenticateSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** 02h: every page of the navigation says under its heading what it is for, with two examples, in both languages. */
class PageExplanationTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_page_of_the_navigation_explains_itself_in_both_languages(): void
    {
        $missing = [];
        foreach (PageExplanation::classes() as $class) {
            foreach (['de' => 'z. B.', 'en' => 'e.g.'] as $locale => $example) {
                $text = PageExplanation::text($class, $locale);
                if ($text === null || trim($text) === '') {
                    $missing[] = $locale.': '.$class;

                    continue;
                }
                // Short enough for a phone, with examples, and in the wording of the guidelines.
                $this->assertLessThanOrEqual(300, mb_strlen($text), $locale.': '.$class);
                $this->assertStringContainsString($example, $text, $locale.': '.$class);
                $this->assertDoesNotMatchRegularExpression('/\b(Eltern|parents?)\b/iu', $text, $locale.': '.$class);
            }
            $this->assertNotSame(PageExplanation::text($class, 'de'), PageExplanation::text($class, 'en'), $class);
        }
        $this->assertSame([], $missing, 'pages without an explanation');
        $this->assertGreaterThanOrEqual(50, count(PageExplanation::classes()));
    }

    public function test_there_is_no_explanation_without_a_page(): void
    {
        $keys = array_map(PageExplanation::key(...), PageExplanation::classes());
        $this->assertSame(count($keys), count(array_unique($keys)), 'two pages with the same key');
        foreach (['de', 'en'] as $locale) {
            /** @var array<string, string> $texts */
            $texts = trans('admin.explanations', [], $locale);
            $named = array_map(fn (string $key): string => Str::chopEnd($key, ['_without_letters', '_without_children']), array_keys($texts)); // a variant while they are not used (N11)
            $this->assertSame([], array_values(array_diff($named, $keys)), $locale);
        }
    }

    /** @return array<string, array{0: string, 1: class-string}> */
    public static function samplePages(): array
    {
        return [
            'event series' => ['/admin/event-series', EventSeriesResource::class],
            'new season' => ['/admin/season', SeasonWizardPage::class],
            'lists' => ['/admin/lists', EventListsPage::class],
        ];
    }

    #[DataProvider('samplePages')]
    public function test_the_explanation_stands_under_the_heading_next_to_the_help_link(string $url, string $class): void
    {
        $xpath = $this->open('en', $url);
        $explanation = (string) PageExplanation::text($class, 'en');
        $header = '//header[contains(@class, "fi-header")]';
        $this->assertSame($explanation, trim((string) $xpath->evaluate('string('.$header.'//p[@data-page-explanation])')));
        // Right after the heading, and the link to the help right after the explanation.
        $this->assertSame(1, (int) $xpath->evaluate('count('.$header.'//h1/following-sibling::p[@data-page-explanation][1]/following-sibling::a[@data-help-link])'));
    }

    public function test_german_installations_explain_in_german(): void
    {
        $xpath = $this->open('de', '/admin/event-series');
        $this->assertSame('Eine Reihe fasst Veranstaltungen zusammen, die sich wiederholen – z. B. die wöchentliche Chorprobe oder das Ferienlager jedes Jahr.',
            trim((string) $xpath->evaluate('string(//p[@data-page-explanation])')));
    }

    /** Pages to create, edit or view a record say what they are in their heading; they have no explanation. */
    public function test_pages_of_a_single_record_have_no_explanation(): void
    {
        $xpath = $this->open('en', '/admin/event-series/create');
        $this->assertSame(0, (int) $xpath->evaluate('count(//p[@data-page-explanation])'));
        $this->assertNull(PageExplanation::forScopes([]));
    }

    private function open(string $locale, string $url): DOMXPath
    {
        app(Defaults::class)->install($locale);
        app()->setLocale($locale);
        $this->withoutMiddleware(AuthenticateSession::class);
        $person = Person::factory()->create();
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $user = self::loginAddress($person->id, 'administrator@example.org');
        $html = (string) $this->actingAs($user)->withSession(['two_factor_passed' => true])->get($url)->assertOk()->getContent();

        $dom = new DOMDocument;
        libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="UTF-8">'.$html);
        libxml_clear_errors();

        return new DOMXPath($dom);
    }
}
