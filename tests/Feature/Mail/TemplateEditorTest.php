<?php

namespace Tests\Feature\Mail;

use App\Filament\Resources\MailTemplates\Pages\EditMailTemplate;
use App\Filament\Resources\MailTemplates\Pages\ListMailTemplates;
use App\Filament\Resources\MailTemplates\Pages\PreviewMailTemplate;
use App\Models\MailTemplate;
use App\Models\OutgoingMail;
use App\Models\Person;
use App\Models\Role;
use App\Support\Install\Defaults;
use App\Support\Mail\Composer;
use App\Support\Mail\MailException;
use App\Support\Mail\Placeholders;
use App\Support\Mail\TemplateCatalogue;
use App\Support\Mail\TemplateHtml;
use App\Support\Mail\TemplateRenderer;
use App\Support\Mail\TemplateStandards;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Editing, versions, standard texts and preview of mail templates.
 */
class TemplateEditorTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app()->setLocale('en');
        app(Defaults::class)->install('en');
    }

    private function login(string $role = 'administrator'): Person
    {
        auth()->forgetUser();
        $person = Person::factory()->create();
        $person->contactPoints()->create(['type' => 'email', 'value' => $role.'@example.org', 'verified_at' => now()]);
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', $role)->value('id')]);
        $user = self::loginAddress($person->id, $role.'@example.org');
        $this->actingAs($user)->withSession(['two_factor_passed' => true]);

        return $user;
    }

    private function template(string $key = 'form_reminder'): MailTemplate
    {
        return MailTemplate::query()->where('key', $key)->firstOrFail();
    }

    private function html(MailTemplate $template): string
    {
        return $template->refresh()->html;
    }

    public function test_every_standard_template_survives_saving_in_the_editor(): void
    {
        $this->login();
        $renderer = app(TemplateRenderer::class);
        foreach (MailTemplate::query()->orderBy('id')->get() as $template) {
            $before = $this->html($template);
            Livewire::test(EditMailTemplate::class, ['record' => $template->id])->call('save')->assertHasNoFormErrors();
            $after = $this->html($template);
            $this->assertSame(TemplateHtml::toEditor($before), TemplateHtml::toEditor($after), $template->key);
            $this->assertSame([], $renderer->validate('x', $after), $template->key);
            $this->assertFalse(app(TemplateStandards::class)->differs($template->fresh() ?? $template), $template->key);
        }
    }

    public function test_links_alone_in_a_paragraph_become_buttons_in_the_colour_of_the_organisation(): void
    {
        $html = TemplateHtml::buttons('<p>Text with <a href="https://example.org/a">link</a>.</p><p><a href="https://example.org/b" style="x">Go</a></p>', '#ffdd00');
        $this->assertStringContainsString('<p>Text with <a href="https://example.org/a">link</a>.</p>', $html);
        $this->assertStringContainsString('<td align="center" bgcolor="#ffdd00"', $html); // a table cell: the classic Outlook draws no background on a link
        $this->assertStringContainsString('<span style="color:#000000;">Go</span>', $html);
        $this->assertSame('<p>Text with <a href="https://example.org/a">link</a>.</p><p><a href="https://example.org/b">Go</a></p>', TemplateHtml::toEditor($html), 'the editor sees the link again');
        $this->assertSame('#ffffff', TemplateHtml::textOn('#123456'));
    }

    public function test_html_source_is_saved_as_written_and_checked(): void
    {
        $this->login();
        $template = $this->template();
        $page = Livewire::test(EditMailTemplate::class, ['record' => $template->id]);
        $page->set('data.source', true);
        $this->assertStringContainsString('{{ links.login }}', (string) $page->get('data.html_source'));
        $page->set('data.html_source', '<p style="color:red">{{ unknown.value }}</p>')->call('save')->assertHasFormErrors(['html_source']);
        $page->set('data.html_source', '<p style="color:red">{{ recipient.full_name }}</p>')->call('save')->assertHasNoFormErrors();
        $this->assertSame('<p style="color:red">{{ recipient.full_name }}</p>', $this->html($template));
    }

    public function test_versions_can_be_restored_including_the_first(): void
    {
        $this->login();
        $template = $this->template();
        $original = $this->html($template);
        $template->keepFirstVersion();
        $template->update(['html' => '<p>New</p>']);
        $template->newVersion();
        $first = $template->versions()->reorder('version')->firstOrFail();
        Livewire::test(EditMailTemplate::class, ['record' => $template->id])->callAction('versions', ['version' => $first->id])->assertHasNoActionErrors();
        $this->assertSame($original, $this->html($template));
        $this->assertSame(3, $template->fresh()?->version);
    }

    public function test_the_standard_text_is_shown_as_a_mail_and_only_taken_over_on_request(): void
    {
        $this->login();
        $standards = app(TemplateStandards::class);
        $template = $this->template();
        $this->assertFalse($standards->differs($template));
        Livewire::test(ListMailTemplates::class)->assertTableActionHidden('standard', $template);

        $template->update(['html' => '<p>{{ recipient.full_name }}</p><p>Our own text.</p>']);
        $this->assertTrue($standards->differs($template));
        app(Defaults::class)->install('en');
        $this->assertStringContainsString('Our own text', $this->html($template), 'an update never changes the own text');

        // A normal preview with example data, no lines of HTML.
        $preview = $standards->preview($template);
        $this->assertNotNull($preview);
        $this->assertStringContainsString('<iframe sandbox=""', (string) $preview['frame']);
        $this->assertStringNotContainsString('{{', $preview['subject']);
        $modal = view('filament.mail-standard', ['preview' => $preview])->render();
        $this->assertStringContainsString('The shipped text with example data', $modal);
        $this->assertStringNotContainsString('Our own text', $modal);
        Livewire::test(ListMailTemplates::class)->assertSee('View standard text');
        Livewire::test(ListMailTemplates::class)->callTableAction('standard', $template)->assertHasNoTableActionErrors();
        $this->assertFalse($standards->differs($template->fresh() ?? $template));
        $this->assertTrue($template->versions()->exists(), 'the own text can be restored');
        $this->assertFalse(Schema::hasColumn('mail_templates', 'text'), 'the plain text part is always made from the HTML');
    }

    public function test_preview_with_a_real_person_shows_no_personal_links_and_runs_no_scripts(): void
    {
        $this->login();
        $person = Person::factory()->create(['first_name' => 'Robin', 'last_name' => 'Example']);
        $person->contactPoints()->create(['type' => 'email', 'value' => 'robin@example.org']);
        self::loginAddress($person->id, 'robin@example.org');
        $template = $this->template();
        $template->update(['html' => '<p>{{ recipient.full_name }}</p><script>alert(1)</script><p><a href="{{ links.login }}">x</a></p>']);
        $html = Livewire::test(PreviewMailTemplate::class, ['record' => $template->id])->assertOk()->assertSee('Example, Robin')->assertSee('data-preview-person', false)->set('person', $person->id)->assertSee('Robin Example')->html();
        $this->assertStringContainsString('sandbox=""', $html);
        $this->assertStringNotContainsString('<script>alert(1)', $html);
        $this->assertStringNotContainsString('made-when-sending', $html);
        $this->assertStringNotContainsString('signature=', $html);
    }

    public function test_test_mail_goes_only_to_oneself(): void
    {
        $user = $this->login();
        $template = $this->template();
        Livewire::test(PreviewMailTemplate::class, ['record' => $template->id])->call('test')->assertOk();
        $mail = OutgoingMail::query()->sole();
        $this->assertSame($user->loginEmail(), $mail->to_address);
        $this->assertStringStartsWith('[TEST]', $mail->subject);

        $this->login('auditor');
        $this->get('/admin/mail-templates/'.$template->id.'/preview')->assertForbidden();
    }

    public function test_layout_has_footer_and_colour(): void
    {
        Settings::set('mail_color', '#0055aa');
        Settings::set('organisation_footer', "Example Camp\n<b>Street 1</b>");
        $html = app(Composer::class)->layout('S', '<p><a href="https://example.org">Go</a></p>', 'en', null);
        $this->assertStringContainsString('background-color:#0055aa', $html);
        $this->assertStringContainsString('&lt;b&gt;Street 1&lt;/b&gt;', $html);
        Settings::set('mail_color', 'red;} body{display:none');
        $this->assertSame('#187f22', Composer::colour());
    }

    /** WCAG 2.2 AA: the standard colour of the buttons has a contrast of at least 4.5:1 with their white text. */
    public function test_the_standard_colour_of_the_buttons_is_readable(): void
    {
        $this->assertGreaterThanOrEqual(4.5, self::contrast(Composer::COLOUR, '#ffffff'));
        $this->assertSame(Composer::COLOUR, Composer::colour());
        $html = app(Composer::class)->layout('S', '<p><a href="https://example.org">Go</a></p>', 'en', null);
        $this->assertStringContainsString('background-color:'.Composer::COLOUR, $html);
    }

    /** The contrast ratio of two colours as WCAG 2.2 defines it. */
    private static function contrast(string $a, string $b): float
    {
        $luminance = function (string $hex): float {
            $sum = 0.0;
            foreach ([[0, 0.2126], [2, 0.7152], [4, 0.0722]] as [$at, $weight]) {
                $c = hexdec(substr(ltrim($hex, '#'), $at, 2)) / 255;
                $sum += $weight * ($c <= 0.04045 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4);
            }

            return $sum;
        };
        [$light, $dark] = [max($luminance($a), $luminance($b)), min($luminance($a), $luminance($b))];

        return ($light + 0.05) / ($dark + 0.05);
    }

    public function test_the_list_of_people_for_the_preview_is_narrowed_by_typing(): void
    {
        $this->login();
        Person::factory()->create(['first_name' => 'Robin', 'last_name' => 'Example']);
        Person::factory()->create(['first_name' => 'Sam', 'last_name' => 'Other']);
        Livewire::test(PreviewMailTemplate::class, ['record' => $this->template()->id])->assertSee('Example, Robin')->assertSee('Other, Sam')
            ->set('search', 'Oth')->assertSee('Other, Sam')->assertDontSee('Example, Robin');
    }

    public function test_every_placeholder_of_the_insert_list_is_valid_and_has_a_name(): void
    {
        $renderer = app(TemplateRenderer::class);
        $all = array_merge(...array_values(TemplateCatalogue::placeholders()));
        $this->assertArrayHasKey('{{ recipient.full_name }}', $all);
        $this->assertArrayHasKey('{{ event.title }}', $all);
        $this->assertArrayHasKey('{{ children[0].first_name }}', $all);
        foreach ($all as $placeholder => $label) {
            $this->assertSame([], $renderer->validate('x', '<p>'.$placeholder.'</p>'), (string) $placeholder);
            $this->assertStringNotContainsString('mail.placeholders', $label, 'no text for '.$placeholder);
            $this->assertDoesNotMatchRegularExpression('/^[a-z_]+\.[a-z_]+( |$)/', $label, 'no name for '.$placeholder);
        }
        app()->setLocale('de');
        $this->assertContains('Titel – z. B. Sommerlager', array_merge(...array_values(TemplateCatalogue::placeholders())));
    }

    public function test_the_example_data_are_in_the_language_of_the_page(): void
    {
        $seen = fn (): array => array_map(fn (string $path): mixed => data_get(Placeholders::sample(), $path), ['recipient.full_name', 'children.0.full_name', 'event.title', 'event.starts_at', 'registration.status', 'registration.offer_until']);
        $this->assertSame(['Alex Example', 'Kim Example', 'Summer camp', '15 August 2027', 'Waitlist', '20 March 2027, 23:59'], $seen());
        app()->setLocale('de');
        $this->assertSame(['Alex Muster', 'Kim Muster', 'Sommerlager', '15.08.2027', 'Warteliste', '20.03.2027 23:59'], $seen());
    }

    public function test_conditions_are_built_from_lists_and_always_valid(): void
    {
        $renderer = app(TemplateRenderer::class);
        foreach (array_keys(array_merge(...array_values(TemplateCatalogue::fields()))) as $field) {
            foreach (TemplateCatalogue::OPERATORS as $operator) {
                $condition = TemplateCatalogue::condition($field, $operator, "O'Brien \"x\" \\", 'Yes {{ recipient.full_name }}', 'No');
                $this->assertSame([], $renderer->validate('x', '<p>'.$condition.'</p>'), $condition);
            }
        }
        $this->assertSame('{% if event.location %}in {{ event.location }}{% endif %}', TemplateCatalogue::condition('event.location', 'filled', null, 'in {{ event.location }}'));
        $this->assertSame('{% if registration.waitlist_position > 3 %}far{% else %}near{% endif %}', TemplateCatalogue::condition('registration.waitlist_position', 'greater', '3', 'far', 'near'));
        $sample = ['children' => [['first_name' => 'Kim'], ['first_name' => 'Sam']]] + Placeholders::sample();
        $this->assertSame('<p>two</p>', $renderer->renderStrings('x', '<p>'.TemplateCatalogue::condition('children|length', 'equals', '2', 'two', 'other').'</p>', $sample)['html']);
        $this->expectException(MailException::class);
        TemplateCatalogue::condition('event.title %}{{ secret', 'filled', null, 'x');
    }

    public function test_mistakes_in_a_template_are_named_in_plain_words_and_block_saving(): void
    {
        $find = fn (string $html) => implode(' ', app(TemplateRenderer::class)->validate('x', $html));
        $this->assertStringContainsString('is not closed with }}', $find('<p>Hello {{ recipient.full_name </p>'));
        $this->assertStringContainsString('{% endif %} is missing', $find('<p>{% if event %}Camp</p>'));
        $this->assertStringContainsString('{% endif %} without a {% if %}', $find('<p>Camp{% endif %}</p>'));
        $this->assertStringContainsString('bracket ( has no matching )', $find('<p>{% if (event.title %}x{% endif %}</p>'));
        $this->assertStringContainsString('Unknown placeholder: unknown', $find('<p>{{ unknown }}</p>'));
        $this->assertStringContainsString('Unknown field "shoe_size"', $find('<p>{{ recipient.shoe_size }}</p>'));
        $this->assertStringContainsString('not available in templates', $find('<p>{% include "x" %}</p>'));
        $this->assertSame('', $find('<p>{{ "a (b" }} {% if event %}{% for child in children %}{{ child.first_name }}{% endfor %}{% else %}-{% endif %}</p>'));
        app()->setLocale('de');
        $this->assertStringContainsString('{% endif %} fehlt', $find('<p>{% if event %}Lager</p>'));
        app()->setLocale('en');

        $this->login();
        $template = $this->template();
        $before = $this->html($template);
        $page = Livewire::test(EditMailTemplate::class, ['record' => $template->id]);
        $page->set('data.subject', 'Camp {{ event.title')->call('save')->assertHasFormErrors(['subject'])->assertSee('is not closed with }}');
        $this->assertSame($before, $this->html($template), 'nothing is saved while there is a mistake');
        $page->assertSee('data-rich-editor-tool="insertPlaceholder"', false)->assertSee('data-rich-editor-tool="insertCondition"', false)->assertSee('Insert placeholder')->assertSee('Insert condition');
    }

    public function test_every_standard_template_has_its_fixed_group_and_fits_into_it(): void
    {
        $renderer = app(TemplateRenderer::class);
        foreach (MailTemplate::query()->where('is_standard', true)->get() as $template) {
            $this->assertSame(MailTemplate::STANDARD_GROUPS[$template->key] ?? null, $template->groupKey(), $template->key);
            $this->assertSame([], $renderer->validate($template->subject, $template->html, $template->groupKey()), $template->key);
            $template->update(['group' => 'general']);
            $this->assertSame(MailTemplate::STANDARD_GROUPS[$template->key], $template->fresh()?->groupKey(), 'the group of a standard template cannot be changed');
        }
        $this->assertSame(['general', 'newsletter', 'event', 'form', 'registration', 'invoice', 'membership'], MailTemplate::GROUPS);
    }

    public function test_a_group_offers_and_accepts_only_its_placeholders(): void
    {
        $keys = fn (?string $group) => array_keys(array_merge(...array_values(TemplateCatalogue::placeholders($group))));
        $this->assertContains('{{ invoice.number }}', $keys('invoice'));
        $this->assertContains('{{ event.title }}', $keys('invoice'));
        foreach (['general', 'event', 'registration', 'membership'] as $group) {
            $this->assertNotContains('{{ invoice.number }}', $keys($group), $group);
            $this->assertContains('{{ recipient.full_name }}', $keys($group));
            $this->assertContains('{{ children[0].first_name }}', $keys($group), 'children exist in every group');
        }
        $this->assertNotContains('{{ event.title }}', $keys('general'));
        $this->assertContains('{{ group.name }}', $keys('membership'));
        $this->assertContains('{{ registration.status }}', $keys('event'), 'a mailing to an event knows the registrations (N11)');
        $this->assertNotContains('{{ registration.status }}', $keys('form'));
        $this->assertArrayNotHasKey('invoice.number', array_merge(...array_values(TemplateCatalogue::fields('general'))));

        $renderer = app(TemplateRenderer::class);
        $this->assertSame([], $renderer->validate('x', '<p>{{ invoice.number }}</p>', 'invoice'));
        $error = implode(' ', $renderer->validate('x', '<p>Invoice {{ invoice.number }}</p>', 'general'));
        $this->assertStringContainsString('"Invoice" does not exist in templates of the group "General"', $error);
        $this->assertSame([], $renderer->validate('x', '<p>{% if event %}{{ event.title }}{% endif %}</p>', 'general'), 'asking whether something is there is harmless');
        $this->assertSame([], $renderer->validate('{{ event.title }}', '<p>{{ children[0].first_name }}</p>', 'event'));
        try {
            TemplateCatalogue::condition('invoice.overdue', 'filled', null, 'x', null, 'general');
            $this->fail('a condition about the invoice cannot be built for a general template');
        } catch (MailException) {
        }

        // In the editor: the group can be chosen for own templates, and saving checks against it.
        $this->login();
        $own = MailTemplate::query()->create(['key' => 'own_note', 'audience' => 'guardians', 'name' => 'Own note', 'is_standard' => false]);
        $own->setContent('Note', '<p>{{ recipient.full_name }}</p>');
        $this->assertSame('general', $own->refresh()->groupKey());
        $page = Livewire::test(EditMailTemplate::class, ['record' => $own->id])->assertFormFieldIsEnabled('group');
        $page->set('data.subject', 'Invoice {{ invoice.number }}')->call('save')->assertHasFormErrors(['subject'])->assertSee('does not exist in templates of the group');
        $page->set('data.group', 'invoice')->call('save')->assertHasNoFormErrors();
        $own->refresh();
        $this->assertSame(['invoice', 'Invoice {{ invoice.number }}'], [$own->groupKey(), $own->subject]);
        Livewire::test(EditMailTemplate::class, ['record' => $this->template('invoice')->id])->assertFormFieldIsDisabled('group')->assertSee('The group of a standard template is fixed.');
        Livewire::test(ListMailTemplates::class)->assertOk()->assertSee('Invoice and payment')->assertSee('Registration and waitlist');
    }

    public function test_mailings_offer_only_templates_they_can_fill(): void
    {
        $general = MailTemplate::forMailings(false)->pluck('key')->all();
        $this->assertContains('newsletter', $general);
        foreach (['invoice', 'registration_confirmation', 'event_information', 'group_place_offer', 'guardianship_ended'] as $key) {
            $this->assertNotContains($key, $general, $key);
        }
        $withEvent = MailTemplate::forMailings(true)->pluck('key')->all();
        $this->assertContains('event_information', $withEvent);
        $this->assertContains('newsletter', $withEvent);
        $this->assertNotContains('invoice', $withEvent);
        $this->assertNotContains('guardianship_ended', $withEvent, 'mails of the system are never a mailing');
    }
}
