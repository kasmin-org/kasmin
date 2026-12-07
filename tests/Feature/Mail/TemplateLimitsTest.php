<?php

namespace Tests\Feature\Mail;

use App\Support\Documents\DocumentContext;
use App\Support\Documents\DocumentException;
use App\Support\Documents\DocumentText;
use App\Support\Mail\MailException;
use App\Support\Mail\TemplateRenderer;
use App\Support\Mail\Twig\TwigLimits;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Review of package 20, question 189: the sandbox decides what a template may name, TwigLimits what it may cost. A text that
 * doubles itself, a join or capture of itself, loops inside loops or the spread operator stop with a problem of the
 * template – in the mail templates and in the texts of the document templates alike – instead of filling the memory of the
 * PHP process (a fatal error) or running for minutes. The cases here stay small enough to finish without the limits.
 */
class TemplateLimitsTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, string> templates over a limit, each some MB or some ten thousand passes without one */
    private static function tooExpensive(): array
    {
        $seed = '{% set s = "xxxxxxxxxxxxxxxx" %}';

        return [
            'a text added to itself' => $seed.str_repeat('{% set s = s ~ s %}', 17).'{{ s|length }}',
            'a text joined with itself' => $seed.str_repeat('{% set s = [s, s, s, s]|join %}', 9).'{{ s|length }}',
            'a text captured twice' => $seed.str_repeat('{% set s %}{{ s }}{{ s }}{% endset %}', 20).'{{ s|length }}',
            'a text escaped again and again' => '{% set s = "&&&&&&&&&&&&&&&&" %}'.str_repeat('{% set s = s ~ s %}', 12).'{{ s'.str_repeat('|e', 6).'|length }}',
            'a long text printed in a loop' => $seed.str_repeat('{% set s = s ~ s %}', 15).'{% for i in [1, 2, 3, 4, 5, 6, 7, 8, 9, 10] %}{% for j in [1, 2, 3, 4] %}{{ s }}{% endfor %}{% endfor %}',
            'loops inside loops' => '{% set a = [1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11] %}{% for i in a %}{% for j in a %}{% for k in a %}{% for l in a %}{% endfor %}{% endfor %}{% endfor %}{% endfor %}x',
            'the spread operator' => '{% set a = [1] %}{% set a = [...a, ...a] %}{{ a|length }}',
            'a range' => '{% for i in 1..100000 %}{% endfor %}x',
        ];
    }

    public function test_review_p20_a_mail_template_cannot_fill_the_memory_or_loop_for_minutes(): void
    {
        $renderer = app(TemplateRenderer::class);
        foreach (self::tooExpensive() as $case => $html) {
            try {
                $renderer->renderStrings('Subject', $html, null, []);
                $this->fail('Rendered: '.$case);
            } catch (MailException) {
                $this->addToAssertionCount(1);
            }
        }

        // Saving says why in plain words.
        $this->assertSame([__('mail.problems.too_big')], $renderer->validate('Subject', self::tooExpensive()['a text added to itself'], null));
        $this->assertSame([__('mail.problems.too_many_loops', ['max' => '10.000'])], $renderer->validate('Subject', self::tooExpensive()['loops inside loops'], null));
        $this->assertSame([__('mail.problems.spread')], $renderer->validate('Subject', self::tooExpensive()['the spread operator'], null));

        // What templates usually do still works: loops, joins, captures, filters.
        $this->assertSame('1-1A, B2-2A, B3-3A, Bx1', $renderer->renderStrings('S', '{% for i in [1, 2, 3] %}{{ i ~ "-" ~ loop.index }}{{ ["a", "b"]|join(", ")|upper }}{% endfor %}{% set t %}x{{ 1 }}{% endset %}{{ t }}', null, [])['html']);
    }

    public function test_review_p20_a_text_of_a_document_template_cannot_fill_the_memory_or_loop_for_minutes(): void
    {
        $vars = DocumentContext::sample('invoice')['vars'];
        foreach (self::tooExpensive() as $case => $text) {
            try {
                DocumentText::html($text, $vars);
                $this->fail('Rendered: '.$case);
            } catch (DocumentException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->assertSame([__('mail.problems.too_big')], DocumentText::problems(self::tooExpensive()['a text joined with itself'], $vars));

        // The limits count per render: many texts one after the other are fine.
        for ($i = 0; $i < 3; $i++) {
            // 10 + 100 + 900 + 8,100 passes, just below the limit
            $this->assertSame('8100', DocumentText::html('{% set n = 0 %}{% for i in [1, 2, 3, 4, 5, 6, 7, 8, 9, 10] %}{% for j in [1, 2, 3, 4, 5, 6, 7, 8, 9, 10] %}{% for k in [1, 2, 3, 4, 5, 6, 7, 8, 9] %}{% for l in [1, 2, 3, 4, 5, 6, 7, 8, 9] %}{% set n = n + 1 %}{% endfor %}{% endfor %}{% endfor %}{% endfor %}{{ n }}', $vars));
            $this->assertLessThan(TwigLimits::MAX_ITERATIONS, 10 + 100 + 900 + 8100);
        }
    }
}
