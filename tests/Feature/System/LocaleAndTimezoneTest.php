<?php

namespace Tests\Feature\System;

use App\Models\Form;
use App\Models\MailTemplate;
use App\Models\Person;
use App\Support\Install\Defaults;
use App\Support\Language;
use App\Support\LocalTime;
use App\Support\RuntimeSettings;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class LocaleAndTimezoneTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        date_default_timezone_set('UTC');
        parent::tearDown();
    }

    private function user(): Person
    {
        app(Defaults::class)->install('en');
        $person = Person::factory()->create();

        return self::loginAddress($person->id, 'x@example.org');
    }

    public function test_the_installation_has_one_language_for_everybody(): void
    {
        $user = $this->user();
        Settings::set('default_locale', 'en');
        $this->get('/login', ['Accept-Language' => 'de-AT,de;q=0.9'])->assertSeeHtml('<html lang="en"');
        $this->actingAs($user)->get('/portal')->assertOk()->assertSeeHtml('lang="en"');

        Settings::set('default_locale', 'de');
        $this->get('/portal')->assertOk()->assertSeeHtml('lang="de"');
    }

    public function test_nobody_can_switch_the_language_for_themselves(): void
    {
        $user = $this->user();
        Settings::set('default_locale', 'de');
        $this->get('/login')->assertOk()->assertDontSee('English')->assertDontSeeHtml('name="locale"');
        $this->post('/language', ['locale' => 'en'])->assertNotFound();
        $this->actingAs($user)->withSession(['locale' => 'en'])->get('/portal')->assertSeeHtml('lang="de"')->assertDontSeeHtml('name="locale"');
        $this->openSignUp();
        $this->followingRedirects()->get('/f/sign-up')->assertOk()->assertDontSeeHtml('name="locale"');
    }

    public function test_only_administrators_change_the_language_and_entered_texts_stay(): void
    {
        $this->user();
        $form = Form::query()->where('key', 'health_form')->firstOrFail();
        $name = $form->label();
        $subject = MailTemplate::query()->where('key', 'invoice')->firstOrFail()->subject;

        Settings::set('default_locale', 'de');
        Language::apply();
        $this->assertSame('de', app()->getLocale());
        $this->assertSame($name, $form->fresh()?->label(), 'what was entered is not translated');
        $this->assertSame($subject, MailTemplate::query()->where('key', 'invoice')->firstOrFail()->subject);
    }

    public function test_the_standard_content_is_written_in_the_language_of_the_installation(): void
    {
        app(Defaults::class)->install('de');
        $healthForm = Form::query()->where('key', 'health_form')->firstOrFail();
        $this->assertSame('Gesundheitsbogen', DB::table('forms')->where('id', $healthForm->id)->value('name'), 'a plain text');
        $diet = $healthForm->fields()->where('key', 'diet')->firstOrFail();
        $this->assertSame(['Ernährung', 'Für die Küche.', 'Vegetarisch'], [$diet->label, $diet->help, $diet->choices->get(1)?->label]);
        $this->assertSame('Freie Plätze der Warteliste anbieten', DB::table('automations')->where('key', 'waitlist_offers')->value('name'));
        $this->assertSame('Vorstand', DB::table('roles')->where('key', 'board')->value('name'));
        $invoice = MailTemplate::query()->where('key', 'invoice')->firstOrFail();
        $this->assertSame(['Rechnung', 'de'], [$invoice->name, $invoice->locale]);
        $this->assertStringStartsWith('Rechnung ', $invoice->subject);
    }

    public function test_time_zone_of_the_settings_is_applied(): void
    {
        Settings::set('timezone', 'Europe/Vienna');
        RuntimeSettings::apply();
        // PHP and the database stay in UTC; the setting is the zone in which times are shown and entered.
        $this->assertSame('UTC', now()->getTimezone()->getName());
        $this->assertSame('UTC', date_default_timezone_get());
        $this->assertSame('Europe/Vienna', LocalTime::timezone());
        $this->assertSame('Europe/Vienna', LocalTime::now()->getTimezone()->getName());
        $this->assertSame('Europe/Vienna', config('app.schedule_timezone'), 'daily times of the scheduler are local');
        Settings::set('timezone', 'Nowhere/Invalid');
        RuntimeSettings::apply();
        $this->assertSame('Europe/Vienna', LocalTime::timezone(), 'an invalid value changes nothing');
        Settings::set('timezone', null);
        RuntimeSettings::apply();
        $this->assertSame('UTC', LocalTime::timezone());
    }
}
