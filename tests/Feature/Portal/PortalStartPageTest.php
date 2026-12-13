<?php

namespace Tests\Feature\Portal;

use App\Models\ApiToken;
use App\Models\Event;
use App\Models\Form;
use App\Models\Participation;
use App\Models\Person;
use App\Models\PublicForm;
use App\Models\Role;
use App\Support\Events\PublicForms;
use App\Support\Finance\Invoices;
use App\Support\Forms\Forms;
use App\Support\Install\Defaults;
use App\Support\People\Guardianships;
use App\Support\Settings;
use App\Support\System\SystemStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Session\Middleware\AuthenticateSession;
use Tests\TestCase;

/**
 * GUI review 12/2026 – the start page of the portal and what the public forms show of the organisation:
 * - G27: "Please do" with every missing form of each child, also the ones not asked for for events ("General information"); the
 *   card of a child says "Details →" and names its missing forms; the own page of an adult with children is named "Own
 *   registrations (adults)" and shown only when there is something on it;
 * - G33: the links and rows of the start page are 44 px high (min-h-11);
 * - G38: the invoice link says "(PDF)", the head shows the name of the organisation, the consent links the privacy policy, and
 *   the system status warns while its address is missing.
 */
class PortalStartPageTest extends TestCase
{
    use RefreshDatabase;

    private Person $guardian;

    private Person $child;

    protected function setUp(): void
    {
        parent::setUp();
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        $this->withoutMiddleware(AuthenticateSession::class);
        Settings::set('organisation_name', 'Hillside Scouts');
        $this->guardian = Person::factory()->create(['first_name' => 'Alex', 'last_name' => 'Ash', 'locale' => 'en', 'birth_date' => '1985-01-01']);
        $this->child = Person::factory()->create(['first_name' => 'Kim', 'last_name' => 'Ash', 'birth_date' => now()->subYears(10)->toDateString(), 'locale' => 'en']);
        app(Guardianships::class)->add($this->child, $this->guardian, 'test');
        $this->guardian = self::loginAddress($this->guardian->id, 'alex@example.org');
    }

    public function test_please_do_names_every_missing_form_and_the_card_of_the_child_shows_them(): void
    {
        $general = Form::query()->where('key', 'general_information')->firstOrFail();
        $this->assertFalse($general->track_missing, 'asked for always, not only for an event');

        $page = $this->actingAs($this->guardian)->get('/portal')->assertOk();
        // At the top: "Please do", with the form of the child that is not asked for for an event – before, only its page said so.
        $page->assertSeeHtml('data-tasks')->assertSee('Please do')->assertSee('General information of Kim is missing or has to be confirmed');
        // The card: a link that says so, with the missing form.
        $page->assertSee('Details →')->assertSeeHtml('data-child-form')->assertSeeHtml('General information: <strong>Still missing</strong>');

        app(Forms::class)->save($general->load('fields'), $this->child, ['tshirt_size' => '140'], $this->guardian);
        $page = $this->get('/portal')->assertOk();
        $page->assertDontSee('General information of Kim')->assertDontSeeHtml('data-child-form');
    }

    public function test_the_own_page_of_an_adult_with_children_is_named_and_shown_only_when_it_has_something(): void
    {
        // The forms of the installation are for children here: the adult has no own forms, registrations or open events.
        Form::query()->update(['applies_to' => 'children']);
        $this->actingAs($this->guardian)->get('/portal')->assertOk()->assertDontSeeHtml('data-own-registrations')->assertDontSee('My registrations');

        $event = Event::query()->create(['title' => 'Helpers weekend', 'starts_at' => now()->addMonth(), 'ends_at' => now()->addMonth()->addDays(2), 'status' => 'open']);
        $event->roles()->create(['role_key' => 'helper', 'registered_by' => 'self']);
        $this->get('/portal')->assertOk()->assertSeeHtml('data-own-registrations')->assertSee('Own registrations (adults)');

        $event->update(['status' => 'closed']);
        Participation::query()->create(['event_id' => $event->id, 'person_id' => $this->guardian->id, 'role_key' => 'helper', 'status' => 'registered', 'registered_at' => now()]);
        $this->get('/portal')->assertOk()->assertSee('Own registrations (adults)');

        // Without children the page keeps its name and is always there.
        $adult = self::loginAddress(Person::factory()->create(['first_name' => 'Sam', 'last_name' => 'Birch', 'birth_date' => '1980-01-01'])->id, 'sam@example.org');
        $this->actingAs($adult)->get('/portal')->assertOk()->assertSee('My registrations')->assertDontSee('Own registrations (adults)');
    }

