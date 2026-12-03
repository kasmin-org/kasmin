<?php

namespace Tests\Feature\Portal;

use App\Models\Person;
use App\Support\Install\Defaults;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Every portal page shows a small link to its page of the portal handbook (docs/portal), like the admin pages. */
class PortalHelpLinkTest extends TestCase
{
    use RefreshDatabase;

    public function test_portal_pages_link_to_their_page_of_the_handbook(): void
    {
        app()->setLocale('en');
        app(Defaults::class)->install('en');
        config(['kasmin.version' => '0.50.0']);
        $person = self::loginAddress(Person::factory()->create(['first_name' => 'Alex', 'last_name' => 'Example', 'locale' => 'en', 'birth_date' => '1990-01-01']), 'alex@example.org');

        $this->actingAs($person)->get('/portal')->assertOk()->assertSeeHtml('data-help-link')->assertSeeHtml('https://www.kasmin.org/docs/0.50.0/portal/overview/')->assertSee('Help for this page');
        $this->actingAs($person)->get('/portal/profile')->assertOk()->assertSeeHtml('https://www.kasmin.org/docs/0.50.0/portal/my-data/');
        $this->actingAs($person)->get('/portal/emergency-contacts')->assertOk()->assertSeeHtml('https://www.kasmin.org/docs/0.50.0/portal/emergency-contacts/');
    }

    public function test_pages_outside_the_portal_have_no_help_link(): void
    {
        $this->get('/login')->assertOk()->assertDontSeeHtml('data-help-link');
    }
}
