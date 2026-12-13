<?php

namespace Tests\Feature\System;

use App\Filament\Resources\OutgoingMails\OutgoingMailResource;
use App\Filament\Resources\OutgoingMails\Pages\ListOutgoingMails;
use App\Models\OutgoingMail;
use App\Models\Person;
use App\Models\Role;
use App\Support\Install\Defaults;
use App\Support\Settings;
use Filament\Http\Middleware\AuthenticateSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * G19 (GUI review 12/2026): one term per thing, as the glossary B1–B8 in docs/development/guidelines.md says – in the menu, the
 * page titles, the dashboard and its links. A row of the dashboard is named like the menu entry it opens.
 */
class GlossaryTermsTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_german_terms_follow_the_glossary(): void
    {
        $de = fn (string $key, array $replace = []) => (string) __($key, $replace, 'de');
        // B1: "Finanzen" is the whole area; "Buchhaltung" only the part that can be switched on.
        $this->assertSame('Finanzen', $de('admin.areas.finance'));
        $this->assertSame('Finanzen', $de('api.grid.areas.finance'));
        $this->assertSame('Buchhaltung', $de('finance_nav.tabs.accounting_settings'));
        // B2: duplicate entries, also on the dashboard.
        $this->assertSame('Doppelte Einträge', $de('people.duplicates'));
        $this->assertSame('Mögliche doppelte Einträge', $de('dashboard.todo.duplicates'));
        // B3: payments with the tabs incoming and outgoing; "Bank" only for the kind of account.
        $this->assertSame(['Zahlungen', 'Eingänge', 'Ausgänge'], [$de('finance_nav.sections.bank'), $de('finance_nav.tabs.incoming'), $de('finance_nav.tabs.outgoing')]);
        $this->assertSame('Zahlungen zuordnen', $de('dashboard.todo.unmatched_payments'));
        // B4, B5: undeliverable addresses and submissions, named like their menu entries.
        $this->assertSame($de('admin.mail.bad_addresses'), $de('dashboard.todo.bad_addresses'));
        $this->assertSame('Mailprotokoll: unzustellbar (30 Tage)', $de('dashboard.todo.bounced'));
        $this->assertSame($de('public.submissions').' zu prüfen', $de('dashboard.todo.submissions'));
        // B6: the list of an event holds all registrations, also on the waiting list.
        $this->assertSame('Anmeldungen', $de('admin.event.participants'));
        // B7: "anzeigen", "… anlegen" and "Suchen" – also in the texts of Filament.
        $this->assertSame('R1 anzeigen', $de('filament-panels::resources/pages/view-record.title', ['label' => 'R1']));
        $this->assertSame('Person anlegen', $de('filament-panels::resources/pages/create-record.title', ['label' => 'Person']));
        $this->assertSame('Person anlegen', $de('filament-actions::create.single.label', ['label' => 'Person']));
        $this->assertSame('Anlegen', $de('filament-panels::resources/pages/create-record.form.actions.create.label'));
        $this->assertSame('Anlegen', $de('filament-forms::components.select.actions.create_option.label'));
        $this->assertSame('Anzeigen', $de('filament-actions::view.single.label'));
        $this->assertSame(['Suchen', 'Suchen'], [$de('filament-tables::table.fields.search.placeholder'), $de('filament-panels::global-search.field.placeholder')]);
        // Only the replaced texts: the rest of Filament's German files stays.
        $this->assertSame('Abbrechen', $de('filament-panels::resources/pages/create-record.form.actions.cancel.label'));
        $this->assertSame('Schließen', $de('filament-actions::view.single.modal.actions.close.label'));
        // Menu paths in texts name the area, not the part.
        foreach (['accounting', 'chart', 'calendar', 'install'] as $file) {
            foreach (['de' => 'Buchhaltung →', 'en' => 'Accounting →'] as $locale => $old) {
                $this->assertStringNotContainsString($old, (string) json_encode(require lang_path($locale.'/'.$file.'.php'), JSON_UNESCAPED_UNICODE), $locale.'/'.$file);
            }
        }
    }

    public function test_the_english_terms_mirror_the_glossary(): void
    {
        $en = fn (string $key) => (string) __($key, [], 'en');
        $this->assertSame(['Finance', 'Payments', 'Incoming', 'Outgoing'], [$en('admin.areas.finance'), $en('finance_nav.sections.bank'), $en('finance_nav.tabs.incoming'), $en('finance_nav.tabs.outgoing')]);
        $this->assertSame(['Duplicate entries', 'Possible duplicate entries'], [$en('people.duplicates'), $en('dashboard.todo.duplicates')]);
        $this->assertSame(['Undeliverable addresses', 'Undeliverable addresses'], [$en('admin.mail.bad_addresses'), $en('dashboard.todo.bad_addresses')]);
        $this->assertSame(['Submissions to review', 'Assign payments', 'Registrations'], [$en('dashboard.todo.submissions'), $en('dashboard.todo.unmatched_payments'), $en('admin.event.participants')]);
    }

    public function test_the_dashboard_opens_the_mail_log_filtered_to_the_undeliverable_mails(): void
    {
        app(Defaults::class)->install('de');
        Settings::set('default_locale', 'de');
        $this->withoutMiddleware(AuthenticateSession::class);
        $admin = Person::factory()->create();
        $admin->roleAssignments()->create(['role_id' => Role::query()->where('key', 'administrator')->value('id')]);
        $admin = self::loginAddress($admin->id, 'admin@example.org');
        $old = OutgoingMail::query()->create(['to_address' => 'old@example.org', 'subject' => 'Old', 'html' => 'x', 'text' => 'x', 'status' => 'bounced']);
        $old->forceFill(['created_at' => now()->subDays(31)])->save();
        $bounced = OutgoingMail::query()->create(['to_address' => 'a@example.org', 'subject' => 'Bounced', 'html' => 'x', 'text' => 'x', 'status' => 'bounced']);
        $failed = OutgoingMail::query()->create(['to_address' => 'b@example.org', 'subject' => 'Failed', 'html' => 'x', 'text' => 'x', 'status' => 'failed']);
        $sent = OutgoingMail::query()->create(['to_address' => 'c@example.org', 'subject' => 'Sent', 'html' => 'x', 'text' => 'x', 'status' => 'sent']);

        app()->setLocale('de');
        $page = $this->actingAs($admin)->withSession(['two_factor_passed' => true])->get('/admin')->assertOk();
        $page->assertSee('Mailprotokoll: unzustellbar (30 Tage)')->assertSee('Mögliche doppelte Einträge')->assertSee('Einsendungen zu prüfen')
            ->assertSee('Unzustellbare Adressen')->assertDontSee('Dubletten');
        $link = OutgoingMailResource::getUrl('index', ['filters' => ['undeliverable' => ['isActive' => true]]]);
        $this->assertStringContainsString('/admin/outgoing-mails?filters%5Bundeliverable%5D%5BisActive%5D=1', $link);
        $page->assertSee(e($link), false);

        // The filter of the link shows what the row counts: undeliverable in the last 30 days.
        Livewire::test(ListOutgoingMails::class)->filterTable('undeliverable')
            ->assertCanSeeTableRecords([$bounced, $failed])->assertCanNotSeeTableRecords([$old, $sent]);
    }
}
