<?php

namespace Tests\Feature\Portal;

use App\Models\Form;
use App\Models\FormResponse;
use App\Models\Person;
use App\Support\Input\FieldTexts;
use App\Support\Install\Defaults;
use App\Support\People\Guardianships;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Tests\TestCase;

/** The fields of the portal, the public forms, the login and the installer are checked when they are left (resources/js/field-check.js), and again by the server. */
class PageFieldChecksTest extends TestCase
{
    use RefreshDatabase;

    /** Pages of the administration built with Blade: their forms have scripts of their own or nothing that is typed in a form of its own. */
    private const array OWN_FORMS = ['filament/', 'livewire/', 'layouts/plain.blade.php', 'components/'];

    /** Every page with a form gets the script from its layout, and every field says by its type or attributes what belongs into it. */
    public function test_every_form_of_a_page_is_checked_when_a_field_is_left(): void
    {
        $this->get('/login')->assertOk()->assertSeeHtml('id="kasmin-field-texts"')->assertSeeHtml(e((string) json_encode(FieldTexts::forPages(), JSON_UNESCAPED_UNICODE)));
        $kinds = ['email' => 'type="email"', 'phone' => 'type="tel"', 'mobile' => 'type="tel"', 'iban' => 'data-check="iban"', 'postal_code' => 'pattern=', 'public_url' => 'type="url"', 'amount' => 'type="number"', 'smtp_port' => 'pattern=', 'smtp_host' => 'pattern='];
        $this->assertStringContainsString('script="resources/js/field-check.js"', (string) file_get_contents(resource_path('views/layouts/plain.blade.php')));
        $wrong = [];
        $fields = 0;
        foreach (File::allFiles(resource_path('views')) as $file) {
            $name = str_replace('\\', '/', $file->getRelativePathname());
            $html = $file->getContents();
            if (str_starts_with($name, 'filament/') || str_starts_with($name, 'livewire/') || preg_match_all('/<(?:input|x-install\.field)\b(?:\{\{.*?\}\}|[^>]|(?<=[-=])>)*>/s', $html, $inputs) < 1) {
                continue;
            }
            foreach ($inputs[0] as $input) {
                $fields++;
                foreach ($kinds as $kind => $needs) {
                    if (preg_match('/\bname="[^"]*\b'.$kind.'\b[\]\']*[^"\w]*"|\bname="\{\{ \$name\(\$i, \''.$kind.'\'\) \}\}"/', $input) === 1 && ! str_contains($input, $needs)) {
                        $wrong[] = $name.': '.$kind.' without '.$needs;
                    }
                }
                if (str_contains($input, 'pattern=') && ! str_contains($input, 'data-message=')) {
                    $wrong[] = $name.': a pattern without data-message';
                }
            }
            if (str_contains($html, '<form') && ! str_contains($html, "@extends('layouts.plain')") && ! $this->isPart($name)) {
                $wrong[] = $name.': a form outside of layouts.plain';
            }
        }
        $this->assertGreaterThan(30, $fields);
        $this->assertSame([], $wrong);
    }

    /** A part of a page: another view with the layout, or a part of such a one, includes it. */
    private function isPart(string $name): bool
    {
        if (Str::startsWith($name, self::OWN_FORMS)) {
            return true;
        }
        $view = str_replace('/', '.', Str::before($name, '.blade.php'));

        return collect(File::allFiles(resource_path('views')))->contains(fn ($file): bool => str_contains($file->getContents(), "@include('{$view}'"));
    }