    public function test_links_are_tall_enough_to_tap_and_the_invoice_says_it_is_a_pdf(): void
    {
        $invoice = app(Invoices::class)->issue(app(Invoices::class)->single($this->guardian, [['description' => 'Camp', 'amount_cents' => 5000]]));
        $invoice->lines()->update(['person_id' => $this->child->id]);
        $page = $this->actingAs($this->guardian)->get('/portal')->assertOk();
        $page->assertSee('Invoice '.$invoice->number.' (PDF)')->assertSeeHtml('data-invoice-pdf');
        $this->assertMatchesRegularExpression('/<a class="inline-flex min-h-11 items-center underline" href="[^"]*\/portal\/profile"/', (string) $page->getContent());
        $this->get(route('portal.child', $this->child->public_id))->assertOk()->assertSee('Invoice '.$invoice->number.' (PDF)');
        // The organisation in the head of the page, next to the logo.
        $page->assertSeeHtml('data-organisation-name>Hillside Scouts</p>');
    }

    public function test_the_consent_links_the_privacy_policy_and_the_system_status_warns_without_it(): void
    {
        $signup = PublicForm::query()->where('kind', 'signup')->sole();
        $signup->update(['active' => true]);
        $status = fn (): mixed => data_get(collect(app(SystemStatus::class)->checks())->firstWhere('key', 'privacy_policy'), 'status');
        $this->assertSame('warning', $status());
        $this->get('/f/'.$signup->slug)->assertOk()->assertSee('I have read the privacy policy and agree')->assertDontSeeHtml('data-privacy-policy');

        Settings::set('privacy_policy_url', 'https://www.example.org/privacy');
        $this->assertSame('ok', $status());
        $this->get('/f/'.$signup->slug)->assertOk()->assertSeeHtml('I have read the <a href="https://www.example.org/privacy" target="_blank" rel="noopener" class="font-medium underline" data-privacy-policy>privacy policy</a> and agree')
            ->assertSeeHtml('data-organisation-name>Hillside Scouts</p>');
    }

    public function test_only_a_web_address_becomes_the_link_of_the_privacy_policy(): void
    {
        foreach (['javascript:alert(1)', 'data:text/html,x', 'ftp://example.org/p'] as $url) {
            Settings::set('privacy_policy_url', $url);
            $this->assertNull(PublicForms::privacyConsentHtml(), $url);
        }
        Settings::set('privacy_policy_url', 'HTTPS://www.example.org/p?a=1&b="2"');
        $this->assertStringContainsString('href="HTTPS://www.example.org/p?a=1&amp;b=&quot;2&quot;"', (string) PublicForms::privacyConsentHtml());
    }

    public function test_the_address_of_the_privacy_policy_is_a_setting_of_rest(): void
    {
        $admin = Person::factory()->create(['birth_date' => '1980-01-01']);
        $admin->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $token = ApiToken::issue(self::loginAddress($admin->id, 'admin@example.org'), 'test', ['settings:write'])['plain'];
        $this->withToken($token)->getJson('/api/v1/settings')->assertOk()->assertJsonPath('data.privacy_policy_url', '');
        $this->withToken($token)->patchJson('/api/v1/settings', ['privacy_policy_url' => 'no address'])->assertJsonValidationErrors('privacy_policy_url');
        $this->withToken($token)->patchJson('/api/v1/settings', ['privacy_policy_url' => 'https://www.example.org/privacy'])->assertOk()
            ->assertJsonPath('data.privacy_policy_url', 'https://www.example.org/privacy');
        $this->assertSame('ok', collect(app(SystemStatus::class)->checks())->firstWhere('key', 'privacy_policy')['status'] ?? null);
    }
}
