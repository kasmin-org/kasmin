<?php

namespace Tests\Feature\Api;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\WholeAccounting;
use Tests\TestCase;

/**
 * The OpenAPI document of the endpoints of 0.33: their request bodies, and the answer 409 of the accounting while it is
 * switched off ("Use accounting").
 */
class OpenApiAccountingTest extends TestCase
{
    use RefreshDatabase;
    use WholeAccounting;

    public function test_the_new_bodies_and_the_409_of_the_accounting_are_documented(): void
    {
        $paths = OpenApiDocument::paths($this);
        $body = fn (string $path, string $method) => array_keys((array) ($paths[$path][$method]['requestBody']['content']['application/json']['schema']['properties'] ?? []));
        foreach ([['/organisations', 'post'], ['/organisations/{organisation}', 'patch']] as [$path, $method]) {
            $this->assertEqualsCanonicalizing(['name', 'is_supplier', 'is_customer', 'contact_person', 'address', 'email', 'postal_mail', 'vat_id', 'iban', 'bic', 'customer_number', 'note', 'active'], $body($path, $method), "{$method} {$path}");
        }
        $this->assertEqualsCanonicalizing(['name', 'cost_center'], $body('/event-series', 'post'));
        $this->assertEqualsCanonicalizing(['name', 'cost_center', 'confirm'], $body('/event-series/{series}', 'patch')); // PR2: moving lines is confirmed
        foreach (['use_accounting', 'expense_four_eyes'] as $field) {
            $this->assertContains($field, $body('/settings', 'patch'));
        }
        // Q42: the retention periods are changed only in the admin interface.
        foreach (['retention_receipt_years', 'retention_iban_days', 'confirm_receipt_files', 'confirm_iban_copies'] as $field) {
            $this->assertNotContains($field, $body('/settings', 'patch'));
        }
        $this->assertArrayHasKey('409', $paths['/accounting/periods']['get']['responses'] ?? []);
        $this->assertArrayHasKey('409', $paths['/expense-claims']['post']['responses'] ?? []);
        $this->assertArrayNotHasKey('409', $paths['/invoices']['get']['responses'] ?? [], 'invoices work without the accounting');
    }

    /** Review after 0.43.0: the arguments of the endpoints of 0.42 that were read in helper methods are documented. */
    public function test_the_arguments_of_series_deletion_switching_on_and_cancelling_are_documented(): void
    {
        $paths = OpenApiDocument::paths($this);
        $body = fn (string $path, string $method) => array_keys((array) ($paths[$path][$method]['requestBody']['content']['application/json']['schema']['properties'] ?? []));
        $query = fn (string $path, string $method) => array_values(array_map(fn (array $p) => $p['name'] ?? '', array_filter((array) ($paths[$path][$method]['parameters'] ?? []), fn (array $p) => ($p['in'] ?? '') === 'query')));
        $this->assertContains('into', $query('/event-series/{series}/deletion', 'get'));
        $this->assertContains('into', $query('/event-series/{series}', 'delete'));
        $this->assertContains('create[]', $query('/accounting/cost-centers/switch-on', 'get'));
        $this->assertContains('create', $body('/accounting/cost-centers/switch-on', 'post'));
        $deposits = (array) ($paths['/events/{event}/cancel']['post']['requestBody']['content']['application/json']['schema']['properties']['deposits_into_result'] ?? []);
        $this->assertStringContainsString('real_account', (string) ($deposits['description'] ?? ''));
    }
}