    public function test_an_emergency_contact_needs_a_telephone_number_that_can_be_one(): void
    {
        [$guardian, $child] = $this->family();
        $guardian->emergencyContacts()->create(['name' => 'Oma', 'phone' => '0664 1 (abends)', 'email' => 'oma@intranet', 'sort' => 1]);
        $this->actingAs($guardian);
        $row = fn (string $phone, string $name = 'Oma', string $email = 'oma@intranet'): array => ['name' => $name, 'phone' => $phone, 'email' => $email];

        $this->from('/portal/emergency-contacts')->post('/portal/emergency-contacts', ['contacts' => [$row('0664 1 (abends)'), $row('ruf mich an', 'Opa', 'opa@x')]])
            ->assertSessionHasErrors(['contacts.1.phone' => __('check.phone'), 'contacts.1.email' => __('public.email_invalid')])->assertSessionDoesntHaveErrors(['contacts.0.phone', 'contacts.0.email']);
        // The message stands at its field, with what was typed.
        $page = $this->from('/portal/emergency-contacts')->followingRedirects()->post('/portal/emergency-contacts', ['contacts' => [$row('0664 1 (abends)'), $row('ruf mich an', 'Opa', '')]])->assertSee('ruf mich an')->assertSee(__('check.phone'));
        $this->assertMatchesRegularExpression('/id="contacts_1_phone"[^>]*aria-describedby="contacts_1_phone-error"\s+aria-invalid="true"/', (string) $page->getContent());

        $this->followRedirects = false;
        // A number from before the rule stays, and everything else can be changed.
        $this->post('/portal/emergency-contacts', ['contacts' => [$row('0664 1 (abends)', 'Großmutter'), $row('+43 664 2', 'Opa', '')], 'children' => [$child->public_id => [$row('0664 1 (abends)')]]])
            ->assertSessionHasErrors(['children.'.$child->public_id.'.0.phone']);
        $this->post('/portal/emergency-contacts', ['contacts' => [$row('0664 1 (abends)', 'Großmutter'), $row('+43 664 2', 'Opa', '')]])->assertRedirect('/portal');
        $this->assertSame(['Großmutter' => '0664 1 (abends)', 'Opa' => '+43 664 2'], $guardian->emergencyContacts()->orderBy('sort')->pluck('phone', 'name')->all());
    }

    public function test_the_questions_of_a_form_take_telephone_numbers_and_addresses_and_leave_old_answers_alone(): void
    {
        [$guardian, $child] = $this->family();
        $form = Form::query()->create(['key' => 'doctor', 'name' => 'Arzt', 'kind' => 'person', 'active' => true]);
        $form->fields()->create(['key' => 'phone', 'type' => 'phone', 'label' => 'Telefon', 'required' => true, 'sort' => 1]);
        $form->fields()->create(['key' => 'mail', 'type' => 'email', 'label' => 'E-Mail', 'sort' => 2]);
        $url = "/portal/children/{$child->public_id}/forms/{$form->id}";
        $this->actingAs($guardian)->get($url)->assertOk()->assertSeeHtml('type="tel"');
        $this->from($url)->post($url, ['values' => ['phone' => 'Dr. Huber', 'mail' => 'huber@praxis']])->assertSessionHasErrors(['values.phone' => __('check.phone'), 'values.mail' => __('public.email_invalid')]);

        FormResponse::query()->create(['form_id' => $form->id, 'person_id' => $child->id, 'form_version' => 1, 'values' => ['phone' => '01 40160 Klappe 12'], 'changed_keys' => [], 'confirmed_at' => now()]);
        $this->post($url, ['values' => ['phone' => '01 40160 Klappe 12', 'mail' => 'huber@praxis.at']])->assertSessionHasNoErrors();
        $this->post($url, ['values' => ['phone' => '01 40160 Klappe 13']])->assertSessionHasErrors(['values.phone']);
    }

    /** @return array{0: Person, 1: Person} */
    private function family(): array
    {
        app(Defaults::class)->install('de');
        app()->setLocale('de');
        $guardian = Person::factory()->create(['birth_date' => '1985-01-01']);
        $child = Person::factory()->create(['birth_date' => now()->subYears(9)->toDateString()]);
        app(Guardianships::class)->add($child, $guardian, 'manual');

        return [self::loginAddress($guardian->id, 'eva@example.org'), $child];
    }
}
