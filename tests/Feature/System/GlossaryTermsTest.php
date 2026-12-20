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
use Illuminate\Support\Facades\File;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * G19 (GUI review 12/2026): one term per thing, as the glossary B1–B9 in docs/development/guidelines.md says – in the menu, the
 * page titles, the dashboard and its links. A row of the dashboard is named like the menu entry it opens.
 */
class GlossaryTermsTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_german_terms_follow_the_glossary(): void
    {
        $de = fn (string $key, string $label = '') => (string) __($key, $label === '' ? [] : ['label' => $label], 'de');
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
        $this->assertSame('R1 anzeigen', $de('filament-panels::resources/pages/view-record.title', 'R1'));
        $this->assertSame('Person anlegen', $de('filament-panels::resources/pages/create-record.title', 'Person'));
        $this->assertSame('Person anlegen', $de('filament-actions::create.single.label', 'Person'));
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

    /**
     * Kasmin is for any club: the example address is club.example.org, in German verein.example.org – in the texts, the documentation,
     * the set-up script and compose.yaml. And the documentation calls the area in the bar at the top what the bar calls it.
     */
    public function test_example_addresses_and_the_name_of_the_area_finance_fit_everywhere(): void
    {
        $files = [base_path('compose.yaml'), base_path('installer/kasmin-setup.php'), ...File::allFiles(lang_path()), ...File::allFiles(base_path('docs')), ...File::allFiles(app_path())];
        foreach ($files as $file) {
            $text = (string) file_get_contents((string) $file);
            foreach (['camp.example.org', 'ferienlager.example.org'] as $old) {
                $this->assertStringNotContainsString($old, $text, (string) $file);
            }
        }
        $this->assertStringContainsString('https://club.example.org', (string) __('system.public_url.invalid', [], 'en'));
        $this->assertStringContainsString('https://verein.example.org', (string) __('system.public_url.invalid', [], 'de'));

        foreach (['de' => ['Bereich **Buchhaltung**', 'Bereichs **Buchhaltung**', 'Bereichs Buchhaltung'], 'en' => ['area **Accounting**', 'area Accounting']] as $locale => $wrong) {
            $this->assertSame($locale === 'de' ? 'Finanzen' : 'Finance', (string) __('admin.areas.finance', [], $locale));
            foreach (File::allFiles(base_path($locale === 'de' ? 'docs/de' : 'docs')) as $file) {
                if ($locale === 'en' && str_contains($file->getPathname(), '/docs/de/')) {
                    continue;
                }
                foreach ($wrong as $name) {
                    $this->assertStringNotContainsString($name, (string) preg_replace('/\s+/', ' ', $file->getContents()), $file->getPathname());
                }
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
        // N9b (G25): the dashboard shows only the rows with something to do – here the undeliverable mails.
        $page->assertSee('Mailprotokoll: unzustellbar (30 Tage)')->assertSee('Heute zu tun')->assertDontSee('Dubletten');
        $link = OutgoingMailResource::getUrl('index', ['filters' => ['undeliverable' => ['isActive' => true]]]);
        $this->assertStringContainsString('/admin/outgoing-mails?filters%5Bundeliverable%5D%5BisActive%5D=1', $link);
        $page->assertSeeHtml(e($link));

        // The filter of the link shows what the row counts: undeliverable in the last 30 days.
        Livewire::test(ListOutgoingMails::class)->filterTable('undeliverable')
            ->assertCanSeeTableRecords([$bounced, $failed])->assertCanNotSeeTableRecords([$old, $sent]);
    }
}
