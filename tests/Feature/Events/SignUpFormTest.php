<?php

namespace Tests\Feature\Events;

use App\Mail\ConfirmSignUpMail;
use App\Models\Group;
use App\Models\Person;
use App\Models\PublicForm;
use App\Models\SignUp;
use App\Models\SystemNotification;
use App\Support\Install\Defaults;
use App\Support\People\Guardianships;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** Signing up only through a public form of the kind "signup", switched off by default (B16). */
class SignUpFormTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_installation_has_a_sign_up_form_switched_off_in_its_language(): void
    {
        app(Defaults::class)->install('de');
        $form = PublicForm::query()->where('kind', 'signup')->sole();
        $this->assertFalse($form->active);
        $this->assertSame('registrierung', $form->slug);
        $this->assertSame('Als erziehungsberechtigte Person registrieren', $form->title); // no "family account" (P41)

        // Switched off: no button on the start page, the old address says it is not possible, posting does nothing.
        Mail::fake();
        $this->get('/')->assertOk()->assertDontSee('/f/registrierung');
        $this->get('/register')->assertOk()->assertSee(__('public.no_signup_title'));
        $this->get('/f/registrierung')->assertNotFound();
        $this->post('/register', ['first_name' => 'A', 'last_name' => 'B', 'email' => 'a@example.org', 'privacy' => '1', 'age_confirmed' => '1'])->assertOk();
        $this->assertSame(0, SignUp::query()->count());
        Mail::assertNothingSent();
    }

    public function test_switched_on_the_form_is_the_sign_up_and_puts_the_person_into_its_group(): void
    {
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        Mail::fake();
        $group = Group::query()->create(['name' => 'New families', 'kind' => 'manual']);
        $form = $this->openSignUp();
        $form->update(['group_id' => $group->id, 'intro' => 'Welcome!']);

        $this->get('/')->assertSeeHtml('href="'.$form->url().'"');
        $this->get('/register')->assertRedirect($form->url());
        $this->get($form->url())->assertOk()->assertSee('Welcome!')->assertSeeHtml('name="privacy"');

        $this->post($form->url(), ['first_name' => 'Robin', 'last_name' => 'Example', 'email' => 'robin@example.org', 'privacy' => '1', 'age_confirmed' => '1'])->assertRedirect('/login/code');
        $token = '';
        Mail::assertSent(ConfirmSignUpMail::class, function (ConfirmSignUpMail $mail) use (&$token) {
            $token = (string) preg_replace('#.*/register/confirm/#', '', $mail->url);

            return true;
        });
        $this->post('/register/confirm/'.$token)->assertRedirect();
        $person = Person::query()->where('first_name', 'Robin')->sole();
        $this->assertTrue($person->groups()->whereKey($group->id)->exists());
    }

    public function test_the_form_follows_the_language_of_the_configuration_and_an_unchanged_english_one_is_translated(): void
    {
        app(Defaults::class)->install('en');
        DB::table('system_meta')->where('key', 'default_locale')->delete();
        config(['app.locale' => 'de']);
        self::oldLogins(); // an installation in use, as the migration of the time knew it
        $b16 = require database_path('migrations/2026_12_26_000000_sign_up_only_through_a_public_form.php');
        $fix = require database_path('migrations/2026_12_29_000000_sign_up_form_in_the_language_of_the_installation.php');

        // An update from 0.30: the form is made in the language of the configuration.
        PublicForm::query()->where('kind', 'signup')->delete();
        $b16->up();
        $this->assertSame(['registrierung', 'Familienkonto anlegen'], [PublicForm::query()->where('kind', 'signup')->sole()->slug, PublicForm::query()->where('kind', 'signup')->sole()->title]);

        // Made in English by 0.31.0 and never touched: translated. Changed by someone: left alone.
        PublicForm::query()->where('kind', 'signup')->delete();
        $at = now()->subDay();
        DB::table('public_forms')->insert(['slug' => 'sign-up', 'kind' => 'signup', 'title' => json_encode('Create a family account'), 'active' => false, 'needs_approval' => false, 'ask_newsletter' => true, 'on_start_page' => false, 'created_at' => $at, 'updated_at' => $at]);
        $fix->up();
        $form = PublicForm::query()->where('kind', 'signup')->sole();
        $this->assertSame(['registrierung', 'Familienkonto anlegen'], [$form->slug, $form->title]);
        $form->update(['slug' => 'sign-up', 'title' => 'Create a family account']);
        $fix->up();
        $this->assertSame('sign-up', $form->refresh()->slug);
    }

    /** P41: a sign-up form with the title it was installed with no longer speaks of a "family account"; a chosen title stays. */
    public function test_the_update_renames_the_untouched_family_account_title(): void
    {
        app(Defaults::class)->install('en');
        $form = PublicForm::query()->where('kind', 'signup')->sole();
        $other = PublicForm::query()->create(['kind' => 'signup', 'slug' => 'join-us', 'title' => 'Join us', 'active' => false, 'needs_approval' => false, 'ask_newsletter' => false]);
        DB::table('public_forms')->where('id', $form->id)->update(['title' => json_encode('Familienkonto anlegen', JSON_UNESCAPED_UNICODE)]);
        $migration = require database_path('migrations/2028_01_30_000200_sign_up_form_without_family_account.php');
        if (! is_object($migration) || ! method_exists($migration, 'up')) {
            $this->fail('no migration');
        }
        $migration->up();
        $this->assertSame('Als erziehungsberechtigte Person registrieren', $form->refresh()->title);
        $this->assertSame('Join us', $other->refresh()->title);
        DB::table('public_forms')->where('id', $form->id)->update(['title' => json_encode('Create a family account')]);
        $migration->up();
        $this->assertSame('Sign up as a legal guardian', $form->refresh()->title);
    }

    public function test_switching_the_form_off_stops_pending_confirmations(): void
    {
        app(Defaults::class)->install('en');
        Mail::fake();
        $form = $this->openSignUp();
        $this->post($form->url(), ['first_name' => 'Robin', 'last_name' => 'Example', 'email' => 'robin@example.org', 'privacy' => '1', 'age_confirmed' => '1'])->assertRedirect('/login/code');
        $token = '';
        Mail::assertSent(ConfirmSignUpMail::class, function (ConfirmSignUpMail $mail) use (&$token) {
            $token = (string) preg_replace('#.*/register/confirm/#', '', $mail->url);

            return true;
        });
        $form->update(['active' => false]);
        $this->get('/register/confirm/'.$token)->assertOk()->assertSee(__('public.no_signup_title'));
        $this->post('/register/confirm/'.$token)->assertOk()->assertSee(__('public.no_signup_title'));
        $this->assertFalse(self::canLogIn('robin@example.org'));

        // Switched on again within the three days, the same link works.
        $form->update(['active' => true]);
        $this->post('/register/confirm/'.$token)->assertRedirect();
        $this->assertTrue(self::canLogIn('robin@example.org'));
    }

    public function test_in_the_portal_only_legal_guardians_of_children_or_an_open_sign_up_add_children(): void
    {
        app(Defaults::class)->install('en');
        // E.g. someone who confirmed a "stay informed" form: a login, but no children.
        $person = Person::factory()->create(['last_name' => 'Stranger', 'street' => 'Main Street 1', 'postal_code' => '1010', 'city' => 'Town', 'country' => 'AT']);
        $user = self::loginAddress($person->id, 'sam@example.org');
        $child = ['first_name' => 'Kim', 'last_name' => 'Stranger', 'birth_date' => now()->subYears(9)->toDateString(), 'gender' => 'female'];

        $this->actingAs($user)->get('/portal')->assertOk()->assertDontSee(route('portal.child.create'));
        $this->actingAs($user)->get('/portal/children/new')->assertRedirect('/portal');
        $this->actingAs($user)->post('/portal/children', $child)->assertForbidden();
        $this->assertSame(0, $person->wards()->count());

        // While signing up is open, adding a child is signing up: the child gets the address of who adds it, who pays.
        $this->openSignUp();
        $this->actingAs($user)->get('/portal')->assertSee(route('portal.child.create'));
        $this->actingAs($user)->post('/portal/children', $child)->assertRedirect();
        $kim = $person->wards()->sole();
        $this->assertSame('Kim', $kim->first_name);
        $this->assertSame($person->id, Guardianships::guardianOf($kim)?->id);
        $this->assertSame(['Main Street 1', '1010', 'Town', 'AT'], [$kim->street, $kim->postal_code, $kim->city, $kim->country]);

        // As a legal guardian of children, also when it is closed again.
        PublicForm::query()->where('kind', 'signup')->update(['active' => false]);
        $this->actingAs($user)->get('/portal/children/new')->assertOk();
    }

    public function test_a_closed_sign_up_form_shows_that_and_the_start_page_has_no_button(): void
    {
        app(Defaults::class)->install('en');
        $form = $this->openSignUp();
        $form->update(['closes_at' => now()->subDay()]);
        $this->get('/')->assertDontSee(__('start.register'));
        $this->get($form->url())->assertOk()->assertSee(__('public.closed'))->assertDontSeeHtml('name="privacy"');
        $this->post($form->url(), ['first_name' => 'A', 'last_name' => 'B', 'email' => 'a@example.org', 'privacy' => '1', 'age_confirmed' => '1'])->assertForbidden();
    }

    public function test_forms_marked_for_it_appear_on_the_start_page(): void
    {
        app(Defaults::class)->install('en');
        Settings::set('newsletter_enabled', '1'); // forms of the kind newsletter are open only with the newsletter on (R26)
        PublicForm::query()->create(['slug' => 'news', 'kind' => 'newsletter', 'title' => 'Stay informed', 'active' => true, 'on_start_page' => true]);
        PublicForm::query()->create(['slug' => 'hidden', 'kind' => 'newsletter', 'title' => 'Not listed', 'active' => true]);
        $this->get('/')->assertSee('Stay informed')->assertSee(url('/f/news'))->assertDontSee('Not listed');
    }

    public function test_the_update_tells_administrators_of_existing_installations(): void
    {
        PublicForm::query()->where('kind', 'signup')->delete();
        self::oldLogins(); // an installation in use, as the migration of the time knew it
        $migration = require database_path('migrations/2026_12_26_000000_sign_up_only_through_a_public_form.php');
        $migration->up();
        $this->assertFalse(PublicForm::query()->where('kind', 'signup')->sole()->active);
        $this->assertTrue(SystemNotification::query()->where('key', 'signup_form_off')->exists());
    }
}
