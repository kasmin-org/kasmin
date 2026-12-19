<?php

namespace Tests\Feature\Accounting;

use App\Filament\Resources\ArchivedInvoices\ArchivedInvoiceResource;
use App\Filament\Resources\Invoices\Pages\ListInvoices;
use App\Filament\Support\Areas;
use App\Filament\Support\FinanceMenu;
use App\Models\ArchivedInvoice;
use App\Models\Person;
use App\Models\Role;
use App\Support\Accounting\Periods;
use App\Support\Install\Defaults;
use App\Support\Settings;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Filament\Http\Middleware\AuthenticateSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Once;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\WholeAccounting;
use Tests\TestCase;

/**
 * Package 19b: the menu of the area Accounting – ten sections instead of about twenty entries, the pages of a section as tabs, every
 * old address still opens and marks its section, and every role sees exactly the pages it may open (the rights are unchanged).
 */
class FinanceMenuTest extends TestCase
{
    use RefreshDatabase;
    use WholeAccounting;

    private const array SECTIONS = ['overview', 'chart', 'budget', 'journal', 'invoices', 'bank', 'expenses', 'reports', 'periods', 'settings'];

    protected function setUp(): void
    {
        parent::setUp();
        app(Defaults::class)->install('en');
        app()->setLocale('en');
        $this->withoutMiddleware(AuthenticateSession::class);
        Cache::put('kasmin.system_check', true, 600); // the checks of the system notifications are not part of this test
        app(Periods::class)->create('2027', '2027-01-01', '2027-12-31');
        foreach (['use_cost_centers', 'use_funds', 'use_budgets'] as $switch) {
            Settings::set($switch, '1');
        }
        ArchivedInvoice::query()->create(['number' => 'OLD-1', 'payer_name' => 'Robin Birch', 'total_cents' => 1000, 'status' => 'paid']); // the archive has a tab once there is something in it
    }

    private function login(string $role): Person
    {
        $person = Person::factory()->create();
        $person->roleAssignments()->create(['role_id' => Role::query()->where('key', $role)->value('id')]);
        $this->actingAs(self::loginAddress($person->id, $role.'@example.org'))->withSession(['two_factor_passed' => true]);

        return $person;
    }

    private function dom(string $html): DOMXPath
    {
        $dom = new DOMDocument;
        libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="UTF-8">'.$html);
        libxml_clear_errors();

        return new DOMXPath($dom);
    }

    /** @return list<DOMElement> */
    private function nodes(DOMXPath $xpath, string $query): array
    {
        $found = $xpath->query($query);
        $this->assertNotFalse($found, $query);
        $nodes = [];
        foreach ($found as $node) {
            if ($node instanceof DOMElement) {
                $nodes[] = $node;
            }
        }

        return $nodes;
    }

    /** @return list<string> the sections in the menu, in their order */
    private function sections(DOMXPath $xpath): array
    {
        return array_map(fn (DOMElement $node) => $node->getAttribute('data-finance-section'), $this->nodes($xpath, '//*[@data-finance-section]'));
    }

    private function active(DOMXPath $xpath): ?string
    {
        $nodes = $this->nodes($xpath, '//*[@data-finance-section][contains(concat(" ", @class, " "), " fi-active ")]');

        return isset($nodes[0]) ? $nodes[0]->getAttribute('data-finance-section') : null;
    }

    public function test_the_menu_has_ten_sections_and_the_pages_of_a_section_are_tabs(): void
    {
        $this->login('administrator');
        $xpath = $this->dom((string) $this->get('/admin/journal-entries')->assertOk()->getContent());
        $this->assertSame(self::SECTIONS, $this->sections($xpath));
        $this->assertSame('journal', $this->active($xpath));
        $tabs = [];
        foreach ($this->nodes($xpath, '//*[@data-finance-tabs="journal"]//a[@data-finance-tab]') as $a) {
            $tabs[$a->getAttribute('data-finance-tab')] = $a->getAttribute('href');
        }
        $this->assertSame(['journal' => url('/admin/journal-entries'), 'supplier_invoices' => url('/admin/supplier-invoices'), 'assets' => url('/admin/fixed-assets'),
            'deposits' => url('/admin/accounting/deposits')], $tabs);
        $this->assertSame('page', $xpath->evaluate('string(//a[@data-finance-tab="journal"]/@aria-current)'));
        // No entry of the old menu on its own any more, e.g. the outgoing payments: they are a tab of the bank.
        $this->assertSame([], $this->nodes($xpath, '//*[contains(@class, "fi-sidebar")]//a[@href="'.url('/admin/outgoing-payments').'"]'));
        // The area at the top leads to the overview.
        $this->assertSame(url('/admin/accounts'), Areas::visible()['finance']['url']);

        // Bank: incoming payments with the bank import, outgoing payments; Settings: five tabs (package 20: the templates).
        $bank = $this->dom((string) $this->get('/admin/outgoing-payments')->assertOk()->getContent());
        $this->assertSame('bank', $this->active($bank));
        $this->assertCount(2, $this->nodes($bank, '//*[@data-finance-tabs="bank"]//a'));
        $settings = $this->dom((string) $this->get('/admin/funds')->assertOk()->getContent());
        $this->assertSame('settings', $this->active($settings));
        $this->assertCount(5, $this->nodes($settings, '//*[@data-finance-tabs="settings"]//a'));
        // A section of one page has no tabs.
        $this->get('/admin/periods')->assertOk()->assertDontSeeHtml('data-finance-tabs');
    }

