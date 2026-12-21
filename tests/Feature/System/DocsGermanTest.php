<?php

namespace Tests\Feature\System;

use Tests\TestCase;

/**
 * The user documentation – from getting started to the portal handbook – exists in English (docs/<section>) and German
 * (docs/de/<section>). Both have the same pages with the same sections, so a change in one language is not forgotten in the
 * other. Not here: docs/api (English first) and docs/development (English only).
 */
class DocsGermanTest extends TestCase
{
    /** The sections of the documentation that must exist in both languages (also checked by tests/ci/check-docs.php). */
    private const array SECTIONS = ['getting-started', 'installation', 'installation/technical', 'people', 'events', 'money', 'accounting', 'communication', 'administration', 'portal'];

    public function test_every_page_exists_in_both_languages(): void
    {
        foreach (self::SECTIONS as $section) {
            $english = $this->pages('docs/'.$section);
            $german = $this->pages('docs/de/'.$section);

            $this->assertNotSame([], $english, 'docs/'.$section.' is empty');
            $this->assertSame([], array_values(array_diff($english, $german)), 'pages without a German counterpart in docs/de/'.$section);
            $this->assertSame([], array_values(array_diff($german, $english)), 'German pages without an English counterpart in docs/'.$section);
        }
    }

    public function test_german_pages_have_a_title_and_the_same_sections(): void
    {
        foreach (self::SECTIONS as $section) {
            foreach ($this->pages('docs/'.$section) as $page) {
                $german = base_path('docs/de/'.$section.'/'.$page);
                if (! is_file($german)) {
                    continue; // reported by the test above
                }
                $text = (string) file_get_contents($german);

                $this->assertStringStartsWith('# ', $text, $section.'/'.$page.': the first line is the title');
                $this->assertSame(
                    $this->sections((string) file_get_contents(base_path('docs/'.$section.'/'.$page))),
                    $this->sections($text),
                    $section.'/'.$page.': number of "## " headings differs between docs/'.$section.' and docs/de/'.$section,
                );
            }
        }
    }

    /** @return list<string> */
    private function pages(string $directory): array
    {
        $pages = array_map(basename(...), glob(base_path($directory.'/*.md')) ?: []);
        sort($pages);

        return $pages;
    }

    private function sections(string $text): int
    {
        return (int) preg_match_all('/^## /m', $text);
    }
}
