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
        $form = Form::query()->where('key', 'safety_sheet')->firstOrFail();
        $name = $form->label();
        $subject = MailTemplate::query()->where('key', 'invoice')->firstOrFail()->content()?->subject;
        $this->assertSame(1, MailTemplate::query()->where('key', 'invoice')->firstOrFail()->contents()->count(), 'a template has one text');

        Settings::set('default_locale', 'de');
        Language::apply();
        $this->assertSame('de', app()->getLocale());
        $this->assertSame($name, $form->fresh()?->label(), 'what was entered is not translated');
        $this->assertSame($subject, MailTemplate::query()->where('key', 'invoice')->firstOrFail()->content()?->subject);
    }

    public function test_the_standard_content_is_written_in_the_language_of_the_installation(): void
    {
        app(Defaults::class)->install('de');
        $sheet = Form::query()->where('key', 'safety_sheet')->firstOrFail();
        $this->assertSame('Sicherheitsblatt', DB::table('forms')->where('id', $sheet->id)->value('name'), 'a plain text');
        $diet = $sheet->fields()->where('key', 'diet')->firstOrFail();
        $this->assertSame(['Ernährung', 'Für die Küche.', 'Vegetarisch'], [$diet->label, $diet->help, $diet->choices()['vegetarian'] ?? null]);
        $this->assertSame('Anzahlungsrechnungen', DB::table('automations')->where('key', 'deposit_invoices')->value('name'));
        $this->assertSame('Vorstand', DB::table('roles')->where('key', 'board')->value('name'));
        $invoice = MailTemplate::query()->where('key', 'invoice')->firstOrFail();
        $this->assertSame(['Rechnung', 'de', 1], [$invoice->name, $invoice->content()?->locale, $invoice->contents()->count()]);
        $this->assertStringStartsWith('Rechnung ', (string) $invoice->content()?->subject);
    }

    public function test_time_zone_of_the_settings_is_applied(): void
    {
        Settings::set('timezone', 'Europe/Vienna');
        RuntimeSettings::apply();
        // Package 11: PHP and the database stay in UTC; the setting is the zone in which times are shown and entered.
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