    /** @return array<string, array{0: string, 1: string}> address of before package 19b => its section now */
    public static function oldAddresses(): array
    {
        return [
            'invoices' => ['/admin/invoices', 'invoices'], 'payments' => ['/admin/payments', 'bank'], 'outgoing payments' => ['/admin/outgoing-payments', 'bank'],
            'refunds' => ['/admin/refunds', 'invoices'], 'invoice archive' => ['/admin/archived-invoices', 'invoices'], 'bookings' => ['/admin/journal-entries', 'journal'],
            'expense claims' => ['/admin/expense-claims', 'expenses'], 'supplier invoices' => ['/admin/supplier-invoices', 'journal'],
            'address book' => ['/admin/organisations', 'invoices'], 'fixed assets' => ['/admin/fixed-assets', 'journal'], 'deposits' => ['/admin/accounting/deposits', 'journal'],
            'reports' => ['/admin/accounting/reports', 'reports'], 'budget' => ['/admin/accounting/reports?report=budget', 'budget'], 'chart' => ['/admin/accounts', 'overview'],
            'edit chart' => ['/admin/accounts/edit', 'chart'], 'opening balance sheet' => ['/admin/accounting/opening-balance', 'overview'],
            'cost centres' => ['/admin/cost-centers', 'settings'], 'funds' => ['/admin/funds', 'settings'], 'periods' => ['/admin/periods', 'periods'],
            'invoice settings' => ['/admin/settings/invoices', 'settings'], 'accounting settings' => ['/admin/settings/accounting', 'settings'],
        ];
    }

    /** The addresses stay the same: bookmarks and links in mails keep working, and the page marks the section it belongs to now. */
    #[DataProvider('oldAddresses')]
    public function test_every_old_address_still_opens_in_its_section(string $address, string $section): void
    {
        $this->login('administrator');
        $xpath = $this->dom((string) $this->get($address)->assertOk()->getContent());
        $this->assertSame($section, $this->active($xpath), $address);
    }

    public function test_the_archive_has_a_tab_once_there_is_something_in_it(): void
    {
        $this->login('treasurer');
        $this->assertArrayHasKey('archive', FinanceMenu::tabs('invoices'));
        Livewire::test(ListInvoices::class)->assertActionHidden('archive');
        ArchivedInvoice::query()->delete();
        Once::flush(); // a new request
        $this->assertArrayNotHasKey('archive', FinanceMenu::tabs('invoices'));
        Livewire::test(ListInvoices::class)->assertActionVisible('archive')->assertActionHasUrl('archive', ArchivedInvoiceResource::getUrl('index', ['action' => 'import']));
        $this->get(ArchivedInvoiceResource::getUrl())->assertOk();
    }

    public function test_without_accounting_only_invoices_bank_and_settings_remain(): void
    {
        Settings::set('use_accounting', '0');
        $this->login('administrator');
        $xpath = $this->dom((string) $this->get('/admin/invoices')->assertOk()->getContent());
        $this->assertSame(['invoices', 'bank', 'settings'], $this->sections($xpath));
        $this->assertSame(url('/admin/invoices'), Areas::visible()['finance']['url']);
        $this->assertCount(4, $this->nodes($xpath, '//*[@data-finance-tabs="invoices"]//a[@data-finance-tab]')); // invoices, refunds, archive, address book
        // Only the incoming payments: no tabs on the bank, the outgoing payments need the accounting.
        $this->get('/admin/payments')->assertOk()->assertDontSeeHtml('data-finance-tabs');
        $settings = $this->dom((string) $this->get('/admin/settings/invoices')->assertOk()->getContent());
        $this->assertCount(3, $this->nodes($settings, '//*[@data-finance-tabs="settings"]//a')); // invoices, templates, accounting
        $this->get('/admin/journal-entries')->assertForbidden();
    }

    public function test_tabs_and_entries_follow_the_switches(): void
    {
        Settings::set('use_budgets', '0');
        Settings::set('use_funds', '0');
        $this->login('administrator');
        $xpath = $this->dom((string) $this->get('/admin/cost-centers')->assertOk()->getContent());
        $this->assertNotContains('budget', $this->sections($xpath));
        $this->assertSame(['invoice_settings', 'document_templates', 'accounting_settings', 'cost_centers'], array_keys(array_filter(FinanceMenu::tabs('settings'), fn (array $t) => $t['shown'])));
    }

    /** @return array<string, array{0: string}> */
    public static function roles(): array
    {
        return ['administrator' => ['administrator'], 'board' => ['board'], 'treasurer' => ['treasurer'], 'auditor' => ['auditor'], 'auditor with log' => ['auditor_with_log'],
            'camp leader' => ['camp_leader'], 'counsellor' => ['counsellor']];
    }

    /**
     * The rights per page are those of before: the menu offers a role exactly the pages of the area it may open – none more (e.g. the
     * view to edit the chart or the settings for auditors), none less.
     */
    #[DataProvider('roles')]
    public function test_every_role_sees_exactly_the_pages_it_may_open(string $role): void
    {
        $this->login($role);
        $offered = [];
        foreach (array_keys(FinanceMenu::SECTIONS) as $section) {
            foreach (FinanceMenu::tabs($section) as $tab) {
                $query = parse_url($tab['url'], PHP_URL_QUERY);
                $offered[] = parse_url($tab['url'], PHP_URL_PATH).(is_string($query) && $query !== '' ? '?'.$query : '');
            }
        }
        $offered = array_values(array_unique($offered));
        foreach (self::oldAddresses() as [$address]) {
            $status = $this->get($address)->getStatusCode();
            $this->assertContains($status, [200, 403], $address);
            if ($status === 200) {
                $this->assertContains($address, $offered, $role.' may open '.$address.' but the menu does not offer it');
            } else {
                $this->assertNotContains($address, $offered, $role.' may not open '.$address.' but the menu offers it');
            }
        }
        if ($offered === []) {
            $this->assertArrayNotHasKey('finance', Areas::visible());
        }
    }
}
