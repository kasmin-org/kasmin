<?php

namespace Tests\Feature\System;

use App\Support\View\StrongTrans;
use Illuminate\Support\Facades\Blade;
use Symfony\Component\Finder\Finder;
use Tests\TestCase;

/**
 * P16 (0.46.2): texts in JavaScript are encoded for JavaScript (@js), translations never bring their own markup, and every
 * unescaped output ({!! !!}) of the templates is one that was checked.
 */
class TemplateEscapingTest extends TestCase
{
    /** The unescaped outputs that were checked: file => what each of them prints. */
    private const array UNESCAPED = [
        'mail/layout.blade.php' => ['\App\Support\Mail\MailBody::START', '$body', '\App\Support\Mail\MailBody::END', 'nl2br(e($footer))'],
        'portal/child-create.blade.php' => ['nl2br(e($note))'],
        'livewire/system-update.blade.php' => ['$changes'],
        // N7 (238): the changes of the versions of an entry of the update history – Changelog::between(), escaped as on the page above.
        'filament/pages/update.blade.php' => ['$changes'],
        // N2: the bar of the steps, built by ks_step_bar() of the set-up script – every text in it escaped (htmlspecialchars).
        'install/show.blade.php' => ['$stepBar'],
        // G38: the consent with the link to the privacy policy – PublicForms::privacyConsentHtml(), an HtmlString of escaped parts (http/https only).
        'public/checkbox.blade.php' => ['$text'],
        'filament/person-overview.blade.php' => ["\$links(\$o['guardians']) ?: '–'", "\$links(\$o['children']) ?: '–'"],
    ];

    public function test_no_template_puts_a_text_into_javascript_with_html_escaping_or_prints_unchecked_markup(): void
    {
        $found = [];
        foreach ((new Finder)->files()->in(resource_path('views'))->name('*.blade.php') as $file) {
            $name = str_replace('\\', '/', $file->getRelativePathname());
            $content = $file->getContents();
            $this->assertDoesNotMatchRegularExpression('/confirm\(\s*[\'"]\s*\{\{/', $content, $name.': confirm() with {{ }} – use @js()');
            // Review of 0.46.2: the same in any other JavaScript of an attribute (onsubmit, x-data, @click …) for a
            // translation or an input – the browser turns &#039; back into ' before the script runs.
            $this->assertDoesNotMatchRegularExpression('/\s(?:on[a-z]+|x-[a-z:.-]+|@[a-z.-]+)="[^"]*\'\{\{\s*(?:__|trans|trans_choice|old|request)\(/', $content, $name.': a text in JavaScript with {{ }} – use @js()');
            $this->assertDoesNotMatchRegularExpression('/\{!!\s*(__|trans|trans_choice|@lang)\(/', $content, $name.': a translation printed unescaped – use StrongTrans');
            preg_match_all('/\{!!\s*(.*?)\s*!!\}/s', $content, $m);
            foreach ($m[1] as $output) {
                $found[$name][] = $output;
            }
        }
        ksort($found);
        $expected = self::UNESCAPED;
        ksort($expected);
        $this->assertSame($expected, $found, 'a new {!! !!}: check it, then add it here');
    }

    public function test_a_translation_with_an_apostrophe_or_markup_stays_text(): void
    {
        app('translator')->addLines(['portal.cancel_confirm' => "Don't cancel? </script><b>x</b>"], 'en');
        $html = Blade::render('<form onsubmit="return confirm(@js(__(\'portal.cancel_confirm\')))"></form>');
        $this->assertStringNotContainsString("Don't", $html);
        $this->assertStringNotContainsString('</script>', $html);
        $this->assertStringContainsString('Don'.chr(92).'u0027t', $html); // the apostrophe as a JavaScript escape

        app('translator')->addLines(['system.restore.type_word' => '<img src=x onerror=alert(1)> Type :word'], 'en');
        $text = (string) StrongTrans::make('system.restore.type_word', [], ['word' => 'restore & <go>']);
        $this->assertSame('&lt;img src=x onerror=alert(1)&gt; Type <strong>restore &amp; &lt;go&gt;</strong>', $text);
        app('translator')->addLines(['automations.mail.intro' => 'the automation :name would now carry out :count action(s):'], 'en');
        $this->assertSame('the automation <strong>Reminder &lt;1&gt;</strong> would now carry out 3 action(s):', (string) StrongTrans::make('automations.mail.intro', ['count' => 3], ['name' => 'Reminder <1>']));
    }
}
